<?php

namespace App\Console\Commands;

use App\Console\ImportProgress;
use App\Models\Artist;
use App\Services\MusicBrainz\MusicBrainzArtistMetadataWriter;
use App\Services\MusicBrainz\MusicBrainzClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Enriches existing artists with MusicBrainz identity, origin and cross-reference metadata.
 */
#[Signature('artists:import-musicbrainz {--artist-id= : Target one local artist ID} {--efm-id= : Target one artist by EFMID} {--musicbrainz-mbid= : Target one artist by MusicBrainz ID} {--refresh : Check all artists again, including previously checked artists} {--known-only : Process only artists that already have a MusicBrainz ID} {--after-id=0 : Start after this artist ID} {--limit=0 : Stop after this many artists (0 means all)} {--dry-run : List eligible artists without requesting provider data}')]
#[Description('Enrich existing artists with MusicBrainz metadata')]
class ImportMusicBrainzArtistMetadata extends Command
{
    /**
     * Run the metadata enrichment command.
     *
     * @param  MusicBrainzClient  $client  The MusicBrainz API client.
     * @return int The command exit status.
     */
    public function handle(
        MusicBrainzClient $client,
        MusicBrainzArtistMetadataWriter $metadataWriter,
    ): int {
        app(ImportProgress::class)->attach($this->output);

        $this->validateTargetOptions();

        $lock = Cache::lock('musicbrainz-artist-metadata-import', 86400);
        if (! $lock->get()) {
            $this->error('A MusicBrainz artist import is already in progress.');

            return self::FAILURE;
        }

        try {
            $artists = $this->eligibleArtists();
            $limit = max(0, (int) $this->option('limit'));
            $total = $limit > 0 ? min($limit, $artists->count()) : $artists->count();
            $matched = 0;
            $unmatched = 0;
            $failed = 0;

            if ($total === 0) {
                $this->info('No artists need MusicBrainz metadata.');

                return self::SUCCESS;
            }

            $artistsToProcess = $limit > 0
                ? $artists->limit($limit)->get()
                : ($this->option('dry-run') ? $artists->get() : $artists->lazyById());

            if ($this->option('dry-run')) {
                $artistsToProcess->each(fn (Artist $artist) => $this->line($artist->id.' '.$artist->name));
                $this->info('Listed '.$total.' eligible artists; no provider requests made.');

                return self::SUCCESS;
            }

            $this->line('Only artists with Spotify or Last.fm source evidence are eligible.');
            $processed = 0;
            foreach ($artistsToProcess as $artist) {
                $processed++;
                $this->line('['.$processed.'/'.$total.'] Checking '.$artist->name.' (ID '.$artist->id.').');
                try {
                    $metadata = $client->artistMetadata($artist);
                } catch (Throwable $exception) {
                    // Leave the timestamp empty so the artist remains eligible for a later retry.
                    $failed++;
                    $this->warn('Failed '.$artist->name.': '.$exception->getMessage());

                    continue;
                }

                if ($metadata === null) {
                    $artist->update(['musicbrainz_checked_at' => now()]);
                    $unmatched++;
                    $this->line('No unambiguous MusicBrainz match found.');

                    continue;
                }

                $artist->fill([
                    'musicbrainz_mbid' => $metadata['musicbrainz_mbid'],
                    'location' => $artist->location_manual ? $artist->location : ($metadata['location'] ?? $artist->location),
                    'country_code' => $artist->country_manual ? $artist->country_code : ($metadata['country_code'] ?? $artist->country_code),
                    'musicbrainz_checked_at' => now(),
                ])->save();
                $metadataWriter->write(
                    $artist,
                    $metadata['aliases'],
                    $metadata['relationships'],
                );
                $matched++;
                $this->info('Matched MusicBrainz ID '.$metadata['musicbrainz_mbid'].' | Country '
                    .($metadata['country_code'] ?? 'unknown').' | Location '.($metadata['location'] ?? 'unknown')
                    .' | '.count($metadata['aliases']).' alias(es) | '.count($metadata['relationships'])
                    .' artist relationship(s).');
            }

            $this->info("Checked {$total} artists; matched {$matched}, unmatched {$unmatched}.");
            if ($failed > 0) {
                $this->warn("Skipped {$failed} artists after provider errors; they remain eligible for a later retry.");
            }

            return $failed > 0 ? self::FAILURE : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    /**
     * Build the source-scoped query for existing artists eligible for metadata enrichment.
     *
     * @return Builder<Artist> The eligible artist query.
     */
    private function eligibleArtists(): Builder
    {
        return Artist::query()
            ->withSourceEvidence()
            ->when(! $this->option('refresh') && ! $this->hasTarget(), fn ($query) => $query->whereNull('musicbrainz_checked_at'))
            ->when($this->option('known-only'), fn ($query) => $query->whereNotNull('musicbrainz_mbid'))
            ->when($this->option('artist-id'), fn ($query) => $query->whereKey((int) $this->option('artist-id')))
            ->when($this->option('efm-id'), fn ($query) => $query->where('efm_id', $this->option('efm-id')))
            ->when($this->option('musicbrainz-mbid'), fn ($query) => $query->where('musicbrainz_mbid', $this->option('musicbrainz-mbid')))
            ->when((int) $this->option('after-id') > 0, fn ($query) => $query->where('id', '>', (int) $this->option('after-id')))
            ->orderBy('id');
    }

    /**
     * Determine whether the command targets one artist explicitly.
     */
    private function hasTarget(): bool
    {
        return collect(['artist-id', 'efm-id', 'musicbrainz-mbid'])
            ->contains(fn (string $option): bool => trim((string) $this->option($option)) !== '');
    }

    /**
     * Reject ambiguous combinations of artist selectors before querying the database.
     */
    private function validateTargetOptions(): void
    {
        $targets = collect([
            'artist-id' => $this->option('artist-id'),
            'efm-id' => $this->option('efm-id'),
            'musicbrainz-mbid' => $this->option('musicbrainz-mbid'),
        ])->filter(fn (mixed $value): bool => trim((string) $value) !== '');

        if ($targets->count() > 1) {
            $this->fail('Use only one of --artist-id, --efm-id, or --musicbrainz-mbid.');
        }
    }
}
