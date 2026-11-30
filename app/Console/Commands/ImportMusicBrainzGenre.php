<?php

namespace App\Console\Commands;

use App\Console\ImportProgress;
use App\Models\Genre;
use App\Services\MusicBrainz\MusicBrainzClient;
use App\Services\MusicBrainz\MusicBrainzGenreWriter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Links an existing local genre to MusicBrainz metadata without importing provider genres.
 */
#[Signature('genres:import-musicbrainz {--genre-id= : Target one local genre ID} {--efm-id= : Target one genre by EFMID} {--musicbrainz-mbid= : Target one genre by MusicBrainz ID} {--dry-run : Show the target without requesting provider data}')]
#[Description('Link an existing genre to MusicBrainz metadata')]
class ImportMusicBrainzGenre extends Command
{
    /**
     * Run the genre identity enrichment command.
     */
    public function handle(MusicBrainzClient $client, MusicBrainzGenreWriter $writer): int
    {
        app(ImportProgress::class)->attach($this->output);

        $this->validateTargetOptions();
        $lock = Cache::lock('musicbrainz-genre-import', 86400);

        if (! $lock->get()) {
            $this->error('A MusicBrainz genre import is already in progress.');

            return self::FAILURE;
        }

        try {
            [$genre, $metadata] = $this->resolveGenre($client);
            if ($genre === null) {
                $this->error('No existing local genre matched the supplied selector.');

                return self::FAILURE;
            }

            $this->line($genre->id.' '.$genre->getAttribute('name'));
            if ($this->option('dry-run')) {
                $this->info('Dry run complete; no provider request or database change made.');

                return self::SUCCESS;
            }

            $musicbrainzMbid = (string) ($this->option('musicbrainz-mbid') ?: $genre->musicbrainz_mbid);
            if ($musicbrainzMbid === '') {
                $this->error('This genre has no MusicBrainz ID. Supply --musicbrainz-mbid.');

                return self::FAILURE;
            }

            $metadata ??= $client->genreMetadata($musicbrainzMbid);
            if ($metadata === null || mb_strtolower($metadata['name']) !== mb_strtolower((string) $genre->getAttribute('name'))) {
                $this->error('MusicBrainz did not return an unambiguous match for this genre.');

                return self::FAILURE;
            }

            $writer->write($genre, $metadata);
            $this->info('Linked '.$genre->getAttribute('name').' to MusicBrainz ID '
                .$metadata['musicbrainz_mbid'].' | Provider name '.$metadata['name'].'.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    /**
     * Resolve an existing genre by local ID, EFMID, or stored MusicBrainz ID.
     *
     * @return array{0: ?Genre, 1: ?array{musicbrainz_mbid: string, name: string}}
     */
    private function resolveGenre(MusicBrainzClient $client): array
    {
        $genre = match (true) {
            trim((string) $this->option('genre-id')) !== '' => Genre::query()->find((int) $this->option('genre-id')),
            trim((string) $this->option('efm-id')) !== '' => Genre::query()->where('efm_id', $this->option('efm-id'))->first(),
            trim((string) $this->option('musicbrainz-mbid')) !== '' => Genre::query()->where('musicbrainz_mbid', $this->option('musicbrainz-mbid'))->first(),
            default => null,
        };

        if ($genre !== null || trim((string) $this->option('musicbrainz-mbid')) === '' || $this->option('dry-run')) {
            return [$genre, null];
        }

        $metadata = $client->genreMetadata((string) $this->option('musicbrainz-mbid'));
        if ($metadata === null) {
            return [null, null];
        }

        return [
            Genre::query()->where('normalised_name', mb_strtolower($metadata['name']))->first(),
            $metadata,
        ];
    }

    /**
     * Validate that one local selector is supplied, with an optional provider ID.
     */
    private function validateTargetOptions(): void
    {
        $localTargets = collect(['genre-id' => $this->option('genre-id'), 'efm-id' => $this->option('efm-id')])
            ->filter(fn (mixed $value): bool => trim((string) $value) !== '');

        if ($localTargets->count() > 1) {
            $this->fail('Use only one of --genre-id or --efm-id.');
        }

        if ($localTargets->count() === 0 && trim((string) $this->option('musicbrainz-mbid')) === '') {
            $this->fail('Supply --genre-id, --efm-id, or --musicbrainz-mbid.');
        }
    }
}
