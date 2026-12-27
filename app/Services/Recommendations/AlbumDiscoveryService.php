<?php

namespace App\Services\Recommendations;

use App\Models\Album;
use App\Models\AlbumPlaylist;
use App\Models\Artist;
use App\Models\Scrobble;
use App\Models\SpotifySavedAlbum;
use App\Models\Track;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Ranks existing catalogue albums for a reviewable discovery draft.
 */
class AlbumDiscoveryService
{
    /**
     * Create the discovery service.
     *
     * @param  RecommendationListeningWindow  $listeningWindow  The listening-window resolver.
     */
    public function __construct(private readonly RecommendationListeningWindow $listeningWindow) {}

    /**
     * Find incomplete albums matching a discovery context.
     *
     * @param  Album|Artist  $context  The selected album or artist.
     * @param  string  $genre  The normalised genre to match.
     * @param  int  $year  The requested release year.
     * @param  string  $window  The listening window used to exclude completed albums.
     * @return Collection<int, array{album: Album, saved_album: SpotifySavedAlbum|null, heard: int, total: int, percentage: int, score: int, match_reason: string}> The ranked candidates.
     */
    public function discover(Album|Artist $context, string $genre, int $year, string $window): Collection
    {
        $contextArtistIds = $this->contextArtistIds($context);
        $contextGenres = $this->contextGenres($context);
        $heardTrackIds = $this->heardTrackIds($window);
        $query = Album::query()
            ->with(['artists.acceptedGenres', 'releaseTracks'])
            ->where('release_date', 'like', $year.'%')
            ->whereHas('releaseTracks')
            ->whereDoesntHave('artists', fn ($query) => $query->whereIn('artists.id', $contextArtistIds))
            ->where(function ($query): void {
                $query
                    ->whereIn('canonical_release_type', ['album', 'ep'])
                    ->orWhere(function ($query): void {
                        $query->whereNull('canonical_release_type')
                            ->where(function ($query): void {
                                $query->whereNull('album_type')
                                    ->orWhereIn('album_type', ['album', 'ep']);
                            });
                    });
            });
        $best = collect();
        $query->chunkById(200, function ($albums) use ($contextGenres, $genre, $heardTrackIds, $year, &$best): void {
            $savedAlbums = SpotifySavedAlbum::query()
                ->whereIn('spotify_album_id', $albums->pluck('spotify_id')->filter())
                ->get()
                ->keyBy('spotify_album_id');

            $ranked = $albums
                ->map(function (Album $album) use ($contextGenres, $genre, $heardTrackIds, $savedAlbums, $year): ?array {
                    /** @var EloquentCollection<int, Artist> $artists */
                    $artists = $album->getRelation('artists');
                    /** @var EloquentCollection<int, Track> $tracks */
                    $tracks = $album->getRelation('releaseTracks');
                    $albumGenres = $artists->flatMap(fn (Artist $artist) => $artist->acceptedGenres->pluck('normalised_name'))
                        ->unique()
                        ->values();

                    if (! $albumGenres->contains($genre)) {
                        return null;
                    }

                    $savedAlbum = $savedAlbums->get($album->spotify_id);
                    $heard = $tracks->filter(fn (Track $track): bool => $heardTrackIds->has($track->id))->count();
                    if ($savedAlbum?->completion_override === true
                        || ($album->total_tracks !== null && $tracks->count() !== $album->total_tracks)
                        || ($savedAlbum?->completion_override !== false && $heard === $tracks->count())) {
                        return null;
                    }

                    $percentage = (int) floor(($heard / $tracks->count()) * 100);
                    $spotifyTracks = $tracks->filter(fn (Track $track): bool => $this->hasSpotifyIdentity($track))->count();
                    $contextGenreMatch = $albumGenres
                        ->intersect($contextGenres)
                        ->reject(fn (string $name): bool => $name === $genre)
                        ->isNotEmpty();
                    $score = 50 + ($contextGenreMatch ? 10 : 0) + 20 + max(0, 20 - (int) floor($percentage / 5));
                    $score += $spotifyTracks === $tracks->count() ? 10 : ($spotifyTracks > 0 ? 5 : 0);

                    return [
                        'album' => $album,
                        'saved_album' => $savedAlbum,
                        'heard' => $heard,
                        'total' => $tracks->count(),
                        'percentage' => $percentage,
                        'score' => $score,
                        'match_reason' => $this->matchReason(
                            $genre,
                            $year,
                            $heard,
                            $tracks->count(),
                            $spotifyTracks,
                            $contextGenreMatch,
                            $score,
                        ),
                    ];
                })
                ->filter();
            $best = $best->concat($ranked)
                ->sortBy(fn (array $candidate): string => sprintf('%03d-%s', 100 - $candidate['score'], $candidate['album']->title))
                ->take(10)
                ->values();
        });

        return $best;
    }

