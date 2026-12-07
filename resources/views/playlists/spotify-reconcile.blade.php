@extends('layouts.app', ['title' => 'Review Spotify additions · ' . $albumPlaylist->name])

@section('content')
    <div class="mx-auto max-w-5xl space-y-8">
        <div>
            <a class="text-sm font-semibold text-ef-accent-strong hover:underline"
                href="{{ route('album-playlists.show', $albumPlaylist, false) }}">← Back to playlist</a>
            <p class="mt-8 text-xs font-semibold tracking-[0.18em] text-ef-accent-strong uppercase">Spotify reconciliation
            </p>
            <h1 class="mt-2 text-3xl font-semibold">Review Spotify additions</h1>
            <p class="mt-3 max-w-3xl text-sm leading-6 text-ef-muted">
                {{ $preview['playlist_name'] }} is linked to this Effemeral playlist. These tracks exist in Spotify but are
                not currently managed by Effemeral. Spotify will not change unless you use the normal sync flow afterwards.
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="border border-ef-line bg-ef-surface p-4">
                <p class="text-xs font-semibold tracking-[0.14em] text-ef-muted uppercase">Spotify-only tracks</p>
                <p class="mt-2 text-2xl font-semibold">{{ $preview['spotify_only_tracks'] }}</p>
            </div>
            <div class="border border-ef-line bg-ef-surface p-4">
                <p class="text-xs font-semibold tracking-[0.14em] text-ef-muted uppercase">Candidate albums</p>
                <p class="mt-2 text-2xl font-semibold">{{ count($preview['albums']) }}</p>
            </div>
            <div class="border border-ef-line bg-ef-surface p-4">
                <p class="text-xs font-semibold tracking-[0.14em] text-ef-muted uppercase">Unavailable items</p>
                <p class="mt-2 text-2xl font-semibold">{{ $preview['unavailable_count'] }}</p>
            </div>
        </div>

        @if ($preview['duplicate_track_count'] > 0 || $preview['unavailable_count'] > 0)
            <div class="border border-amber-500/60 bg-ef-canvas px-4 py-3 text-sm text-amber-200" role="status">
                @if ($preview['duplicate_track_count'] > 0)
                    <p>{{ $preview['duplicate_track_count'] }} duplicate Spotify-only track occurrence(s) are shown once per
                        album.</p>
                @endif
                @if ($preview['unavailable_count'] > 0)
                    <p>Some Spotify playlist items are unavailable and cannot be imported into the catalogue.</p>
                @endif
            </div>
        @endif

        @if ($preview['albums'] !== [])
            <form method="POST" action="{{ route('album-playlists.spotify.reconcile.import', $albumPlaylist, false) }}"
                class="border border-ef-line bg-ef-surface p-5 sm:p-6">
                @csrf
                <input type="hidden" name="snapshot_id" value="{{ $preview['snapshot_id'] }}">
                <div class="flex flex-col gap-3 border-b border-ef-line pb-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="text-xl font-semibold">Spotify-only albums</h2>
                        <p class="mt-2 text-sm text-ef-muted">Select albums to import into the catalogue and add to this
                            Effemeral playlist. Spotify-only content remains untouched by this action.</p>
                    </div>
                    <button class="bg-ef-accent px-4 py-3 text-sm font-semibold text-ef-accent-ink hover:bg-ef-accent-hover"
                        type="submit">Import selected albums</button>
                </div>

                <ul class="mt-4 divide-y divide-ef-line">
                    @foreach ($preview['albums'] as $album)
                        <li class="flex gap-3 py-4">
                            <input class="mt-1" id="spotify-album-{{ $loop->index }}" type="checkbox"
                                name="spotify_album_ids[]" value="{{ $album['spotify_album_id'] }}"
                                @disabled($album['excluded_artist'])>
                            <label class="min-w-0 flex-1" for="spotify-album-{{ $loop->index }}">
                                <span class="font-semibold">{{ $album['title'] }}</span>
                                <span class="mt-1 block text-sm text-ef-muted">{{ $album['artist'] }}</span>
                                <span class="mt-2 block text-xs text-ef-muted">
                                    {{ $album['track_count'] }} Spotify-only track(s)
                                    @if ($album['already_in_playlist'])
                                        · Already in this Effemeral playlist
                                    @elseif ($album['catalogue_album_id'])
                                        · Already in catalogue
                                    @endif
                                    @if ($album['excluded_artist'])
                                        · Excluded by Spotify import policy
                                    @endif
                                </span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </form>
        @else
            <div class="border border-ef-line bg-ef-surface p-6">
                <h2 class="text-xl font-semibold">No importable Spotify additions</h2>
                <p class="mt-2 text-sm text-ef-muted">The linked Spotify playlist has no new supported album additions.</p>
            </div>
        @endif
    </div>
@endsection
