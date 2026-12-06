<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\AlbumPlaylist;
use App\Models\AlbumRecommendation;
use App\Models\RecommendationRun;
use App\Models\SpotifyPlaylist;
use App\Models\Track;
use App\Services\Playlists\AlbumPlaylistExporter;
use App\Services\Playlists\AlbumSuggestionService;
use App\Services\Playlists\SpotifyAlbumSearchService;
use App\Services\Recommendations\AlbumDiscoveryService;
use App\Services\Recommendations\PlaylistNameSuggester;
use App\Services\Recommendations\RecommendationListeningWindow;
use App\Services\Spotify\AlbumPlaylistSyncService;
use App\Services\Spotify\AlbumPlaylistTrackResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handles album-first playlist creation, review, ordering, and Spotify sync.
 */
class AlbumPlaylistController extends Controller
{
    /**
     * Create the playlist controller.
     *
     * @param  PlaylistNameSuggester  $playlistNameSuggester  The playlist-name suggestion service.
     * @param  SpotifyAlbumSearchService  $spotifyAlbumSearch  The Spotify catalogue fallback service.
     * @param  AlbumPlaylistTrackResolver  $trackResolver  The Spotify track resolver.
     * @param  RecommendationListeningWindow  $listeningWindow  The recommendation listening-window resolver.
     */
    public function __construct(
        private PlaylistNameSuggester $playlistNameSuggester,
        private AlbumSuggestionService $albumSuggestionService,
        private SpotifyAlbumSearchService $spotifyAlbumSearch,
        private AlbumPlaylistTrackResolver $trackResolver,
        private RecommendationListeningWindow $listeningWindow,
    ) {}

    /**
     * Show a playlist and the optional catalogue search results.
     *
     * @param  Request  $request  The current search request.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being viewed.
     * @return View The playlist page.
     */
    public function show(Request $request, AlbumPlaylist $albumPlaylist): View
    {
        $search = trim((string) $request->query('q', ''));
        $suggestions = $this->albumSuggestionService->search(
            $albumPlaylist,
            $search,
            (string) $request->query('sort', ''),
        );
        $albumPlaylist->load('albums.artists', 'albums.releaseTracks');
        /** @var \Illuminate\Database\Eloquent\Collection<int, Album> $playlistAlbums */
        $playlistAlbums = $albumPlaylist->albums;
        $hasSpotifyTracks = $playlistAlbums->contains(function (Album $album): bool {
            /** @var \Illuminate\Database\Eloquent\Collection<int, Track> $releaseTracks */
            $releaseTracks = $album->releaseTracks;

            return $releaseTracks->contains(
                fn (Track $track): bool => (is_string($track->spotify_uri)
                    && str_starts_with($track->spotify_uri, 'spotify:track:'))
                    || (is_string($track->spotify_id) && $track->spotify_id !== ''),
            );
        });

        $spotifyAlbums = collect();
        $spotifySearchError = null;
        if ($request->boolean('spotify') && $search !== '' && $suggestions['albums']->isEmpty()) {
            try {
                $spotifyAlbums = $this->spotifyAlbumSearch->search($search);
            } catch (\Throwable $exception) {
                $spotifySearchError = $exception->getMessage();
            }
        }

        return view('playlists.show', [
            'albumPlaylist' => $albumPlaylist,
            'hasSpotifyTracks' => $hasSpotifyTracks,
            'search' => $search,
            'artistSearch' => $suggestions['artist_search'],
            'sort' => $suggestions['sort'],
            'albums' => $suggestions['albums'],
            'spotifyAlbums' => $spotifyAlbums,
            'spotifySearchError' => $spotifySearchError,
            'recommendationListeningWindows' => $this->listeningWindow->options(),
            'spotifyPlaylists' => $albumPlaylist->spotify_playlist_id === null
                ? SpotifyPlaylist::query()->orderBy('name')->get(['spotify_playlist_id', 'name', 'public', 'collaborative'])
                : collect(),
            'linkedSpotifyPlaylist' => $albumPlaylist->spotify_playlist_id === null
                ? null
                : SpotifyPlaylist::query()->where('spotify_playlist_id', $albumPlaylist->spotify_playlist_id)->first(),
            'spotifySyncStale' => $this->spotifySyncIsStale($albumPlaylist),
        ]);
    }

