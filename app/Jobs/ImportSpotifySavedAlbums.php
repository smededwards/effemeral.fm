<?php

namespace App\Jobs;

use App\Console\ImportProgress;
use App\Models\SpotifyImportRun;
use App\Models\SpotifySavedAlbum;
use App\Services\Catalog\CatalogWriter;
use App\Services\Spotify\SpotifyClient;
use App\Services\Spotify\SpotifyReleaseDateNormalizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Imports Spotify saved albums in resumable pages.
 */
class ImportSpotifySavedAlbums implements ShouldQueue
{
    use Queueable;

    /**
     * @param  int  $importRunId  The persisted import run to update.
     */
    public function __construct(public int $importRunId) {}

    /**
     * Process the next saved-album page and persist its offset.
     *
     * @param  SpotifyClient  $client  The Spotify API client.
     * @param  CatalogWriter|null  $catalog  The canonical catalogue writer.
     */
    public function handle(
        SpotifyClient $client,
        ?CatalogWriter $catalog = null,
        ?ImportProgress $progress = null,
        ?SpotifyReleaseDateNormalizer $releaseDateNormalizer = null,
    ): void {
        $catalog ??= app(CatalogWriter::class);
        $releaseDateNormalizer ??= app(SpotifyReleaseDateNormalizer::class);
        $run = SpotifyImportRun::query()->findOrFail($this->importRunId);
        $resume = in_array($run->status, ['failed', 'running'], true) && (int) $run->next_offset > 0;
        if (! $resume) {
            $run->update([
                'next_offset' => 0,
                'total_count' => null,
                'fetched_count' => 0,
                'imported_count' => 0,
                'updated_count' => 0,
                'skipped_count' => 0,
            ]);
        }
        $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);

        try {
            $offset = (int) $run->next_offset;
            $imported = (int) $run->imported_count;
            $updated = (int) $run->updated_count;
            $skipped = (int) $run->skipped_count;
            do {
                $remaining = $run->requested_limit === null
                    ? 50
                    : min(50, (int) $run->requested_limit - $offset);
                if ($remaining < 1) {
                    break;
                }

                $page = $client->savedAlbumsPage($offset, $remaining);
                $items = $page['items'];
                $run->update(['total_count' => $page['total']]);
                $progress?->info('Spotify saved albums page: offset '.$offset.', received '.count($items)
                    .' of '.$page['total'].'.');

                foreach ($items as $item) {
                    $album = $item['album'];
                    $albumId = (string) ($album['id'] ?? '');

                    if ($albumId === '') {
                        $skipped++;

                        continue;
                    }

                    $progress?->line('Album: '.($album['name'] ?? 'Unknown album').' — '
                        .collect($album['artists'] ?? [])->pluck('name')->filter()->implode(', ')
                        .' | Spotify ID '.$albumId
                        .' | '.($album['album_type'] ?? 'unknown')
                        .' | '.($album['release_date'] ?? 'unknown release date')
                        .' | '.count(data_get($album, 'tracks.items', [])).' track(s).');

                    $catalog->spotifyAlbum($album, $item['added_at'] ?? null);
                    $savedAlbum = SpotifySavedAlbum::query()->firstOrNew(['spotify_album_id' => $albumId]);
                    $wasExisting = $savedAlbum->exists;
                    $releaseDate = $releaseDateNormalizer->normalize($album['release_date'] ?? null);
                    $savedAlbum->fill([
                        'spotify_uri' => $album['uri'] ?? 'spotify:album:'.$albumId,
                        'spotify_url' => data_get($album, 'external_urls.spotify'),
                        'name' => $album['name'] ?? 'Unknown album',
                        'album_type' => $album['album_type'] ?? 'album',
                        'total_tracks' => $album['total_tracks'] ?? null,
                        'release_date' => $releaseDate ?? $savedAlbum->release_date,
                        'release_date_precision' => $releaseDate === null
                            ? $savedAlbum->release_date_precision
                            : ($album['release_date_precision'] ?? null),
                        'primary_artist_id' => data_get($album, 'artists.0.id'),
                        'primary_artist_name' => data_get($album, 'artists.0.name'),
                        'artists' => $album['artists'] ?? [],
                        'tracks' => data_get($album, 'tracks.items', []),
                        'cover_image_url' => data_get($album, 'images.0.url'),
                        'saved_at' => $item['added_at'] ?? null,
                    ]);

                    if ($savedAlbum->isDirty() || ! $wasExisting) {
                        $savedAlbum->last_synced_at = now();
                        $savedAlbum->save();
                        $wasExisting ? $updated++ : $imported++;
                        $progress?->info(($wasExisting ? 'Updated' : 'Imported').' saved album: '
                            .($album['name'] ?? 'Unknown album').'.');
                    } else {
                        $skipped++;
                        $progress?->line('Skipped unchanged saved album: '.($album['name'] ?? 'Unknown album').'.');
                    }
                }

                $offset = $page['next_offset'];
                $run->update([
                    'next_offset' => $offset,
                    'fetched_count' => $offset,
                    'imported_count' => $imported,
                    'updated_count' => $updated,
                    'skipped_count' => $skipped,
                ]);
            } while ($items !== [] && $offset < $page['total']);

            $run->update([
                'status' => 'completed',
                'fetched_count' => $offset,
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
