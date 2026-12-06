<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\AlbumPlaylist;
use App\Services\Playlists\SpotifyAlbumSearchService;
use App\Services\Recommendations\PlaylistNameSuggester;
use App\Services\Spotify\AlbumPlaylistTrackResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Handles album membership and ordering within an Effemeral playlist.
 */
class AlbumPlaylistAlbumsController extends Controller
{
    /**
     * Create the album-management controller.
     *
     * @param  PlaylistNameSuggester  $playlistNameSuggester  The playlist-name suggestion service.
     * @param  SpotifyAlbumSearchService  $spotifyAlbumSearch  The Spotify fallback service.
     * @param  AlbumPlaylistTrackResolver  $trackResolver  The Spotify track resolver.
     */
    public function __construct(
        private PlaylistNameSuggester $playlistNameSuggester,
        private SpotifyAlbumSearchService $spotifyAlbumSearch,
        private AlbumPlaylistTrackResolver $trackResolver,
    ) {}

    /**
     * Add one album to a playlist and mark its Spotify sync as pending.
     */
    public function store(Request $request, AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate(['album_id' => ['required', 'integer', 'exists:albums,id']]);

        if ($albumPlaylist->albums()->whereKey($validated['album_id'])->exists()) {
            return back()->with('error', 'That album is already in this playlist.');
        }

        if (! Album::query()->whereKey($validated['album_id'])->whereHas('releaseTracks')->exists()) {
            return back()->with('error', 'Only albums with Spotify tracks can be added to a playlist.');
        }

        $albumPlaylist->albums()->attach($validated['album_id'], [
            'position' => (int) ($albumPlaylist->albums()->max('album_playlist_items.position') ?? 0) + 1,
        ]);
        $this->markSyncPending($albumPlaylist);

        return back()->with('success', 'Album added to playlist.');
    }