    /**
     * Find related albums using the contents of an Effemeral playlist as context.
     *
     * @param  AlbumPlaylist  $playlist  The playlist whose albums define the context.
     * @param  string  $window  The listening window used to exclude completed albums.
     * @return Collection<int, array{album: Album, saved_album: SpotifySavedAlbum|null, heard: int, total: int, percentage: int, score: int, match_reason: string}> The ranked candidates.
     */
    public function discoverForPlaylist(AlbumPlaylist $playlist, string $window): Collection
    {
        $playlist->load('albums.artists.acceptedGenres', 'albums.releaseTracks');
        /** @var EloquentCollection<int, Album> $playlistAlbums */
        $playlistAlbums = $playlist->albums;
        $playlistAlbumIds = $playlistAlbums->modelKeys();
        $contextArtistIds = $playlistAlbums
            ->flatMap(fn (Album $album) => $album->artists->modelKeys())
            ->unique()
            ->values()
            ->all();
        $contextGenres = $playlistAlbums
            ->flatMap(function (Album $album): Collection {
                /** @var EloquentCollection<int, Artist> $artists */
                $artists = $album->artists;

                return $artists->flatMap(
                    fn (Artist $artist): Collection => $artist->acceptedGenres->pluck('normalised_name')
                );
            })
            ->unique()
            ->values();
        $contextYears = $playlistAlbums
            ->map(fn (Album $album): ?int => $this->releaseYear($album))
            ->filter(fn (?int $year): bool => $year !== null)
            ->map(fn (?int $year): int => (int) $year)
            ->values();

        if ($contextGenres->isEmpty()) {
            return collect();
        }

        $heardTrackIds = $this->heardTrackIds($window);
        $query = Album::query()
            ->with(['artists.acceptedGenres', 'releaseTracks'])
            ->whereHas('releaseTracks')
            ->whereHas('artists.acceptedGenres', fn ($query) => $query->whereIn('genres.normalised_name', $contextGenres->all()))
            ->whereNotIn('albums.id', $playlistAlbumIds)
            ->where(function ($query): void {
                $query
                    ->whereIn('canonical_release_type', ['album', 'ep'])
                    ->orWhere(function ($query): void {
                        $query->whereNull('canonical_release_type')
                            ->where(function ($query): void {
                                $query->whereNull('album_type')
                                    ->orWhereIn('album_type', ['album', 'ep']);
                            });
                    });
            });
        $best = collect();
        $query->chunkById(200, function ($albums) use ($contextArtistIds, $contextGenres, $contextYears, $heardTrackIds, &$best): void {
            $savedAlbums = SpotifySavedAlbum::query()
                ->whereIn('spotify_album_id', $albums->pluck('spotify_id')->filter())
                ->get()
                ->keyBy('spotify_album_id');

            $ranked = $albums
                ->map(function (Album $album) use ($contextArtistIds, $contextGenres, $contextYears, $heardTrackIds, $savedAlbums): ?array {
                    /** @var EloquentCollection<int, Artist> $artists */
                    $artists = $album->getRelation('artists');
                    /** @var EloquentCollection<int, Track> $tracks */
                    $tracks = $album->getRelation('releaseTracks');
                    $albumGenres = $artists->flatMap(fn (Artist $artist) => $artist->acceptedGenres->pluck('normalised_name'))
                        ->unique()
                        ->values();
                    $styleMatches = $albumGenres->intersect($contextGenres)->values();

                    if ($styleMatches->isEmpty()) {
                        return null;
                    }

                    $savedAlbum = $savedAlbums->get($album->spotify_id);
                    $heard = $tracks->filter(fn (Track $track): bool => $heardTrackIds->has($track->id))->count();
                    if ($savedAlbum?->completion_override === true
                        || ($album->total_tracks !== null && $tracks->count() !== $album->total_tracks)
                        || ($savedAlbum?->completion_override !== false && $heard === $tracks->count())) {
                        return null;
                    }

                    $percentage = (int) floor(($heard / $tracks->count()) * 100);
                    $spotifyTracks = $tracks->filter(fn (Track $track): bool => $this->hasSpotifyIdentity($track))->count();
                    $artistMatch = $artists->pluck('id')->intersect($contextArtistIds)->isNotEmpty();
                    $year = $this->releaseYear($album);
                    $yearFit = $this->playlistYearFit($year, $contextYears);
                    $score = 40 + min(20, $styleMatches->count() * 10)
                        + ($artistMatch ? 15 : 0)
                        + $yearFit
                        + max(0, 20 - (int) floor($percentage / 5));
                    $score += $spotifyTracks === $tracks->count() ? 10 : ($spotifyTracks > 0 ? 5 : 0);

                    return [
                        'album' => $album,
                        'saved_album' => $savedAlbum,
                        'heard' => $heard,
                        'total' => $tracks->count(),
                        'percentage' => $percentage,
                        'score' => $score,
                        'match_reason' => $this->playlistMatchReason(
                            $styleMatches,
                            $artistMatch,
                            $year,
                            $heard,
                            $tracks->count(),
                            $spotifyTracks,
                            $score,
                        ),
                    ];
                })
                ->filter();
            $best = $best->concat($ranked)
                ->sortBy(fn (array $candidate): string => sprintf('%03d-%s', 200 - $candidate['score'], $candidate['album']->title))
                ->take(10)
                ->values();
        });

        return $best;
    }

