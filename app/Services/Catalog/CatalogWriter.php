<?php

namespace App\Services\Catalog;

use App\Models\Album;
use App\Models\Artist;
use App\Models\SpotifyAlbumCollection;
use App\Models\Track;
use App\Models\TrackAlias;
use App\Services\Spotify\SpotifyReleaseDateNormalizer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;

/**
 * Writes provider data into the canonical artists, albums, and tracks tables.
 */
class CatalogWriter
{
    /**
     * Create a catalogue writer with provider identity persistence enabled.
     *
     * @param  CatalogIdentityWriter  $identityWriter  The provider identity writer.
     */
    public function __construct(
        private readonly CatalogIdentityWriter $identityWriter,
        private readonly SpotifyReleaseDateNormalizer $releaseDateNormalizer,
    ) {}

    /**
     * Upsert a Spotify album and its credited artists, tracks, and membership.
     *
     * @param  array<string, mixed>  $albumData  The Spotify album payload.
     * @param  mixed  $savedAt  The source collection timestamp, when available.
     * @param  string|null  $collectionType  The source collection type.
     * @param  string|null  $playlistId  The source playlist ID, when applicable.
     * @param  Album|null  $canonicalAlbum  An existing album to enrich.
     * @return Album The canonical album record.
     */
    public function spotifyAlbum(
        array $albumData,
        mixed $savedAt = null,
        ?string $collectionType = 'saved',
        ?string $playlistId = null,
        ?Album $canonicalAlbum = null,
    ): Album {
        $title = (string) ($albumData['name'] ?? 'Unknown album');
        $normalisedTitle = $this->normalise($title);
        $primaryArtist = Artist::normaliseName((string) data_get($albumData, 'artists.0.name', ''));
        $album = $canonicalAlbum ?? (isset($albumData['id']) && $albumData['id'] !== ''
            ? Album::query()->where('spotify_id', $albumData['id'])->first()
            : null);
        $album ??= Album::query()
            ->where('normalised_title', $normalisedTitle)
            ->where(fn ($query) => $query->whereNull('spotify_id')->orWhere('spotify_id', $albumData['id'] ?? null))
            ->whereHas('artists', fn ($query) => $query->where('normalised_name', $primaryArtist))
            ->first();
        $album ??= new Album;
        if ($album->spotify_id !== null && isset($albumData['id']) && $album->spotify_id !== $albumData['id']) {
            throw new \RuntimeException('The selected album already has a different Spotify identity.');
        }
        $releaseDate = $this->releaseDateNormalizer->normalize($albumData['release_date'] ?? null);
        $album->fill([
            'title' => $title,
            'normalised_title' => $normalisedTitle,
            'album_type' => $albumData['album_type'] ?? null,
            'spotify_id' => $albumData['id'] ?? null,
            'spotify_uri' => $albumData['uri'] ?? null,
            'spotify_url' => data_get($albumData, 'external_urls.spotify'),
            'total_tracks' => $albumData['total_tracks'] ?? null,
            'release_date' => $releaseDate ?? $album->release_date,
            'release_date_precision' => $releaseDate === null
                ? $album->release_date_precision
                : ($albumData['release_date_precision'] ?? null),
            'cover_image_url' => data_get($albumData, 'images.0.url'),
        ]);
        $album->save();
        $this->identityWriter->syncAlbum($album);

        foreach (Arr::wrap($albumData['artists'] ?? []) as $position => $artistData) {
            if (! is_array($artistData) || ! is_string($artistData['name'] ?? null)) {
                continue;
            }

            $artist = isset($artistData['id']) && $artistData['id'] !== ''
                ? Artist::query()->where('spotify_id', $artistData['id'])->first()
                : null;
            $artist ??= Artist::query()->firstOrNew(['normalised_name' => Artist::normaliseName($artistData['name'])]);
            if ($artist->spotify_id !== null && isset($artistData['id']) && $artist->spotify_id !== $artistData['id']) {
                throw new \RuntimeException('An artist with this name has a different Spotify identity.');
            }
            $artist->fill([
                'name' => $artistData['name'],
                'normalised_name' => Artist::normaliseName($artistData['name']),
                'spotify_id' => $artistData['id'] ?? $artist->spotify_id,
            ]);
            $artist->save();
            $this->identityWriter->syncArtist($artist);
            $album->artists()->syncWithoutDetaching([$artist->id => ['artist_position' => $position]]);
        }

        $this->spotifyAlbumTracks($album, Arr::wrap(data_get($albumData, 'tracks.items', [])));

        if ($collectionType !== null) {
            SpotifyAlbumCollection::query()->updateOrCreate(
                ['album_id' => $album->id, 'collection_type' => $collectionType, 'spotify_playlist_id' => $playlistId],
                ['saved_at' => $savedAt],
            );
        }

        return $album;
    }

