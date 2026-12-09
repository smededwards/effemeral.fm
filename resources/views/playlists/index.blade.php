@extends('layouts.app', ['title' => 'Effemeral Playlists · Effemeral'])

@section('content')
    <header class="playlist-page-header">
        <div>
            <p class="archive-kicker">Your library / Effemeral</p>
            <h1 class="playlist-page-title">Playlists</h1>
            <p class="playlist-page-intro">Album-led listening sets you are building, arranging, and keeping.</p>
        </div>
        <a class="archive-secondary-link" href="{{ route('spotify-playlists.index', [], false) }}">Browse Spotify archive
            <span aria-hidden="true">→</span></a>
    </header>

    <section class="playlist-start-panel" aria-labelledby="create-playlist">
        <div>
            <p class="archive-kicker">Start here</p>
            <h2 id="create-playlist">Create an album playlist</h2>
            <p>Add albums, set the order, and review the Spotify sync when it is ready.</p>
        </div>
        <form method="POST" action="{{ route('album-playlists.store', [], false) }}">
            @csrf
            <button class="ef-button ef-button--primary" type="submit">Create Playlist <span aria-hidden="true">→</span></button>
        </form>
    </section>

    <section class="playlist-collection" aria-labelledby="playlist-list">
        <div class="playlist-collection-header">
            <div>
                <p class="archive-kicker">Your library</p>
                <h2 id="playlist-list">Effemeral playlists</h2>
            </div>
            <div class="playlist-summary" aria-label="Playlist summary">
                <span><strong>{{ $playlistCounts['active'] }}</strong> active</span>
                <span><strong>{{ $playlistCounts['draft'] }}</strong> drafts</span>
                <span><strong>{{ $playlistCounts['synced'] }}</strong> synced</span>
                <span><strong>{{ $playlistCounts['attention'] }}</strong> needs attention</span>
                <span><strong>{{ $playlistCounts['archived'] }}</strong> archived</span>
            </div>
        </div>
        <form class="playlist-filter-bar" method="GET" data-playlist-preferences
            action="{{ route('playlists.index', [], false) }}">
            <label class="sr-only" for="playlist-search">Search playlists</label>
            <input id="playlist-search" name="playlist_search" value="{{ $playlistSearch }}"
                placeholder="Search by playlist name" type="search">
            <label class="sr-only" for="playlist-sort">Sort playlists</label>
            <select id="playlist-sort" class="min-w-48" name="playlist_sort">
                <option value="recent" @selected($playlistSort === 'recent')>Recently Updated</option>
                <option value="oldest" @selected($playlistSort === 'oldest')>Oldest Updated</option>
                <option value="a_z" @selected($playlistSort === 'a_z')>A–Z</option>
                <option value="z_a" @selected($playlistSort === 'z_a')>Z–A</option>
            </select>
            <label class="sr-only" for="playlist-view">Playlist view</label>
            <select id="playlist-view" class="min-w-48" name="playlist_view">
                <option value="active" @selected($playlistView === 'active')>Active playlists</option>
                <option value="archived" @selected($playlistView === 'archived')>Archived playlists</option>
                <option value="all" @selected($playlistView === 'all')>All playlists</option>
            </select>
            <button class="ef-button ef-button--default" type="submit">Apply Filters</button>
            @if ($playlistSearch !== '' || $playlistSort !== 'recent' || $playlistView !== 'active')
                    <x-ui.link variant="default" size="sm" href="{{ route('playlists.index', [], false) }}">Clear
                    Filters</x-ui.link>
            @endif
        </form>
        @if ($playlistSearch !== '')
            <p class="playlist-filter-note">Showing playlists matching “{{ $playlistSearch }}”.</p>
        @endif
        @if ($albumPlaylists->isNotEmpty())
            <ul class="playlist-row-list" data-playlist-list>
                @foreach ($albumPlaylists as $albumPlaylist)
                    @php
                        $playlistState = match (true) {
                            $albumPlaylist->archived_at !== null => 'archived',
                            $albumPlaylist->spotify_sync_status === 'synced' => 'synced',
                            $albumPlaylist->spotify_sync_status === 'syncing' => 'syncing',
                            $albumPlaylist->spotify_sync_status === 'failed' => 'attention',
                            default => 'draft',
                        };
                        $playlistStateLabel =
                            $playlistState === 'attention' ? 'Needs attention' : ucfirst($playlistState);
                    @endphp
                    <li class="playlist-row playlist-row--{{ $playlistState }}">
                        <div class="playlist-row-index" aria-hidden="true">
                            {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</div>
                        <div class="playlist-row-main">
                            <div class="playlist-row-title-line">
                                <h3><a
                                        href="{{ route('album-playlists.show', $albumPlaylist, false) }}">{{ $albumPlaylist->name }}</a>
                                </h3>
                                @if ($albumPlaylist->is_pinned)
                                    <x-ui.badge variant="accent">Pinned</x-ui.badge>
                                @endif
                            </div>
                            <p>{{ $albumPlaylist->albums_count }}
                                {{ $albumPlaylist->albums_count === 1 ? 'album' : 'albums' }}</p>
                            <div class="playlist-row-meta">
                                <span>Updated {{ $albumPlaylist->updated_at?->format('Y.m.d H:i') ?? 'not yet' }}</span>
                                @if ($albumPlaylist->spotify_sync_status === 'syncing')
                                    <span>Spotify sync in progress</span>
                                @elseif ($albumPlaylist->spotify_sync_status === 'failed')
                                    <span>Spotify sync needs review</span>
                                @elseif ($albumPlaylist->spotify_playlist_id)
                                    <span>Spotify linked</span>
                                @else
                                    <span>Not linked to Spotify</span>
                                @endif
                            </div>
                        </div>
                        <div class="playlist-row-controls">
                            @php
                                $playlistBadgeVariant = match ($playlistState) {
                                    'synced' => 'accent',
                                    'syncing', 'attention' => 'warning',
                                    default => 'default',
                                };
                            @endphp
                            <x-ui.badge variant="{{ $playlistBadgeVariant }}">{{ $playlistStateLabel }}</x-ui.badge>
                            <div class="playlist-row-actions">
                                <form method="POST" action="{{ route('album-playlists.pin', $albumPlaylist, false) }}">
                                    @csrf
                                    <button class="ef-button ef-button--link ef-button--sm"
                                        type="submit">{{ $albumPlaylist->is_pinned ? 'Unpin' : 'Pin' }}</button>
                                </form>
                                <form method="POST"
                                    action="{{ route('album-playlists.archive', $albumPlaylist, false) }}">
                                    @csrf
                                    <button class="ef-button ef-button--link ef-button--sm"
                                        type="submit">{{ $albumPlaylist->archived_at ? 'Restore' : 'Archive' }}</button>
                                </form>
                                <a href="{{ route('album-playlists.show', $albumPlaylist, false) }}">Manage <span
                                        aria-hidden="true">→</span></a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-5 text-sm text-ef-muted">
                {{ $playlistSearch !== '' ? 'No playlists match your search.' : 'No Effemeral playlists yet. Create a playlist to start arranging full albums.' }}
            </p>
        @endif
    </section>
@endsection
