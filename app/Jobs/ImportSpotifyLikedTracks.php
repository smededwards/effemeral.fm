<?php

namespace App\Jobs;

use App\Console\ImportProgress;
use App\Models\SpotifyImportRun;
use App\Models\SpotifyLikedTrack;
use App\Models\Track;
use App\Services\Catalog\CatalogWriter;
use App\Services\Spotify\SpotifyClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Imports Spotify liked tracks into the canonical catalogue.
 */
class ImportSpotifyLikedTracks implements ShouldQueue
{
    use Queueable;

    /**
     * @param  int  $importRunId  The persisted import run to update.
     */
    public function __construct(public int $importRunId) {}

    /**
     * Import liked tracks idempotently and update the run counters.
     *
     * @param  SpotifyClient  $client  The Spotify API client.
     * @param  CatalogWriter|null  $catalog  The canonical catalogue writer.
     */
    public function handle(
        SpotifyClient $client,
        ?CatalogWriter $catalog = null,
        ?ImportProgress $progress = null,
    ): void {
        $catalog ??= app(CatalogWriter::class);
        $run = SpotifyImportRun::query()->findOrFail($this->importRunId);
        $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);

        try {
            $items = $client->likedTracks($run->requested_limit === null ? null : (int) $run->requested_limit);
            $imported = 0;
            $updated = 0;
            $skipped = 0;
            foreach ($items as $item) {
                $track = $item['track'] ?? null;
                if (! is_array($track) || ! is_array($track['album'] ?? null)) {
                    $skipped++;

                    continue;
                }

                $progress?->line('Track: '.($track['name'] ?? 'Unknown track').' — '
                    .collect($track['artists'] ?? [])->pluck('name')->filter()->implode(', ')
                    .' | Album: '.data_get($track, 'album.name', 'Unknown album')
                    .' | Spotify ID '.($track['id'] ?? 'unknown').'.');

                $album = $catalog->spotifyAlbum($track['album'], null, 'liked');
                $catalog->spotifyAlbumTracks($album, [$track]);
                /**
                 * @var Track|null $canonicalTrack
                 */
                $canonicalTrack = $album->releaseTracks()->where('tracks.spotify_id', $track['id'])->first();
                $likedTrack = SpotifyLikedTrack::query()->firstOrNew(['spotify_track_id' => $track['id']]);
                $wasExisting = $likedTrack->exists;
                $likedTrack->fill([
                    'spotify_uri' => $track['uri'],
                    'track_name' => $track['name'],
                    'album_id' => $album->id,
                    'track_id' => $canonicalTrack?->id,
                    'saved_at' => $item['added_at'] ?? null,
                    'last_synced_at' => now(),
                ]);
                $likedTrack->save();
                $wasExisting ? $updated++ : $imported++;
                $progress?->info(($wasExisting ? 'Updated' : 'Imported').' liked track: '
                    .($track['name'] ?? 'Unknown track').'.');
            }

            $run->update([
                'status' => 'completed',
                'fetched_count' => count($items),
                'imported_count' => $imported,
                'updated_count' => $updated,
                'skipped_count' => $skipped,
                'completed_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $run->update([
                'status' => 'failed',
                'error' => $exception->getMessage(),
                'completed_at' => now(),
            ]);

            throw $exception;
        }
    }
}