    /**
     * Upsert Spotify tracks for an existing album without deleting local data.
     *
     * @param  Album  $album  The canonical album to update.
     * @param  list<array<string, mixed>>  $tracks  The Spotify track payloads.
     */
    public function spotifyAlbumTracks(Album $album, array $tracks): void
    {
        foreach ($tracks as $trackData) {
            if (! is_string($trackData['name'] ?? null)) {
                continue;
            }

            $normalisedTitle = $this->normalise($trackData['name']);
            $discNumber = $trackData['disc_number'] ?? null;
            $trackNumber = $trackData['track_number'] ?? null;
            $track = isset($trackData['id']) && $trackData['id'] !== ''
                ? Track::query()->where('spotify_id', $trackData['id'])->first()
                : null;

            if ($track === null) {
                $track = Track::query()
                    ->where('album_id', $album->id)
                    ->where('normalised_title', $normalisedTitle)
                    ->when(
                        $discNumber !== null,
                        fn ($query) => $query->where(function ($query) use ($discNumber): void {
                            $query->where('disc_number', $discNumber)->orWhereNull('disc_number');
                        }),
                    )
                    ->when(
                        $trackNumber !== null,
                        fn ($query) => $query->where(function ($query) use ($trackNumber): void {
                            $query->where('track_number', $trackNumber)->orWhereNull('track_number');
                        }),
                    )
                    ->orderByRaw('CASE WHEN spotify_id IS NULL THEN 0 ELSE 1 END')
                    ->first();

                $track ??= Track::query()->firstOrNew([
                    'album_id' => $album->id,
                    'normalised_title' => $normalisedTitle,
                    'disc_number' => $discNumber,
                    'track_number' => $trackNumber,
                ]);
            } else {
                if ($track->album_id !== $album->id) {
                    $track->releases()->syncWithoutDetaching([
                        $album->id => [
                            'disc_number' => $discNumber,
                            'track_number' => $trackNumber,
                        ],
                    ]);
                    $track->fill([
                        'title' => $trackData['name'],
                        'normalised_title' => $normalisedTitle,
                        'spotify_uri' => $trackData['uri'] ?? null,
                        'duration_ms' => $trackData['duration_ms'] ?? null,
                    ])->save();
                    $this->identityWriter->syncTrack($track);

                    continue;
                }

                $conflictingTrackExists = Track::query()
                    ->where('album_id', $album->id)
                    ->where('normalised_title', $normalisedTitle)
                    ->when(
                        $discNumber === null,
                        fn ($query) => $query->whereNull('disc_number'),
                        fn ($query) => $query->where('disc_number', $discNumber),
                    )
                    ->when(
                        $trackNumber === null,
                        fn ($query) => $query->whereNull('track_number'),
                        fn ($query) => $query->where('track_number', $trackNumber),
                    )
                    ->where('id', '<>', $track->id)
                    ->exists();

                if ($conflictingTrackExists) {
                    // Preserve both source records when Spotify reuses a track position ambiguously.
                    continue;
                }
            }

            $track->fill([
                'album_id' => $album->id,
                'title' => $trackData['name'],
                'normalised_title' => $normalisedTitle,
                'spotify_id' => $trackData['id'] ?? null,
                'spotify_uri' => $trackData['uri'] ?? null,
                'disc_number' => $discNumber,
                'track_number' => $trackNumber,
                'duration_ms' => $trackData['duration_ms'] ?? null,
            ]);
            try {
                $track->save();
                $track->releases()->syncWithoutDetaching([
                    $album->id => [
                        'disc_number' => $discNumber,
                        'track_number' => $trackNumber,
                    ],
                ]);
                $this->identityWriter->syncTrack($track);
            } catch (QueryException $exception) {
                if ($exception->getCode() !== '23000'
                    || ! str_contains($exception->getMessage(), 'tracks_album_title_position_unique')) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Link one Last.fm scrobble to canonical records when possible.
     *
     * @param  array<string, mixed>  $data  The Last.fm scrobble payload.
     * @return Track|null The linked track, when a track name was available.
     */
    public function lastFmScrobble(array $data): ?Track
    {
        $artistName = (string) ($data['artist_name'] ?? 'Unknown artist');
        $artist = isset($data['artist_mbid']) && $data['artist_mbid'] !== ''
            ? Artist::query()->where('lastfm_mbid', $data['artist_mbid'])->first()
            : null;
        $artist ??= Artist::query()->firstOrNew(['normalised_name' => Artist::normaliseName($artistName)]);
        if ($artist->lastfm_mbid !== null && ! empty($data['artist_mbid']) && $artist->lastfm_mbid !== $data['artist_mbid']) {
            throw new \RuntimeException('An artist with this name has a different Last.fm identity.');
        }
        $artist->fill([
            'name' => $artistName,
            'normalised_name' => Artist::normaliseName($artistName),
            'lastfm_mbid' => $data['artist_mbid'] ?? $artist->lastfm_mbid,
        ]);
        $artist->save();
        $this->identityWriter->syncArtist($artist);

        $albumName = $data['album_name'] ?? null;
        $trackName = (string) ($data['track_name'] ?? 'Unknown track');
        if (! is_string($albumName) || $albumName === '') {
            return null;
        }

        $normalisedAlbumName = $this->normalise($albumName);
        $album = isset($data['album_mbid']) && $data['album_mbid'] !== ''
            ? Album::query()->where('lastfm_mbid', $data['album_mbid'])->first()
            : null;
        $album ??= Album::query()
            ->where('normalised_title', $normalisedAlbumName)
            ->where(fn ($query) => $query->whereNull('lastfm_mbid')->orWhere('lastfm_mbid', $data['album_mbid'] ?? null))
            ->whereHas('artists', fn ($query) => $query->where('normalised_name', $artist->normalised_name))
            ->first();
        $album ??= new Album;
        $album->fill([
            'title' => $albumName,
            'normalised_title' => $normalisedAlbumName,
            'lastfm_mbid' => $data['album_mbid'] ?? $album->lastfm_mbid,
        ]);
        $album->save();
        $this->identityWriter->syncAlbum($album);
        $album->artists()->syncWithoutDetaching([$artist->id => ['artist_position' => 0]]);

        $track = isset($data['track_mbid']) && $data['track_mbid'] !== ''
            ? Track::query()->where('lastfm_mbid', $data['track_mbid'])->first()
            : null;
        $normalisedTrackName = $this->normalise($trackName);
        /** @var EloquentCollection<int, Track> $spotifyTracks */
        $spotifyTracks = $album->releaseTracks()
            ->whereNotNull('tracks.spotify_id')
            ->get();
        $spotifyTrack = $spotifyTracks->first(
            fn (Track $candidate): bool => $this->trackMatchKey($candidate->title) === $this->trackMatchKey($trackName),
        );
        if ($track === null || $track->spotify_id === null) {
            $track = $spotifyTrack ?? $track;
        }

        if ($track instanceof Track && $track->spotify_id !== null) {
            $lastFmMbid = $data['track_mbid'] ?? null;
            $lastFmMbidBelongsToAnotherTrack = $lastFmMbid !== null
                && Track::query()
                    ->where('lastfm_mbid', $lastFmMbid)
                    ->where('id', '!=', $track->id)
                    ->exists();

            TrackAlias::query()->updateOrCreate(
                [
                    'track_id' => $track->id,
                    'source' => 'lastfm',
                    'normalised_name' => $this->trackMatchKey($trackName),
                ],
                [
                    'name' => $trackName,
                    'provider_id' => $lastFmMbidBelongsToAnotherTrack ? null : $lastFmMbid,
                ],
            );

            if ($track->lastfm_mbid === null && ! $lastFmMbidBelongsToAnotherTrack) {
                $track->update(['lastfm_mbid' => $lastFmMbid]);
            }

            return $track;
        }

        $track ??= Track::query()->firstOrNew([
            'album_id' => $album->id,
            'normalised_title' => $normalisedTrackName,
        ]);
        $track->fill([
            'album_id' => $album->id,
            'title' => $trackName,
            'normalised_title' => $normalisedTrackName,
            'lastfm_mbid' => $data['track_mbid'] ?? null,
        ]);
        $track->save();
        $this->identityWriter->syncTrack($track);

        return $track;
    }

    private function normalise(string $value): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($value))) ?? '';
    }

    /**
     * Normalize track titles for conservative cross-provider alias matching.
     */
    private function trackMatchKey(string $value): string
    {
        $normalised = mb_strtolower(trim($value));
        $normalised = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalised) ?? $normalised;

        return trim(preg_replace('/\s+/', ' ', $normalised) ?? '');
    }
}
