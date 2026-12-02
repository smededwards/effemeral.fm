@extends('layouts.app', ['title' => 'Effemeral Playlists · Effemeral'])

@section('content')
    <header class="flex flex-col gap-5 border-b border-ef-line pb-8 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold tracking-[0.24em] text-ef-accent-strong uppercase">Playlists</p>
            <h1 class="mt-3 text-4xl font-semibold tracking-[-0.04em] sm:text-5xl">Effemeral Playlists</h1>
            <p class="mt-4 max-w-2xl text-base leading-7 text-[#9aa39d]">Create, arrange, and review full-album playlists
                before sending them to Spotify.</p>
        </div>
        <a class="border border-ef-line px-5 py-3 text-sm font-semibold text-ef-accent-soft hover:border-ef-accent"
            href="{{ route('spotify-playlists.index', [], false) }}">Spotify Archive</a>
    </header>

    <section class="border border-ef-accent-line bg-ef-surface p-6 sm:p-8" aria-labelledby="create-playlist">
        <div class="flex flex-col gap-4 border-b border-ef-line pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold tracking-[0.18em] text-ef-accent-strong uppercase">New playlist</p>
                <h2 id="create-playlist" class="mt-2 text-2xl font-semibold">Create an album playlist</h2>
                <p class="mt-2 text-sm text-ef-muted">Add albums, set the order, and review the Spotify sync when it is
                    ready.
                </p>
            </div>
            <form class="flex w-full sm:w-auto" method="POST" action="{{ route('album-playlists.store', [], false) }}">
                @csrf
                <button class="bg-ef-accent px-5 py-3 text-sm font-semibold text-ef-accent-ink hover:bg-ef-accent-hover"
                    type="submit">Create playlist</button>
            </form>
        </div>
    </section>

    <section class="playlist-collection border border-ef-line bg-ef-canvas p-4 sm:p-8" aria-labelledby="playlist-list">
        <div class="flex flex-col gap-3 border-b border-ef-line pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold tracking-[0.18em] text-ef-accent-strong uppercase">Effemeral</p>
                <h2 id="playlist-list" class="mt-2 text-2xl font-semibold">Your playlists</h2>
            </div>
            <form class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row" method="GET"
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
                <button
                    class="border border-ef-line px-4 py-2 text-sm font-semibold text-ef-accent-strong hover:border-ef-accent"
                    type="submit">Search</button>
            </form>
        </div>
        @if ($playlistSearch !== '')
            <p class="mt-4 text-sm text-ef-muted">Showing playlists matching “{{ $playlistSearch }}”.</p>
        @endif
        @if ($albumPlaylists->isNotEmpty())
            <ul class="mt-4 divide-y divide-ef-line" data-playlist-list>
                @foreach ($albumPlaylists as $albumPlaylist)
                    <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-3 sm:py-4">
                        <div>
                            <h3 class="font-semibold">
                                @if ($albumPlaylist->is_pinned)
                                    <span class="mr-2 text-ef-accent-strong" title="Pinned playlist">Pinned</span>
                                @endif
                                @if ($albumPlaylist->archived_at)
                                    <span class="mr-2 text-ef-muted">Archived</span>
                                @endif
                                <a class="hover:text-ef-accent-strong hover:underline"
                                    href="{{ route('album-playlists.show', $albumPlaylist, false) }}">{{ $albumPlaylist->name }}</a>
                            </h3>
                            <p class="mt-1 text-sm text-ef-muted">{{ $albumPlaylist->albums_count }}
                                {{ $albumPlaylist->albums_count === 1 ? 'album' : 'albums' }} ·
                                Status: {{ ucfirst(str_replace('_', ' ', $albumPlaylist->spotify_sync_status)) }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-4">
                            <form method="POST" action="{{ route('album-playlists.pin', $albumPlaylist, false) }}">
                                @csrf
                                <button class="font-semibold text-ef-accent-strong hover:underline" type="submit">
                                    {{ $albumPlaylist->is_pinned ? 'Unpin' : 'Pin' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('album-playlists.archive', $albumPlaylist, false) }}">
                                @csrf
                                <button class="font-semibold text-ef-accent-strong hover:underline" type="submit">
                                    {{ $albumPlaylist->archived_at ? 'Restore' : 'Archive' }}
                                </button>
                            </form>
                            <a class="font-semibold text-ef-accent-strong hover:underline"
                                href="{{ route('album-playlists.show', $albumPlaylist, false) }}">Manage</a>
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