    /**
     * Import one confirmed Spotify album and add it to the playlist.
     */
    public function importSpotify(Request $request, AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate([
            'spotify_album_id' => ['required', 'string', 'max:100'],
        ]);
        try {
            $album = $this->spotifyAlbumSearch->import($validated['spotify_album_id']);
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if ($albumPlaylist->albums()->whereKey($album->id)->exists()) {
            return back()->with('error', 'That album is already in this playlist.');
        }

        $albumPlaylist->albums()->attach($album->id, [
            'position' => (int) ($albumPlaylist->albums()->max('album_playlist_items.position') ?? 0) + 1,
        ]);
        $this->markSyncPending($albumPlaylist);

        return to_route('album-playlists.show', $albumPlaylist)
            ->with('success', $album->title.' imported from Spotify and added to the playlist.');
    }

    /**
     * Add selected albums to an existing or newly named playlist.
     */
    public function bulkStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'album_ids' => ['required', 'array', 'min:1', 'max:50'],
            'album_ids.*' => ['required', 'integer', 'distinct', 'exists:albums,id'],
            'destination' => ['required', 'in:existing,new'],
            'playlist_id' => ['required_if:destination,existing', 'nullable', 'integer', 'exists:album_playlists,id'],
            'playlist_name' => ['nullable', 'string', 'max:100'],
        ]);

        $playlist = null;
        if ($validated['destination'] === 'existing') {
            $playlist = AlbumPlaylist::query()->findOrFail($validated['playlist_id']);

            if ($response = $this->syncInProgress($playlist)) {
                return $response;
            }
        }

        $playableAlbumCount = Album::query()
            ->whereKey($validated['album_ids'])
            ->whereHas('releaseTracks')
            ->count();

        if ($playableAlbumCount !== count($validated['album_ids'])) {
            return back()->with('error', 'Only albums with Spotify tracks can be added to a playlist.');
        }

        $albumTitles = Album::query()->whereKey($validated['album_ids'])->pluck('title');
        [$playlist, $addedCount] = DB::transaction(function () use ($playlist, $validated, $albumTitles): array {
            $playlist ??= AlbumPlaylist::query()->create([
                'name' => trim((string) ($validated['playlist_name'] ?? ''))
                    ?: $this->playlistNameSuggester->suggestFromTitles($albumTitles),
            ]);
            $existingIds = $playlist->albums()->whereKey($validated['album_ids'])->pluck('albums.id')->all();
            $newIds = array_values(array_diff($validated['album_ids'], $existingIds));
            $position = (int) ($playlist->albums()->max('album_playlist_items.position') ?? 0);

            foreach ($newIds as $albumId) {
                $playlist->albums()->attach($albumId, ['position' => ++$position]);
            }

            return [$playlist, count($newIds)];
        });

        if ($addedCount > 0) {
            $this->markSyncPending($playlist);
        }

        return to_route('album-playlists.show', $playlist)
            ->with('success', $addedCount.' album'.($addedCount === 1 ? '' : 's').' added to playlist.');
    }

    /**
     * Remove one album from a playlist without deleting the album itself.
     */
    public function destroy(AlbumPlaylist $albumPlaylist, Album $album): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        abort_unless($albumPlaylist->albums()->whereKey($album->id)->exists(), 404);

        DB::transaction(function () use ($albumPlaylist, $album): void {
            $albumPlaylist->albums()->detach($album->id);
            $this->saveOrder($albumPlaylist);
        });
        $this->markSyncPending($albumPlaylist);

        return to_route('album-playlists.show', $albumPlaylist)->with('success', 'Album removed from playlist.');
    }

    /**
     * Remove every album from a playlist without deleting the albums themselves.
     */
    public function destroyAll(AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        DB::transaction(function () use ($albumPlaylist): void {
            $albumPlaylist->albums()->detach();
            $this->markSyncPending($albumPlaylist);
        });

        return to_route('album-playlists.show', $albumPlaylist)->with('success', 'All albums removed from playlist.');
    }

    /**
     * Remove the incomplete albums shown in a Spotify sync preview.
     */
    public function destroyIncomplete(Request $request, AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate([
            'album_ids' => ['required', 'array', 'min:1'],
            'album_ids.*' => ['integer', 'distinct'],
        ]);
        $incompleteAlbumIds = collect($this->trackResolver->resolve($albumPlaylist)['albums'])
            ->filter(fn (array $album): bool => $album['available_tracks'] < $album['total_tracks'])
            ->pluck('album_id')
            ->all();
        $albumIds = array_values(array_intersect($validated['album_ids'], $incompleteAlbumIds));

        if ($albumIds === []) {
            return to_route('album-playlists.show', $albumPlaylist)
                ->with('error', 'No incomplete albums were selected.');
        }

        DB::transaction(function () use ($albumPlaylist, $albumIds): void {
            $albumPlaylist->albums()->detach($albumIds);
            $this->saveOrder($albumPlaylist);
            $this->markSyncPending($albumPlaylist);
        });

        return to_route('album-playlists.show', $albumPlaylist)
            ->with('success', count($albumIds).' incomplete album'.(count($albumIds) === 1 ? '' : 's').' removed from playlist.');
    }

    /**
     * Move one album up or down while preserving playlist order.
     */
    public function move(Request $request, AlbumPlaylist $albumPlaylist, Album $album): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate(['direction' => ['required', 'in:up,down']]);
        /** @var Collection<int, Album> $albums */
        $albums = $albumPlaylist->albums()->get();
        $currentIndex = $albums->search(fn (Album $item): bool => $item->id === $album->id);

        abort_if($currentIndex === false, 404);

        $targetIndex = $currentIndex + ($validated['direction'] === 'up' ? -1 : 1);

        if ($targetIndex < 0 || $targetIndex >= $albums->count()) {
            return to_route('album-playlists.show', $albumPlaylist);
        }

        $albums->splice($currentIndex, 1);
        $albums->splice($targetIndex, 0, [$album]);

        DB::transaction(function () use ($albumPlaylist, $albums): void {
            foreach ($albums->values() as $index => $orderedAlbum) {
                $albumPlaylist->albums()->updateExistingPivot($orderedAlbum->id, ['position' => $index + 1]);
            }
        });
        $this->markSyncPending($albumPlaylist);

        return to_route('album-playlists.show', $albumPlaylist)->with('success', 'Album order updated.');
    }

    /**
     * Persist a complete album order submitted by the drag-and-drop controls.
     */
    public function reorder(Request $request, AlbumPlaylist $albumPlaylist): JsonResponse
    {
        if ($albumPlaylist->spotify_sync_status === 'syncing') {
            return response()->json([
                'message' => 'Wait for the Spotify sync to finish before changing this playlist.',
            ], 409);
        }

        $validated = $request->validate([
            'album_ids' => ['required', 'array', 'min:1'],
            'album_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $submittedIds = array_map('intval', $validated['album_ids']);
        $playlistIds = $albumPlaylist->albums()->pluck('albums.id')->sort()->values()->all();

        sort($submittedIds);

        if ($submittedIds !== $playlistIds) {
            return response()->json([
                'message' => 'The playlist changed. Refresh the page and try again.',
            ], 409);
        }

        DB::transaction(function () use ($albumPlaylist, $validated): void {
            foreach ($validated['album_ids'] as $position => $albumId) {
                $albumPlaylist->albums()->updateExistingPivot((int) $albumId, ['position' => $position + 1]);
            }
        });
        $this->markSyncPending($albumPlaylist);

        return response()->json(['message' => 'Album order updated.']);
    }

    private function saveOrder(AlbumPlaylist $albumPlaylist): void
    {
        /** @var Collection<int, Album> $albums */
        $albums = $albumPlaylist->albums()->get();

        foreach ($albums->values() as $index => $album) {
            $albumPlaylist->albums()->updateExistingPivot($album->id, ['position' => $index + 1]);
        }
    }

    private function markSyncPending(AlbumPlaylist $albumPlaylist): void
    {
        $albumPlaylist->update([
            'spotify_sync_status' => $albumPlaylist->spotify_playlist_id === null ? 'draft' : 'pending',
            'spotify_sync_error' => null,
        ]);
    }

    private function syncInProgress(AlbumPlaylist $albumPlaylist): ?RedirectResponse
    {
        return $albumPlaylist->spotify_sync_status === 'syncing'
            ? back()->with('error', 'Wait for the Spotify sync to finish before changing this playlist.')
            : null;
    }
}