    /**
     * Return the release year used by playlist context matching.
     *
     * @param  Album  $album  The album to inspect.
     * @return int|null The four-digit release year, when known.
     */
    private function releaseYear(Album $album): ?int
    {
        $year = substr((string) $album->release_date, 0, 4);

        return preg_match('/^\d{4}$/', $year) === 1 ? (int) $year : null;
    }

    /**
     * Score how closely a candidate release year matches the playlist.
     *
     * @param  int|null  $year  The candidate release year.
     * @param  Collection<int, int>  $contextYears  The playlist release years.
     * @return int The year-fit score from zero to fifteen.
     */
    private function playlistYearFit(?int $year, Collection $contextYears): int
    {
        if ($year === null || $contextYears->isEmpty()) {
            return 0;
        }

        $distance = $contextYears->map(fn (int $contextYear): int => abs($year - $contextYear))->min();

        return max(0, 15 - min(15, (int) $distance));
    }

    /**
     * Explain the playlist signals used to rank a candidate.
     *
     * @param  Collection<int, string>  $styleMatches  The shared accepted styles.
     * @param  bool  $artistMatch  Whether the candidate shares an artist.
     * @param  int|null  $year  The candidate release year.
     * @param  int  $heard  The number of heard tracks.
     * @param  int  $total  The total canonical track count.
     * @param  int  $spotifyTracks  The number of Spotify-linked tracks.
     * @param  int  $score  The deterministic candidate score.
     * @return string The human-readable match explanation.
     */
    private function playlistMatchReason(
        Collection $styleMatches,
        bool $artistMatch,
        ?int $year,
        int $heard,
        int $total,
        int $spotifyTracks,
        int $score,
    ): string {
        $spotify = $spotifyTracks === $total
            ? 'Spotify tracks complete'
            : ($spotifyTracks > 0 ? $spotifyTracks.' of '.$total.' Spotify tracks' : 'No Spotify tracks');
        $artist = $artistMatch ? ' · Related artist' : '';
        $releaseYear = $year === null ? 'Release year unknown' : 'Release year: '.$year;

        return 'Score: '.$score.' · Playlist styles: '.$styleMatches->implode(', ').$artist.' · '.$releaseYear.' · '
            .($total - $heard).' of '.$total.' tracks unheard · '.$spotify;
    }

