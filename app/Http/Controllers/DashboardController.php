<?php

namespace App\Http\Controllers;

use App\Models\AlbumPlaylist;
use App\Models\SpotifyPlaylist;
use App\Models\SpotifyPlaylistImportRun;
use App\Services\Imports\ImportStatusPageService;
use App\Services\Library\LibraryPageService;
use App\Services\Playlists\SpotifyPlaylistOverviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Serves the main application overview, library, and playlist archives.
 */
class DashboardController extends Controller
{
    /** Show the playlist-first application overview. */
    public function index(): View
    {
        $albumPlaylists = AlbumPlaylist::query()->withCount('albums')->whereNull('archived_at')->orderByDesc('is_pinned')->orderBy('name')->get();

        return view('dashboard', [
            'albumPlaylists' => $albumPlaylists,
            'playlistCount' => $albumPlaylists->count(),
            'playlistAlbumCount' => $albumPlaylists->sum('albums_count'),
        ]);
    }

    /** Show import status and retry controls. */
    public function imports(ImportStatusPageService $importStatusPageService): View
    {
        return view('imports.index', $importStatusPageService->data());
    }

    /** Show the imported saved-album library. */
    public function library(Request $request, LibraryPageService $libraryPageService): View
    {
        return view('library.index', $libraryPageService->data($request));
    }

    /** Show Effemeral album playlists. */
    public function playlists(Request $request): View
    {
        $playlistSearch = trim((string) $request->query('playlist_search'));
        $playlistSort = $this->playlistSort($request->query('playlist_sort'));
        $playlistView = $this->playlistView($request->query('playlist_view'));
        $playlistCounts = [
            'active' => AlbumPlaylist::query()->whereNull('archived_at')->count(),
            'archived' => AlbumPlaylist::query()->whereNotNull('archived_at')->count(),
            'draft' => AlbumPlaylist::query()->where('spotify_sync_status', 'draft')->count(),
            'synced' => AlbumPlaylist::query()->where('spotify_sync_status', 'synced')->count(),
            'attention' => AlbumPlaylist::query()->whereIn('spotify_sync_status', ['failed', 'syncing'])->count(),
        ];
        $albumPlaylists = AlbumPlaylist::query()
            ->withCount('albums')
            ->when($playlistView === 'active', fn ($query) => $query->whereNull('archived_at'))
            ->when($playlistView === 'archived', fn ($query) => $query->whereNotNull('archived_at'))
            ->when($playlistSearch !== '', fn ($query) => $query->where('name', 'like', '%'.$playlistSearch.'%'));

        return view('playlists.index', [
            'albumPlaylists' => $this->sortPlaylists($albumPlaylists->orderByDesc('is_pinned'), $playlistSort, 'updated_at')->get(),
            'playlistSearch' => $playlistSearch,
            'playlistSort' => $playlistSort,
            'playlistView' => $playlistView,
            'playlistCounts' => $playlistCounts,
        ]);
    }

    /** Show imported Spotify playlists for browsing and audit work. */
    public function spotifyPlaylists(Request $request, SpotifyPlaylistOverviewService $overviewService): View
    {
        $search = trim((string) $request->query('playlist_search'));
        $playlistSort = $this->playlistSort($request->query('playlist_sort'));
        $playlistView = $this->spotifyPlaylistView($request->query('playlist_view'));
        $spotifyPlaylists = SpotifyPlaylist::query()
            ->with(['items.album'])
            ->withCount(['items', 'items as album_items_count' => fn ($query) => $query->whereNotNull('album_id')])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($playlistView === 'active', fn ($query) => $query->whereNull('archived_at'))
            ->when($playlistView === 'archived', fn ($query) => $query->whereNotNull('archived_at'));
        $playlists = $this->sortPlaylists($spotifyPlaylists, $playlistSort, 'last_synced_at')->paginate(25)->withQueryString();
        $playlists->getCollection()->transform(function (SpotifyPlaylist $playlist) use ($overviewService): SpotifyPlaylist {
            foreach ($overviewService->status($playlist) as $key => $value) {
                $playlist->setAttribute($key, $value);
            }

            return $playlist;
        });

        return view('spotify-playlists.index', [
            'playlists' => $playlists,
            'playlistSearch' => $search,
            'playlistSort' => $playlistSort,
            'playlistView' => $playlistView,
            'latestPlaylistImport' => SpotifyPlaylistImportRun::query()->latest()->first(),
            'failedPlaylists' => SpotifyPlaylist::query()->whereNotNull('last_import_error')->latest('last_import_attempted_at')->get(),
        ]);
    }

    /** Toggle the local Spotify archive state without changing Spotify. */
    public function toggleSpotifyPlaylistArchive(SpotifyPlaylist $spotifyPlaylist): RedirectResponse
    {
        $isArchived = $spotifyPlaylist->archived_at !== null;
        $spotifyPlaylist->update(['archived_at' => $isArchived ? null : now()]);

        return back()->with('success', $isArchived
            ? 'Spotify playlist restored to the active archive.'
            : 'Spotify playlist archived locally. Spotify was not changed.');
    }

    private function playlistView(mixed $view): string
    {
        return match ($view) {
            'archived' => 'archived',
            'all' => 'all',
            default => 'active',
        };
    }

    private function playlistSort(mixed $sort): string
    {
        return match ($sort) {
            'oldest' => 'oldest',
            'a_z' => 'a_z',
            'z_a' => 'z_a',
            default => 'recent',
        };
    }

    private function spotifyPlaylistView(mixed $view): string
    {
        return match ($view) {
            'archived' => 'archived',
            'all' => 'all',
            default => 'active',
        };
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query  The playlist query.
     * @param  string  $sort  The normalised sort option.
     * @param  string  $updatedColumn  The model column representing its latest update.
     * @return Builder<TModel> The sorted query.
     */
    private function sortPlaylists(Builder $query, string $sort, string $updatedColumn): Builder
    {
        return match ($sort) {
            'oldest' => $query->orderBy($updatedColumn)->orderBy('name'),
            'a_z' => $query->orderBy('name')->orderByDesc($updatedColumn),
            'z_a' => $query->orderByDesc('name')->orderByDesc($updatedColumn),
            default => $query->orderByDesc($updatedColumn)->orderBy('name'),
        };
    }
}
