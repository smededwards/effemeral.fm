<?php

namespace App\Http\Controllers;

use App\Models\AlbumPlaylist;
use App\Models\SpotifyPlaylist;
use App\Services\Spotify\AlbumPlaylistSyncService;
use App\Services\Spotify\SpotifyPlaylistReconciliationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Handles Spotify preview, sync, and recovery for album playlists.
 */
class AlbumPlaylistSpotifyController extends Controller
{
    /**
     * Build a reviewable Spotify sync preview without changing Spotify.
     *
     * @param  Request  $request  The requested Spotify destination.
     * @param  AlbumPlaylist  $albumPlaylist  The playlist to preview.
     * @param  AlbumPlaylistSyncService  $syncService  The sync preview service.
     * @return View|RedirectResponse The preview or an error redirect.
     */
    public function preview(Request $request, AlbumPlaylist $albumPlaylist, AlbumPlaylistSyncService $syncService): View|RedirectResponse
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
     * @param  AlbumPlaylist  $albumPlaylist  The playlist to sync.
     * @param  AlbumPlaylistSyncService  $syncService  The sync service.
     * @return RedirectResponse The post-sync redirect.
     */
    public function sync(Request $request, AlbumPlaylist $albumPlaylist, AlbumPlaylistSyncService $syncService): RedirectResponse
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
     * Show a read-only preview of Spotify additions to a linked playlist.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The linked local playlist.
     * @param  SpotifyPlaylistReconciliationService  $reconciliationService  The reconciliation service.
     * @return View|RedirectResponse The preview or an error redirect.
     */
    public function reconcile(AlbumPlaylist $albumPlaylist, SpotifyPlaylistReconciliationService $reconciliationService): View|RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        try {
            $preview = $reconciliationService->preview($albumPlaylist);
        } catch (\Throwable $exception) {
            return to_route('album-playlists.show', $albumPlaylist)->with('error', $exception->getMessage());
        }

        return view('playlists.spotify-reconcile', [
            'albumPlaylist' => $albumPlaylist,
            'preview' => $preview,
        ]);
    }

    /**
     * Import explicitly selected Spotify additions into Effemeral.
     *
     * @param  Request  $request  The reviewed snapshot and selected albums.
     * @param  AlbumPlaylist  $albumPlaylist  The linked local playlist.
     * @param  SpotifyPlaylistReconciliationService  $reconciliationService  The reconciliation service.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function importReconciled(Request $request, AlbumPlaylist $albumPlaylist, SpotifyPlaylistReconciliationService $reconciliationService): RedirectResponse
    {
        if ($response = $this->syncInProgress($albumPlaylist)) {
            return $response;
        }

        $validated = $request->validate([
            'snapshot_id' => ['required', 'string'],
            'spotify_album_ids' => ['required', 'array', 'min:1', 'max:50'],
            'spotify_album_ids.*' => ['required', 'string', 'distinct', 'max:100'],
        ]);

        try {
            $added = $reconciliationService->import(
                $albumPlaylist,
                $validated['spotify_album_ids'],
                $validated['snapshot_id'],
            );
        } catch (\Throwable $exception) {
            return to_route('album-playlists.spotify.reconcile', $albumPlaylist)->with('error', $exception->getMessage());
        }

        return to_route('album-playlists.show', $albumPlaylist)
            ->with('success', $added.' Spotify album'.($added === 1 ? '' : 's').' imported into Effemeral. Spotify was not changed.');
    }

    /**
     * Reset a stale local sync without changing Spotify.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The playlist with the stale sync.
     * @return RedirectResponse The playlist detail redirect.
     */
    public function recover(AlbumPlaylist $albumPlaylist): RedirectResponse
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

    private function syncInProgress(AlbumPlaylist $albumPlaylist): ?RedirectResponse
    {
        return $albumPlaylist->spotify_sync_status === 'syncing'
            ? back()->with('error', 'Wait for the Spotify sync to finish before changing this playlist.')
            : null;
    }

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
}
