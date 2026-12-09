<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\SpotifyPlaylist;
use App\Models\SpotifyPlaylistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaylistOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_playlist_overview_searches_and_describes_album_content(): void
    {
        $album = Album::query()->create([
            'title' => 'Complete Album',
            'normalised_title' => 'complete album',
            'total_tracks' => 1,
        ]);
        $completePlaylist = SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'complete-playlist-id',
            'name' => 'Complete Playlist',
            'tracks_total' => 1,
            'last_synced_at' => now(),
        ]);
        SpotifyPlaylistItem::query()->create([
            'spotify_playlist_id' => $completePlaylist->id,
            'album_id' => $album->id,
            'spotify_track_id' => 'complete-track-id',
            'position' => 0,
        ]);
        SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'failed-playlist-id',
            'name' => 'Failed Playlist',
            'last_import_error' => 'Spotify returned HTTP 500',
        ]);

        $this->get(route('spotify-playlists.index', ['playlist_search' => 'Complete']))
            ->assertOk()
            ->assertSee('Complete Playlist')
            ->assertSee(route('spotify-playlists.show', $completePlaylist, false), false)
            ->assertSee('Imported')
            ->assertSee('1 Complete Album');
    }

    public function test_playlist_overview_paginates_imported_playlists(): void
    {
        foreach (range(1, 26) as $number) {
            SpotifyPlaylist::query()->create([
                'spotify_playlist_id' => 'playlist-'.$number,
                'name' => 'Playlist '.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
            ]);
        }

        $this->get(route('spotify-playlists.index'))
            ->assertOk()
            ->assertSee('Playlist 01')
            ->assertDontSee('Playlist 26');

        $this->get(route('spotify-playlists.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Playlist 26');
    }

    public function test_playlist_overview_defaults_to_recently_updated_and_supports_other_sorts(): void
    {
        $oldPlaylist = SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'old-playlist-id',
            'name' => 'Old Playlist',
            'last_synced_at' => now()->subDay(),
        ]);
        $recentPlaylist = SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'recent-playlist-id',
            'name' => 'Recent Playlist',
            'last_synced_at' => now(),
        ]);

        $this->get(route('spotify-playlists.index'))
            ->assertOk()
            ->assertSeeInOrder([$recentPlaylist->name, $oldPlaylist->name])
            ->assertSee('Recently Updated');

        $this->get(route('spotify-playlists.index', ['playlist_sort' => 'a_z']))
            ->assertOk()
            ->assertSeeInOrder([$oldPlaylist->name, $recentPlaylist->name])
            ->assertSee('A–Z');
    }

    public function test_spotify_archive_labels_imported_data_separately_from_effemeral_playlists(): void
    {
        $this->get(route('spotify-playlists.index'))
            ->assertOk()
            ->assertSee('Imported playlists')
            ->assertSee('Import Spotify Playlists')
            ->assertSee('Effemeral Playlists')
            ->assertDontSee('Manage Effemeral Playlists');
    }

    public function test_spotify_archive_defaults_to_active_and_supports_local_archive_views(): void
    {
        $active = SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'active-playlist-id',
            'name' => 'Active Playlist',
        ]);
        $archived = SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'archived-playlist-id',
            'name' => 'Archived Playlist',
            'archived_at' => now(),
        ]);

        $this->get(route('spotify-playlists.index'))
            ->assertSee($active->name)
            ->assertDontSee($archived->name)
            ->assertSee('Active');

        $this->get(route('spotify-playlists.index', ['playlist_view' => 'archived']))
            ->assertSee($archived->name)
            ->assertDontSee($active->name)
            ->assertSee('Archived');

        $this->get(route('spotify-playlists.index', ['playlist_view' => 'all']))
            ->assertSee($active->name)
            ->assertSee($archived->name)
            ->assertSee('All');
    }

    public function test_spotify_playlist_can_be_archived_locally_without_changing_spotify_identity(): void
    {
        $playlist = SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'spotify-playlist-id',
            'name' => 'Local Archive Test',
        ]);

        $this->post(route('spotify-playlists.archive', $playlist))
            ->assertRedirect()
            ->assertSessionHas('success', 'Spotify playlist archived locally. Spotify was not changed.');

        $playlist->refresh();
        $this->assertNotNull($playlist->archived_at);
        $this->assertSame('spotify-playlist-id', $playlist->spotify_playlist_id);

        $this->post(route('spotify-playlists.archive', $playlist))->assertRedirect();
        $this->assertNull($playlist->fresh()->archived_at);
    }
}