    /**
     * Resolve the artists that define the discovery context.
     *
     * @param  Album|Artist  $context  The selected album or artist.
     * @return list<int> The context artist IDs.
     */
    private function contextArtistIds(Album|Artist $context): array
    {
        if ($context instanceof Artist) {
            return [$context->id];
        }

        return $context->artists->modelKeys();
    }

    /**
     * Resolve the styles attached to the discovery context.
     *
     * @param  Album|Artist  $context  The selected album or artist.
     * @return Collection<int, string> The normalised context styles.
     */
    private function contextGenres(Album|Artist $context): Collection
    {
        $artists = $context instanceof Artist ? collect([$context]) : $context->artists;

        return $artists
            ->flatMap(fn (Artist $artist) => $artist->acceptedGenres->pluck('normalised_name'))
            ->unique()
            ->values();
    }

    /**
     * Resolve track IDs heard within the selected listening window.
     *
     * @param  string  $window  The requested listening window.
     * @return Collection<int, int> Heard canonical track IDs keyed for lookup.
     */
    private function heardTrackIds(string $window): Collection
    {
        return Scrobble::query()
            ->whereNotNull('track_id')
            ->when($this->listeningWindow->cutoff($window), fn ($query, $cutoff) => $query->where('listened_at', '>=', $cutoff))
            ->distinct()
            ->pluck('track_id')
            ->flip();
    }

    /**
     * Determine whether a canonical track can be used by Spotify.
     *
     * @param  Track  $track  The canonical track to inspect.
     * @return bool Whether the track has a Spotify identity.
     */
    private function hasSpotifyIdentity(Track $track): bool
    {
        return is_string($track->spotify_uri) && str_starts_with($track->spotify_uri, 'spotify:track:')
            || is_string($track->spotify_id) && $track->spotify_id !== '';
    }

    /**
     * Explain the signals used to rank a candidate.
     *
     * @param  string  $genre  The matching genre.
     * @param  int  $year  The matching release year.
     * @param  int  $heard  The number of heard tracks.
     * @param  int  $total  The total canonical track count.
     * @param  int  $spotifyTracks  The number of Spotify-linked tracks.
     * @param  bool  $contextGenreMatch  Whether another context genre also matched.
     * @param  int  $score  The deterministic candidate score.
     * @return string The human-readable match explanation.
     */
    private function matchReason(
        string $genre,
        int $year,
        int $heard,
        int $total,
        int $spotifyTracks,
        bool $contextGenreMatch,
        int $score,
    ): string {
        $spotify = $spotifyTracks === $total
            ? 'Spotify tracks complete'
            : ($spotifyTracks > 0 ? $spotifyTracks.' of '.$total.' Spotify tracks' : 'No Spotify tracks');
        $context = $contextGenreMatch ? ' · Related to the selected style' : '';

        return 'Score: '.$score.' · Genre: '.$genre.' · Release year: '.$year.' · '
            .($total - $heard).' of '.$total.' tracks unheard · '.$spotify.$context;
    }
}