    /**
     * Create a reviewable draft of albums related to the current playlist.
     *
     * @param  Request  $request  The requested listening window.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist providing discovery context.
     * @param  AlbumDiscoveryService  $discoveryService  The playlist discovery service.
     * @return RedirectResponse The recommendation review redirect.
     */
    public function discoverRelatedAlbums(
        Request $request,
        AlbumPlaylist $albumPlaylist,
        AlbumDiscoveryService $discoveryService,
    ): RedirectResponse {
        $validated = $request->validate([
            'listened_within' => ['nullable', 'string', 'in:7_days,1_month,this_year,1_year,all_time'],
        ]);
        $window = $validated['listened_within'] ?? RecommendationListeningWindow::DEFAULT;
        $candidates = $discoveryService->discoverForPlaylist($albumPlaylist, $window);

        if ($candidates->isEmpty()) {
            return back()->with('error', 'No related incomplete albums matched this playlist.');
        }

        $recommendationRun = DB::transaction(function () use ($albumPlaylist, $candidates): RecommendationRun {
            $run = RecommendationRun::query()->create([
                'source' => 'playlist_discovery',
                'album_playlist_id' => $albumPlaylist->id,
                'status' => 'draft',
                'generated_at' => now(),
            ]);

            foreach ($candidates as $position => $candidate) {
                AlbumRecommendation::query()->create([
                    'recommendation_run_id' => $run->id,
                    'album_id' => $candidate['album']->id,
                    'spotify_saved_album_id' => $candidate['saved_album']?->id,
                    'position' => $position + 1,
                    'heard_tracks' => $candidate['heard'],
                    'total_tracks' => $candidate['total'],
                    'completion_percentage' => $candidate['percentage'],
                    'match_reason' => $candidate['match_reason'],
                ]);
            }

            return $run;
        });

        return redirect()->route('recommendations.review.page', $recommendationRun);
    }

    /**
     * Stream the playlist as a portable CSV export.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being exported.
     * @return StreamedResponse The CSV response.
     */
    public function export(AlbumPlaylist $albumPlaylist, AlbumPlaylistExporter $exporter): StreamedResponse
    {
        return $exporter->download($albumPlaylist);
    }

    /**
     * Build a reviewable Spotify sync preview without changing Spotify.
     *
     * @param  Request  $request  The requested Spotify destination.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist to preview.
     * @param  AlbumPlaylistSyncService  $syncService  The sync preview service.
     * @return View|RedirectResponse The preview or an error redirect.
     */
    public function previewSpotifySync(Request $request, AlbumPlaylist $albumPlaylist, AlbumPlaylistSyncService $syncService): View|RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate([
            'destination' => ['required', 'in:new,existing,linked'],
            'spotify_playlist_id' => ['required_if:destination,existing', 'nullable', 'string', 'exists:spotify_playlists,spotify_playlist_id'],
        ]);
        $destination = $albumPlaylist->spotify_playlist_id !== null ? 'linked' : $validated['destination'];
        $selectedPlaylist = $destination === 'existing'
            ? SpotifyPlaylist::query()->where('spotify_playlist_id', $validated['spotify_playlist_id'])->firstOrFail()
            : null;

        try {
            $preview = $syncService->preview($albumPlaylist, $destination, $selectedPlaylist);
        } catch (\Throwable $exception) {
            return to_route('album-playlists.show', $albumPlaylist)->with('error', $exception->getMessage());
        }

        session()->put($this->syncPreviewSessionKey($albumPlaylist), array_intersect_key($preview, array_flip([
            'destination',
            'target_playlist_id',
            'snapshot_id',
            'remote_name',
            'current_uris',
            'remove_uris',
            'add_uris',
            'desired_uris',
            'managed_uris',
            'incomplete_albums',
            'sync_allowed',
            'local_hash',
        ])));

