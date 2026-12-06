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
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
     * @param  RecommendationListeningWindow  $listeningWindow  The recommendation listening-window resolver.
     * @param  SpotifyAlbumSearchService  $spotifyAlbumSearch  The Spotify catalogue fallback service.
     */
    public function __construct(
        private PlaylistNameSuggester $playlistNameSuggester,
        private AlbumSuggestionService $albumSuggestionService,
        private SpotifyAlbumSearchService $spotifyAlbumSearch,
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
        /** @var Collection<int, Album> $playlistAlbums */
        $playlistAlbums = $albumPlaylist->albums;
        $hasSpotifyTracks = $playlistAlbums->contains(function (Album $album): bool {
            /** @var Collection<int, Track> $releaseTracks */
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
        /** @var Collection<int, Album> $albums */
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
