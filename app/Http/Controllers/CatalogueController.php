<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\AlbumRecommendation;
use App\Models\Artist;
use App\Models\RecommendationRun;
use App\Models\Scrobble;
use App\Models\SpotifySavedAlbum;
use App\Models\Track;
use App\Services\Catalog\CataloguePageService;
use App\Services\Recommendations\AlbumDiscoveryService;
use App\Services\Recommendations\RecommendationListeningWindow;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Handles catalogue browsing and catalogue-driven recommendation drafts.
 */
class CatalogueController extends Controller
{
    /**
     * Show the accepted style catalogue.
     *
     * @return View The style catalogue page.
     */
    public function styles(CataloguePageService $cataloguePageService): View
    {
        return view('catalogue.styles', ['genres' => $cataloguePageService->genres()]);
    }

    /**
     * Search and filter canonical artists and albums.
     *
     * @param  Request  $request  The search and filter request.
     * @return View The catalogue page.
     */
    public function catalogue(Request $request, CataloguePageService $cataloguePageService): View
    {
        return view('catalogue.index', $cataloguePageService->data($request));
    }

    /**
     * Create a reviewable draft from matching incomplete catalogue albums.
     *
     * @param  Request  $request  The discovery criteria.
     * @param  AlbumDiscoveryService  $discoveryService  The album discovery ranking service.
     * @return RedirectResponse The recommendation review redirect.
     */
    public function discoverRecommendations(Request $request, AlbumDiscoveryService $discoveryService): RedirectResponse
    {
        $validated = $request->validate([
            'artist_id' => ['nullable', 'integer', 'exists:artists,id'],
            'album_id' => ['nullable', 'integer', 'exists:albums,id'],
            'genre' => ['required', 'string', 'max:100'],
            'year' => ['required', 'integer', 'between:1900,2100'],
            'listened_within' => ['nullable', 'string', 'in:7_days,1_month,this_year,1_year,all_time'],
        ]);

        if (empty($validated['artist_id']) === empty($validated['album_id'])) {
            return back()->withErrors(['context' => 'Choose one artist or album before generating discovery suggestions.']);
        }

        $selectedAlbum = isset($validated['album_id'])
            ? Album::query()->with(['artists.acceptedGenres'])->findOrFail($validated['album_id'])
            : null;
        $selectedArtist = isset($validated['artist_id'])
            ? Artist::query()->with('acceptedGenres')->findOrFail($validated['artist_id'])
            : null;
        $genre = $this->normalise($validated['genre']);
        $window = $validated['listened_within'] ?? RecommendationListeningWindow::DEFAULT;
        $context = $selectedAlbum ?? $selectedArtist;
        $candidates = $discoveryService->discover($context, $genre, (int) $validated['year'], $window);

        if ($candidates->isEmpty()) {
            return back()->with('error', 'No incomplete catalogue albums matched that style and year.');
        }

        $recommendationRun = DB::transaction(function () use ($candidates): RecommendationRun {
            $run = RecommendationRun::query()->create([
                'source' => 'catalogue_discovery',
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
     * Create a reviewable album draft from an artist's selected discography.
     *
     * @param  Request  $request  The selected artist and release options.
     * @return RedirectResponse The recommendation review redirect.
     */
    public function discographyRecommendations(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'artist_id' => ['required', 'integer', 'exists:artists,id'],
            'include_non_albums' => ['nullable', 'boolean'],
        ]);
        $artist = Artist::query()->findOrFail($validated['artist_id']);
        $includeNonAlbums = (bool) ($validated['include_non_albums'] ?? false);
        /** @var Collection<int, Album> $albums */
        $albums = $artist->albums()
            ->with('releaseTracks')
            ->when(! $includeNonAlbums, fn ($query) => $query->whereIn('album_type', ['album', 'ep']))
            ->where(function ($query): void {
                $query->whereHas('spotifyCollections', fn ($collectionQuery) => $collectionQuery->where('collection_type', 'saved'))
                    ->orWhere(fn ($catalogueQuery) => $catalogueQuery->whereNotNull('musicbrainz_release_group_mbid')->whereNotNull('spotify_id'));
            })
            ->orderBy('release_date')
            ->orderBy('title')
            ->get();
        $savedAlbums = SpotifySavedAlbum::query()
            ->whereIn('spotify_album_id', $albums->pluck('spotify_id')->filter())
            ->get()
            ->keyBy('spotify_album_id');
        $candidates = $albums->filter(fn (Album $album): bool => $album->releaseTracks->pluck('spotify_uri')->contains(fn (mixed $uri): bool => is_string($uri) && str_starts_with($uri, 'spotify:track:'))
            || data_get($savedAlbums->get($album->spotify_id)?->tracks, 'items', []) !== [])
            ->map(fn (Album $album): array => [
                'album' => $album,
                'saved_album' => $savedAlbums->get($album->spotify_id),
                'title' => $album->title,
                'release_date' => $album->release_date,
            ]);

        $matchedSavedAlbumIds = $candidates->pluck('saved_album.id')->filter();
        $unmatchedCandidates = SpotifySavedAlbum::query()
            ->whereNotIn('id', $matchedSavedAlbumIds)
            ->get()
            ->filter(function (SpotifySavedAlbum $savedAlbum) use ($artist, $includeNonAlbums): bool {
                return $this->normalise((string) $savedAlbum->primary_artist_name) === $artist->normalised_name
                    && ($includeNonAlbums || $savedAlbum->album_type === 'album')
                    && data_get($savedAlbum->tracks, 'items', []) !== [];
            })
            ->map(fn (SpotifySavedAlbum $savedAlbum): array => [
                'album' => null,
                'saved_album' => $savedAlbum,
                'title' => $savedAlbum->name,
                'release_date' => $savedAlbum->release_date,
            ]);

        $candidates = $candidates
            ->merge($unmatchedCandidates)
            ->sortBy(fn (array $candidate): string => sprintf('%s-%03d-%s', $candidate['release_date'] ?? '9999', $this->editionPenalty($candidate['title']), $candidate['title']))
            ->groupBy(fn (array $candidate): string => $this->editionTitle($candidate['title']))
            ->map(fn ($variants): array => $variants->sortBy(fn (array $candidate): string => sprintf('%03d-%s', $this->editionPenalty($candidate['title']), $candidate['title']))->first())
            ->sortBy(fn (array $candidate): string => sprintf('%s-%s', $candidate['release_date'] ?? '9999', $candidate['title']))
            ->values();

        if ($candidates->isEmpty()) {
            return back()->with('error', 'No Spotify-playable albums are available for this artist.');
        }

        $recommendationRun = DB::transaction(function () use ($candidates): RecommendationRun {
            $heardTrackIds = Scrobble::query()->whereNotNull('track_id')->pluck('track_id')->flip();
            $run = RecommendationRun::query()->create([
                'source' => 'artist_discography',
                'status' => 'draft',
                'generated_at' => now(),
            ]);

            foreach ($candidates as $position => $candidate) {
                /** @var Album|null $album */
                $album = $candidate['album'];
                /** @var SpotifySavedAlbum|null $savedAlbum */
                $savedAlbum = $candidate['saved_album'];
                $tracks = $album === null ? collect() : $album->releaseTracks;
                $trackUris = $tracks->pluck('spotify_uri')
                    ->filter(fn (mixed $uri): bool => is_string($uri) && str_starts_with($uri, 'spotify:track:'))
                    ->values();
                $trackUris = $trackUris->isNotEmpty() ? $trackUris : collect(data_get($savedAlbum?->tracks, 'items', []))
                    ->filter(fn (mixed $track): bool => is_array($track) && is_string($track['uri'] ?? null))
                    ->map(fn (array $track): string => $track['uri'])
                    ->values();
                $totalTracks = $tracks->count() > 0 ? $tracks->count() : $trackUris->count();
                $heard = $tracks->filter(fn (Track $track): bool => $heardTrackIds->has($track->id))->count();

                AlbumRecommendation::query()->create([
                    'recommendation_run_id' => $run->id,
                    'album_id' => $album?->id,
                    'spotify_saved_album_id' => $savedAlbum?->id,
                    'position' => $position + 1,
                    'heard_tracks' => $heard,
                    'total_tracks' => $totalTracks,
                    'completion_percentage' => $totalTracks === 0 ? 0 : (int) floor(($heard / $totalTracks) * 100),
                ]);
            }

            return $run;
        });

        return redirect()->route('recommendations.review.page', $recommendationRun);
    }

    private function normalise(string $value): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($value))) ?? '';
    }

    private function editionTitle(string $title): string
    {
        $title = preg_replace('/\b(?:remaster(?:ed)?|deluxe|expanded|anniversary|special edition|bonus tracks?)\b/i', '', $title) ?? $title;
        $title = preg_replace('/[^\pL\pN]+/u', ' ', $title) ?? $title;

        return $this->normalise($title);
    }

    private function editionPenalty(string $title): int
    {
        return match (true) {
            preg_match('/\banniversary\b/i', $title) === 1 => 3,
            preg_match('/\b(?:deluxe|expanded|special edition|bonus tracks?)\b/i', $title) === 1 => 2,
            preg_match('/\bremaster(?:ed)?\b/i', $title) === 1 => 1,
            default => 0,
        };
    }
}
