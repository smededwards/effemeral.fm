<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\AlbumPlaylist;
use App\Models\SpotifyPlaylist;
use App\Models\SpotifyConnection;
use App\Services\Spotify\SpotifyClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpotifyPlaylistReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciliation_preview_is_read_only_and_groups_spotify_only_tracks_by_album(): void
    {
        $playlist = $this->linkedPlaylist();
        $client = $this->mock(SpotifyClient::class);
        $this->mockSnapshot($client, [
            ['track' => [
                'uri' => 'spotify:track:managed',
                'name' => 'Managed track',
            ]],
            ['track' => [
                'uri' => 'spotify:track:added',
                'name' => 'Added track',
                'album' => ['id' => 'added-album', 'name' => 'Added album'],
                'artists' => [['id' => 'artist-id', 'name' => 'Added artist']],
            ]],
            ['track' => [
                'uri' => 'spotify:track:added',
                'name' => 'Added track',
                'album' => ['id' => 'added-album', 'name' => 'Added album'],
                'artists' => [['id' => 'artist-id', 'name' => 'Added artist']],
            ]],
            ['item' => null],
        ]);

        $this->get(route('album-playlists.spotify.reconcile', $playlist))
            ->assertOk()
            ->assertSee('Added album')
            ->assertSee('2 Spotify-only track(s)')
            ->assertSee('1 duplicate Spotify-only track occurrence(s)')
            ->assertSee('Some Spotify playlist items are unavailable');

        $this->assertDatabaseCount('albums', 0);
        $this->assertDatabaseCount('album_playlist_items', 0);
    }

    public function test_user_can_import_selected_spotify_only_album_without_writing_to_spotify(): void
    {
        $playlist = $this->linkedPlaylist();
        $client = $this->mock(SpotifyClient::class);
        $items = [[
            'track' => [
                'uri' => 'spotify:track:added',
                'name' => 'Added track',
                'album' => ['id' => 'added-album', 'name' => 'Added album'],
                'artists' => [['id' => 'artist-id', 'name' => 'Added artist']],
            ],
        ]];
        $this->mockSnapshot($client, $items);
        $client->shouldReceive('album')->once()->with('added-album')->andReturn([
            'id' => 'added-album',
            'uri' => 'spotify:album:added-album',
            'name' => 'Added album',
            'album_type' => 'album',
            'total_tracks' => 1,
            'release_date' => '2026-01-01',
            'release_date_precision' => 'day',
            'artists' => [['id' => 'artist-id', 'name' => 'Added artist']],
            'external_urls' => ['spotify' => 'https://open.spotify.com/album/added-album'],
            'images' => [],
        ]);
        $client->shouldReceive('albumTracks')->once()->with('added-album')->andReturn([[
            'id' => 'added-track',
            'uri' => 'spotify:track:added',
            'name' => 'Added track',
            'disc_number' => 1,
            'track_number' => 1,
            'duration_ms' => 1000,
        ]]);
        $client->shouldReceive('addPlaylistItems')->never();
        $client->shouldReceive('removePlaylistItems')->never();

        $this->post(route('album-playlists.spotify.reconcile.import', $playlist), [
            'snapshot_id' => 'snapshot-id',
            'spotify_album_ids' => ['added-album'],
        ])
            ->assertRedirect(route('album-playlists.show', $playlist))
            ->assertSessionHas('success', '1 Spotify album imported into Effemeral. Spotify was not changed.');

        $album = Album::query()->where('spotify_id', 'added-album')->firstOrFail();
        $this->assertDatabaseHas('album_playlist_items', [
            'album_playlist_id' => $playlist->id,
            'album_id' => $album->id,
        ]);
        $this->assertSame('pending', $playlist->fresh()->spotify_sync_status);
    }

    public function test_import_is_blocked_when_spotify_changes_after_preview(): void
    {
        $playlist = $this->linkedPlaylist();
        $client = $this->mock(SpotifyClient::class);
        $items = [[
            'track' => [
                'uri' => 'spotify:track:added',
                'name' => 'Added track',
                'album' => ['id' => 'added-album', 'name' => 'Added album'],
                'artists' => [['id' => 'artist-id', 'name' => 'Added artist']],
            ],
        ]];
        $client->shouldReceive('playlistDetails')->once()->andReturn([
            'id' => 'linked-playlist',
            'name' => 'Linked playlist',
            'snapshot_id' => 'snapshot-id',
            'owner' => ['id' => 'owner-id'],
            'external_urls' => [],
        ]);
        $client->shouldReceive('playlistItems')->once()->andReturn($items);

        $this->post(route('album-playlists.spotify.reconcile.import', $playlist), [
            'snapshot_id' => 'old-snapshot',
            'spotify_album_ids' => ['added-album'],
        ])
            ->assertRedirect(route('album-playlists.spotify.reconcile', $playlist))
            ->assertSessionHas('error', 'The Spotify playlist changed after the preview. Review the current additions before importing them.');

        $this->assertDatabaseCount('albums', 0);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function mockSnapshot($client, array $items, int $times = 1): void
    {
        $client->shouldReceive('playlistDetails')->times($times)->andReturn([
            'id' => 'linked-playlist',
            'name' => 'Linked playlist',
            'snapshot_id' => 'snapshot-id',
            'owner' => ['id' => 'owner-id'],
            'external_urls' => [],
        ]);
        $client->shouldReceive('playlistItems')->times($times)->andReturn($items);
    }

    private function linkedPlaylist(): AlbumPlaylist
    {
        SpotifyConnection::query()->create([
            'spotify_user_id' => 'owner-id',
            'access_token' => 'test-token',
            'refresh_token' => 'test-refresh',
        ]);
        SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'linked-playlist',
            'name' => 'Linked playlist',
            'owner_id' => 'owner-id',
        ]);

        return AlbumPlaylist::query()->create([
            'name' => 'Effemeral playlist',
            'spotify_playlist_id' => 'linked-playlist',
            'spotify_managed_track_uris' => ['spotify:track:managed'],
            'spotify_sync_status' => 'synced',
        ]);
    }
}
