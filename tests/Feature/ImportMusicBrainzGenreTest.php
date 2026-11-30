<?php

namespace Tests\Feature;

use App\Models\Genre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ImportMusicBrainzGenreTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_genre_can_be_linked_by_local_id_and_musicbrainz_id(): void
    {
        Sleep::fake();
        Http::fake([
            'musicbrainz.org/ws/2/genre/genre-mbid*' => Http::response([
                'id' => 'genre-mbid',
                'name' => 'Black Metal',
            ]),
        ]);
        $genre = Genre::query()->create([
            'name' => 'black metal',
            'normalised_name' => 'black metal',
        ]);

        $this->artisan('genres:import-musicbrainz', [
            '--genre-id' => $genre->id,
            '--musicbrainz-mbid' => 'genre-mbid',
        ])->assertSuccessful();

        $this->assertDatabaseHas('genres', [
            'id' => $genre->id,
            'musicbrainz_mbid' => 'genre-mbid',
        ]);
        Http::assertSentCount(1);
    }

    public function test_existing_genre_can_be_targeted_by_efm_id(): void
    {
        Sleep::fake();
        Http::fake([
            'musicbrainz.org/ws/2/genre/genre-mbid*' => Http::response([
                'id' => 'genre-mbid',
                'name' => 'Atmospheric Black Metal',
            ]),
        ]);
        $genre = Genre::query()->create([
            'name' => 'atmospheric black metal',
            'normalised_name' => 'atmospheric black metal',
            'musicbrainz_mbid' => 'genre-mbid',
        ]);

        $this->artisan('genres:import-musicbrainz', ['--efm-id' => $genre->efm_id])->assertSuccessful();

        $this->assertSame('genre-mbid', $genre->fresh()->musicbrainz_mbid);
        Http::assertSentCount(1);
    }

    public function test_genre_dry_run_does_not_request_or_write_provider_data(): void
    {
        Http::preventStrayRequests();
        $genre = Genre::query()->create([
            'name' => 'doom metal',
            'normalised_name' => 'doom metal',
        ]);

        $this->artisan('genres:import-musicbrainz', [
            '--genre-id' => $genre->id,
            '--musicbrainz-mbid' => 'genre-mbid',
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertNull($genre->fresh()->musicbrainz_mbid);
        Http::assertNothingSent();
    }
}