        return view('playlists.sync-review', [
            'albumPlaylist' => $albumPlaylist,
            'preview' => $preview,
        ]);
    }

    /**
     * Apply an approved playlist sync to Spotify.
     *
     * @param  Request  $request  The submitted preview confirmation.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist to sync.
     * @param  AlbumPlaylistSyncService  $syncService  The sync service.
     * @return RedirectResponse The post-sync redirect.
     */
    public function syncSpotify(Request $request, AlbumPlaylist $albumPlaylist, AlbumPlaylistSyncService $syncService): RedirectResponse
    {
        $preview = session()->get($this->syncPreviewSessionKey($albumPlaylist));

        if (! is_array($preview)) {
            return to_route('album-playlists.show', $albumPlaylist)->with('error', 'Review the Spotify changes before confirming a sync.');
        }

        try {
            $syncService->sync($albumPlaylist, $preview);
        } catch (\Throwable $exception) {
            $albumPlaylist->refresh();
            if (! in_array($albumPlaylist->spotify_sync_status, ['syncing', 'failed'], true)) {
                $albumPlaylist->update([
                    'spotify_sync_status' => 'failed',
                    'spotify_sync_error' => $exception->getMessage(),
                ]);
            }
            session()->forget($this->syncPreviewSessionKey($albumPlaylist));

            return to_route('album-playlists.show', $albumPlaylist)->with('error', $exception->getMessage());
        }

        session()->forget($this->syncPreviewSessionKey($albumPlaylist));

        return to_route('album-playlists.show', $albumPlaylist)->with('success', 'Effemeral playlist synced to Spotify.');
    }

    /**
     * Reset a stale local sync without changing Spotify.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist with the stale sync.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function recoverSpotifySync(AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($albumPlaylist->spotify_sync_status !== 'syncing') {
            return back()->with('error', 'This playlist does not have an active Spotify sync to recover.');
        }

        if (! $this->spotifySyncIsStale($albumPlaylist)) {
            return back()->with('error', 'This Spotify sync is still within its recovery window.');
        }

        $albumPlaylist->update([
            'spotify_pending_track_uris' => null,
            'spotify_sync_status' => 'failed',
            'spotify_sync_started_at' => null,
            'spotify_sync_error' => 'The Spotify sync was reset after the worker stopped responding. Review the changes and retry.',
        ]);

        return back()->with('success', 'The stale Spotify sync was reset. Review the changes before retrying.');
    }

    /**
     * Create an Effemeral album playlist, generating a name when none is supplied.
     *
     * @param  Request  $request  The submitted playlist name.
     * @return RedirectResponse The playlist index redirect.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['nullable', 'string', 'max:100']]);
        $name = trim((string) ($validated['name'] ?? ''));
        $playlist = AlbumPlaylist::query()->create([
            'name' => $name !== '' ? $name : $this->playlistNameSuggester->suggestFromTitles([]),
        ]);

        return to_route('album-playlists.show', $playlist)->with('success', 'Album playlist created.');
    }

    /**
     * Rename an existing Effemeral album playlist.
     *
     * @param  Request  $request  The submitted replacement name.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being renamed.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function update(Request $request, AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $albumPlaylist->update(['name' => trim($validated['name'])]);
        $this->markSyncPending($albumPlaylist);

        return to_route('album-playlists.show', $albumPlaylist)->with('success', 'Playlist name updated.');
    }

    /**
     * Toggle whether a playlist is kept at the top of the active playlist list.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being organised.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function togglePin(AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $albumPlaylist->update(['is_pinned' => ! $albumPlaylist->is_pinned]);

        return back()->with('success', $albumPlaylist->is_pinned ? 'Playlist pinned.' : 'Playlist unpinned.');
    }

    /**
     * Archive or restore a playlist without changing its Spotify destination.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being organised.
     * @return RedirectResponse The playlist index redirect.
     */
    public function toggleArchive(AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $isArchived = $albumPlaylist->archived_at !== null;
        $albumPlaylist->update([
            'archived_at' => $isArchived ? null : CarbonImmutable::now(),
            'is_pinned' => $isArchived ? $albumPlaylist->is_pinned : false,
        ]);

        return to_route('playlists.index')->with(
            'success',
            $isArchived ? 'Playlist restored.' : 'Playlist archived. Spotify was not changed.',
        );
    }

    /**
     * Delete a local Effemeral playlist without changing its Spotify destination.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being deleted.
     * @return RedirectResponse The playlist index redirect.
     */
    public function destroy(AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $playlistName = $albumPlaylist->name;
        $albumPlaylist->delete();

        return to_route('playlists.index')->with(
            'success',
            $playlistName.' was deleted from Effemeral. Any Spotify playlist remains unchanged.',
        );
    }

    /**
     * Replace a playlist name with a new suggestion based on its albums.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being renamed.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function refreshName(AlbumPlaylist $albumPlaylist): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $sessionKey = $this->playlistNameSuggestionSessionKey($albumPlaylist);
        $recentSuggestions = session()->get($sessionKey, []);
        $recentSuggestions = is_array($recentSuggestions) ? array_values($recentSuggestions) : [];
        /** @var \Illuminate\Database\Eloquent\Collection<int, Album> $albums */
        $albums = $albumPlaylist->albums()
            ->with('releaseTracks')
            ->get();
        $albumTitlesAndTracks = $albums
            ->flatMap(fn (Album $album): array => [$album->title, ...$album->releaseTracks->pluck('title')->all()]);
        $name = $this->playlistNameSuggester->suggestFromTitles(
            $albumTitlesAndTracks,
            $albumPlaylist->name,
            $recentSuggestions,
        );
        $recentSuggestions[] = $albumPlaylist->name;
        $recentSuggestions[] = $name;
        $albumPlaylist->update(['name' => $name]);
        $this->markSyncPending($albumPlaylist);
        session()->put($sessionKey, array_slice(array_values(array_unique($recentSuggestions)), -10));

        return back()->with('success', 'Playlist name refreshed.');
    }

    /**
     * Add one album to a playlist and mark its Spotify sync as pending.
     *
     * @param  Request  $request  The submitted album ID.
     * @param  AlbumPlaylist  $albumPlaylist  The destination playlist.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function addAlbum(Request $request, AlbumPlaylist $albumPlaylist): RedirectResponse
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
     *
     * @param  Request  $request  The submitted Spotify album ID.
     * @param  AlbumPlaylist  $albumPlaylist  The destination playlist.
     * @param  SpotifyAlbumSearchService  $spotifyAlbumSearch  The Spotify fallback service.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function importSpotifyAlbum(
        Request $request,
        AlbumPlaylist $albumPlaylist,
        SpotifyAlbumSearchService $spotifyAlbumSearch,
    ): RedirectResponse {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate([
            'spotify_album_id' => ['required', 'string', 'max:100'],
        ]);
        try {
            $album = $spotifyAlbumSearch->import($validated['spotify_album_id']);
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
     *
     * @param  Request  $request  The selected albums and destination.
     * @return RedirectResponse The destination playlist redirect.
     */
    public function addAlbums(Request $request): RedirectResponse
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

        return to_route('album-playlists.show', $playlist)->with('success', $addedCount.' album'.($addedCount === 1 ? '' : 's').' added to playlist.');
    }

    /**
     * Remove one album from a playlist without deleting the album itself.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being edited.
     * @param  Album  $album  The album being removed.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function removeAlbum(AlbumPlaylist $albumPlaylist, Album $album): RedirectResponse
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
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being cleared.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function removeAllAlbums(AlbumPlaylist $albumPlaylist): RedirectResponse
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
     *
     * @param  Request  $request  The incomplete album IDs to remove.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being edited.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function removeIncompleteAlbums(Request $request, AlbumPlaylist $albumPlaylist): RedirectResponse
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
     *
     * @param  Request  $request  The requested movement direction.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being edited.
     * @param  Album  $album  The album being moved.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function moveAlbum(Request $request, AlbumPlaylist $albumPlaylist, Album $album): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate(['direction' => ['required', 'in:up,down']]);
        /**
         * @var Collection<int, Album> $albums
         */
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
     *
     * @param  Request  $request  The ordered album IDs.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being edited.
     * @return JsonResponse The updated order response.
     */
    public function reorderAlbums(Request $request, AlbumPlaylist $albumPlaylist): JsonResponse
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
        /**
         * @var Collection<int, Album> $albums
         */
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

    /**
     * Determine whether a sync has exceeded the configured recovery window.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being checked.
     * @return bool Whether the sync can be recovered.
     */
    private function spotifySyncIsStale(AlbumPlaylist $albumPlaylist): bool
    {
        if ($albumPlaylist->spotify_sync_status !== 'syncing' || $albumPlaylist->spotify_sync_started_at === null) {
            return false;
        }

        return CarbonImmutable::parse((string) $albumPlaylist->spotify_sync_started_at)->lte(
            now()->subSeconds((int) config('services.spotify.sync_stale_after_seconds', 900)),
        );
    }

    private function syncPreviewSessionKey(AlbumPlaylist $albumPlaylist): string
    {
        return 'album_playlist_sync_preview_'.$albumPlaylist->id;
    }

    /**
     * Return the session key used to avoid repeating recent playlist suggestions.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist being renamed.
     * @return string The session key.
     */
    private function playlistNameSuggestionSessionKey(AlbumPlaylist $albumPlaylist): string
    {
        return 'album_playlist_name_suggestions_'.$albumPlaylist->id;
    }
}
