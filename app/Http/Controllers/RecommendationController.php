<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\AlbumRecommendation;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\RecommendationRun;
use App\Models\SpotifySavedAlbum;
use App\Services\Catalog\GenreWriter;
use App\Services\Recommendations\AlbumCompletionService;
use App\Services\Recommendations\RecommendationListeningWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Handles recommendation browsing, drafting, review, and completion overrides.
 */
class RecommendationController extends Controller
{
    /**
     * Show incomplete albums and recommendation controls.
     *
     * @return View The recommendation page.
     */
    public function index(
        Request $request,
        AlbumCompletionService $completionService,
        RecommendationListeningWindow $listeningWindow,
    ): View {
        $validated = $request->validate([
            'listened_within' => ['nullable', 'string', 'in:7_days,1_month,this_year,1_year,all_time'],
        ]);
        $window = $validated['listened_within'] ?? RecommendationListeningWindow::DEFAULT;

        return view('recommendations.index', [
            'incompleteAlbums' => $completionService->incompleteAlbums($window),
            'recommendationListeningWindows' => $listeningWindow->options(),
            'selectedListeningWindow' => $window,
            'latestRecommendation' => RecommendationRun::query()
                ->with('albumRecommendations.album', 'albumRecommendations.spotifySavedAlbum')
                ->latest()
                ->first(),
        ]);
    }

    /** Create a recommendation draft from the current incomplete catalogue. */
    public function generate(Request $request, AlbumCompletionService $completionService): RedirectResponse
    {
        $validated = $request->validate([
            'listened_within' => ['nullable', 'string', 'in:7_days,1_month,this_year,1_year,all_time'],
        ]);
        $albums = $completionService->incompleteAlbums($validated['listened_within'] ?? RecommendationListeningWindow::DEFAULT);

        if ($albums->isEmpty()) {
            return back()->with('error', 'No incomplete albums are available for recommendation.');
        }

        $run = RecommendationRun::query()->create(['source' => 'lastfm_spotify', 'status' => 'draft', 'generated_at' => now()]);
        foreach ($albums as $position => $album) {
            AlbumRecommendation::query()->create([
                'recommendation_run_id' => $run->id,
                'album_id' => $album['canonical_id'] ?? null,
                'spotify_saved_album_id' => $album['id'],
                'position' => $position + 1,
                'heard_tracks' => $album['heard'],
                'total_tracks' => $album['total'],
                'completion_percentage' => $album['percentage'],
            ]);
        }

        return back()->with('success', 'Draft album recommendations generated.');
    }

    /** Apply a manual genre override to an artist. */
    public function updateArtistGenres(Request $request, Artist $artist, GenreWriter $genreWriter): RedirectResponse
    {
        $validated = $request->validate(['genres' => ['nullable', 'string', 'max:2000']]);
        $genres = preg_split('/[,\n]+/', (string) ($validated['genres'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $genreWriter->applyManualOverride($artist, array_map('trim', $genres ?: []));

        return back()->with('success', 'Artist genres updated.');
    }

    /** Remove a genre from an artist's accepted catalogue metadata. */
    public function removeArtistGenre(Artist $artist, Genre $genre, GenreWriter $genreWriter): RedirectResponse
    {
        $genreWriter->remove($artist, $genre);

        return back()->with('success', 'Artist genre removed.');
    }

    /** Create a draft from albums selected by the user. */
    public function createManual(Request $request, AlbumCompletionService $completionService): RedirectResponse
    {
        $validated = $request->validate([
            'album_ids' => ['required', 'array', 'min:1'],
            'album_ids.*' => ['integer', 'distinct', 'exists:spotify_saved_albums,id'],
        ]);
        $albums = SpotifySavedAlbum::query()->whereIn('id', $validated['album_ids'])->get()->keyBy('id');
        $run = RecommendationRun::query()->create(['source' => 'spotify_saved_albums', 'status' => 'draft', 'generated_at' => now()]);

        foreach ($validated['album_ids'] as $position => $albumId) {
            $album = $albums->get($albumId);
            $progress = $completionService->progress($album);
            AlbumRecommendation::query()->create([
                'recommendation_run_id' => $run->id,
                'album_id' => $progress['canonical_id'],
                'spotify_saved_album_id' => $album->id,
                'position' => $position + 1,
                'heard_tracks' => $progress['heard'],
                'total_tracks' => $progress['total'],
                'completion_percentage' => $progress['percentage'],
            ]);
        }

        return back()->with('success', 'Manual album playlist draft created.');
    }

    /** Append selected albums to an existing unsynced recommendation draft. */
    public function addAlbums(Request $request, RecommendationRun $recommendationRun, AlbumCompletionService $completionService): RedirectResponse
    {
        if ($recommendationRun->spotify_playlist_id !== null || $recommendationRun->status === 'synced') {
            return back()->with('error', 'This recommendation draft has already been synced to Spotify.');
        }
        $validated = $request->validate([
            'album_ids' => ['required', 'array', 'min:1'],
            'album_ids.*' => ['integer', 'distinct', 'exists:spotify_saved_albums,id'],
        ]);
        $existingAlbumIds = $recommendationRun->albumRecommendations()->pluck('spotify_saved_album_id');
        $albums = SpotifySavedAlbum::query()->whereIn('id', $validated['album_ids'])->whereNotIn('id', $existingAlbumIds)->get();
        if ($albums->count() !== count($validated['album_ids'])) {
            return back()->withErrors(['album_ids' => 'One or more selected albums are already in this draft.']);
        }
        $position = (int) ($recommendationRun->albumRecommendations()->max('position') ?? 0);
        DB::transaction(function () use ($albums, $position, $recommendationRun, $completionService): void {
            foreach ($albums as $offset => $album) {
                $progress = $completionService->progress($album);
                AlbumRecommendation::query()->create([
                    'recommendation_run_id' => $recommendationRun->id,
                    'album_id' => $progress['canonical_id'],
                    'spotify_saved_album_id' => $album->id,
                    'position' => $position + $offset + 1,
                    'heard_tracks' => $progress['heard'],
                    'total_tracks' => $progress['total'],
                    'completion_percentage' => $progress['percentage'],
                ]);
            }
        });

        return back()->with('success', 'Albums added to the recommendation draft.');
    }

    /** Remove an album from an unsynced recommendation draft. */
    public function removeAlbum(RecommendationRun $recommendationRun, AlbumRecommendation $albumRecommendation): RedirectResponse
    {
        if ($recommendationRun->spotify_playlist_id !== null || $recommendationRun->status === 'synced') {
            return back()->with('error', 'This recommendation draft has already been synced to Spotify.');
        }
        abort_unless($albumRecommendation->recommendation_run_id === $recommendationRun->id, 404);
        DB::transaction(function () use ($albumRecommendation, $recommendationRun): void {
            $albumRecommendation->delete();
            /** @var Collection<int, AlbumRecommendation> $remaining */
            $remaining = $recommendationRun->albumRecommendations()->get();
            foreach ($remaining as $recommendation) {
                $recommendation->update(['position' => $recommendation->position + $remaining->count()]);
            }
            foreach ($remaining->values() as $position => $recommendation) {
                $recommendation->update(['position' => $position + 1]);
            }
        });

        return back()->with('success', 'Album removed from the recommendation draft.');
    }

    /** Save the reviewed order and playlist name for a recommendation draft. */
    public function review(Request $request, RecommendationRun $recommendationRun): RedirectResponse
    {
        $validated = $request->validate([
            'positions' => ['required', 'array'],
            'positions.*' => ['required', 'integer', 'min:1'],
            'included' => ['array'],
            'included.*' => ['integer'],
        ]);
        /** @var Collection<int, AlbumRecommendation> $recommendations */
        $recommendations = $recommendationRun->albumRecommendations()->get();
        $positions = collect($validated['positions'])->mapWithKeys(fn (mixed $position, string $id): array => [(int) $id => (int) $position]);
        $recommendationIds = $recommendations->pluck('id')->map(fn (int|string $id): int => (int) $id)->all();
        if ($positions->keys()->sort()->values()->all() !== collect($recommendationIds)->sort()->values()->all()) {
            return back()->withErrors(['positions' => 'The recommendation list has changed. Reload the page and try again.']);
        }
        $positionValues = $positions->values();
        if ($positionValues->unique()->count() !== $recommendations->count() || $positionValues->min() !== 1 || $positionValues->max() !== $recommendations->count()) {
            return back()->withErrors(['positions' => 'Each album must have a unique position.']);
        }
        $includedIds = collect($validated['included'] ?? [])->map(fn (int $id): int => $id);
        if ($includedIds->diff($recommendationIds)->isNotEmpty()) {
            return back()->withErrors(['included' => 'The recommendation list has changed. Reload the page and try again.']);
        }
        DB::transaction(function () use ($includedIds, $positions, $recommendations): void {
            $offset = $recommendations->count();
            foreach ($recommendations as $recommendation) {
                $recommendation->update(['position' => $recommendation->position + $offset]);
            }
            foreach ($recommendations as $recommendation) {
                $recommendation->update(['position' => $positions->get($recommendation->id), 'included' => $includedIds->contains($recommendation->id)]);
            }
        });

        return back()->with('success', 'Recommendation draft review saved.');
    }

    /** Mark a saved album as complete. */
    public function markComplete(SpotifySavedAlbum $album): RedirectResponse
    {
        $album->update(['completion_override' => true]);

        return back()->with('success', 'Album marked as heard.');
    }

    /** Mark a saved album as incomplete. */
    public function markIncomplete(SpotifySavedAlbum $album): RedirectResponse
    {
        $album->update(['completion_override' => false]);

        return back()->with('success', 'Album marked as incomplete.');
    }

    /** Remove a manual completion override. */
    public function clearCompletionOverride(SpotifySavedAlbum $album): RedirectResponse
    {
        $album->update(['completion_override' => null]);

        return back()->with('success', 'Album completion override cleared.');
    }
}
