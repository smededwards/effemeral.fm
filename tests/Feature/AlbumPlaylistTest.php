<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\AlbumPlaylist;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\RecommendationRun;
use App\Models\SpotifyPlaylist;
use App\Services\Spotify\AlbumPlaylistSyncService;
use App\Services\Spotify\SpotifyApiTransport;
use App\Services\Spotify\SpotifyClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class AlbumPlaylistTest extends TestCase
{
    use RefreshDatabase;

    public function test_albums_with_only_local_tracks_cannot_be_added(): void
    {
        $playlist = AlbumPlaylist::query()->create(['name' => 'Test']);
        $album = $this->createAlbum('Local');
        $album->tracks()->create(['title' => 'Local track', 'normalised_title' => 'local track']);
        $spotifyAlbum = $this->createAlbum('Spotify');
        $spotifyAlbum->tracks()->create([
            'title' => 'Spotify track',
            'normalised_title' => 'spotify track',
            'spotify_id' => 'spotify-track-id',
        ]);

        $this->assertTrue(Album::query()->whereKey($spotifyAlbum->id)->withSpotifyTracks()->exists());
        $this->assertFalse(Album::query()->whereKey($album->id)->withSpotifyTracks()->exists());

        $this->post(route('album-playlists.albums.store', $playlist), ['album_id' => $album->id])
            ->assertSessionHas('error', 'Only albums with Spotify tracks can be added to a playlist.');
        $this->assertFalse($playlist->albums()->exists());
    }

    public function test_user_can_create_and_rename_a_persistent_album_playlist(): void
    {
        $this->post(route('album-playlists.store'), ['name' => '  Heavy Rotation  '])
            ->assertRedirect();

        $playlist = AlbumPlaylist::query()->firstOrFail();
        $this->assertSame('Heavy Rotation', $playlist->name);

        $this->patch(route('album-playlists.update', $playlist), ['name' => 'New Releases'])
            ->assertRedirect(route('album-playlists.show', $playlist));

        $this->assertSame('New Releases', $playlist->fresh()->name);
    }

    public function test_playlist_index_can_search_by_name_while_preserving_sorting(): void
    {
        $matchingPlaylist = AlbumPlaylist::query()->create(['name' => 'Mourning Earth']);
        AlbumPlaylist::query()->create(['name' => 'Silver Estuary']);

        $this->get(route('playlists.index', [
            'playlist_search' => 'mourning',
            'playlist_sort' => 'a_z',
        ]))
            ->assertOk()
            ->assertSee($matchingPlaylist->name)
            ->assertDontSee('Silver Estuary')
            ->assertSee('name="playlist_search"', false)
            ->assertSee('value="mourning"', false)
            ->assertSee('value="a_z"', false);
    }

    public function test_playlist_index_prioritises_pinned_playlists_and_hides_archived_playlists_by_default(): void
    {
        $archived = AlbumPlaylist::query()->create(['name' => 'Archived Playlist', 'archived_at' => now()]);
        $regular = AlbumPlaylist::query()->create(['name' => 'Regular Playlist']);
        $pinned = AlbumPlaylist::query()->create(['name' => 'Pinned Playlist', 'is_pinned' => true]);

        $response = $this->get(route('playlists.index'));

        $response->assertOk()->assertSee('Pinned Playlist')->assertSee('Regular Playlist')
            ->assertDontSee('Archived Playlist');
        $content = (string) $response->getContent();
        $this->assertLessThan(strpos($content, $regular->name), strpos($content, $pinned->name));

        $this->get(route('playlists.index', ['playlist_view' => 'archived']))
            ->assertSee($archived->name)
            ->assertDontSee($regular->name);
    }

    public function test_playlist_can_be_pinned_and_archived_without_changing_spotify(): void
    {
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Night Set',
            'spotify_playlist_id' => 'spotify-playlist-id',
        ]);

        $this->post(route('album-playlists.pin', $playlist))->assertRedirect();
        $this->post(route('album-playlists.archive', $playlist))->assertRedirect(route('playlists.index'));

        $playlist->refresh();
        $this->assertTrue($playlist->is_pinned === false);
        $this->assertNotNull($playlist->archived_at);
        $this->assertSame('spotify-playlist-id', $playlist->spotify_playlist_id);

        $this->post(route('album-playlists.archive', $playlist))->assertRedirect(route('playlists.index'));
        $this->assertNull($playlist->fresh()->archived_at);
    }

    public function test_playlist_index_explains_the_effemeral_playlist_workflow(): void
    {
        $this->get(route('playlists.index'))
            ->assertOk()
            ->assertSee('Create an album playlist')
            ->assertSee('Create Playlist')
            ->assertSee('Search by playlist name')
            ->assertSee('Browse Spotify archive')
            ->assertSee('Your library');
    }

    public function test_playlist_index_exposes_distinct_archive_states_and_actions(): void
    {
        AlbumPlaylist::query()->create([
            'name' => 'Synced Set',
            'spotify_sync_status' => 'synced',
            'spotify_playlist_id' => 'spotify-playlist-id',
        ]);
        AlbumPlaylist::query()->create([
            'name' => 'Needs Review',
            'spotify_sync_status' => 'failed',
        ]);
        AlbumPlaylist::query()->create([
            'name' => 'Old Set',
            'archived_at' => now(),
        ]);

        $this->get(route('playlists.index', ['playlist_view' => 'all']))
            ->assertOk()
            ->assertSee('playlist-row--synced', false)
            ->assertSee('playlist-row--attention', false)
            ->assertSee('Synced')
            ->assertSee('Needs attention')
            ->assertSee('Archived')
            ->assertSee('Manage');
    }

    public function test_playlist_workflow_stacks_before_wide_desktop_layout(): void
    {
        $playlist = AlbumPlaylist::query()->create(['name' => 'Responsive Queue']);

        $this->get(route('album-playlists.show', $playlist))
            ->assertOk()
            ->assertSee('Find related albums')
            ->assertSee('xl:grid-cols-2', false)
            ->assertSee('xl:border-l', false);
    }

    public function test_playlist_can_generate_related_album_recommendations(): void
    {
        $genre = Genre::query()->create([
            'name' => 'Post Metal',
            'normalised_name' => 'post metal',
        ]);
        $sourceArtist = Artist::query()->create([
            'name' => 'Playlist Artist',
            'normalised_name' => 'playlist artist',
        ]);
        $sourceArtist->genres()->attach($genre->id, ['source' => 'manual', 'suppressed' => false]);
        $sourceAlbum = Album::query()->create([
            'title' => 'Playlist Context',
            'normalised_title' => 'playlist context',
            'release_date' => '2024-01-01',
            'total_tracks' => 1,
        ]);
        $sourceAlbum->artists()->attach($sourceArtist->id);
        $sourceAlbum->tracks()->create([
            'title' => 'Context Track',
            'normalised_title' => 'context track',
            'spotify_uri' => 'spotify:track:context',
        ]);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Related Set']);
        $playlist->albums()->attach($sourceAlbum->id, ['position' => 1]);

        $candidateArtist = Artist::query()->create([
            'name' => 'Related Artist',
            'normalised_name' => 'related artist',
        ]);
        $candidateArtist->genres()->attach($genre->id, ['source' => 'manual', 'suppressed' => false]);
        $candidateAlbum = Album::query()->create([
            'title' => 'Related 2025 Album',
            'normalised_title' => 'related 2025 album',
            'release_date' => '2025-01-01',
            'total_tracks' => 2,
        ]);
        $candidateAlbum->artists()->attach($candidateArtist->id);
        $candidateAlbum->tracks()->createMany([
            [
                'title' => 'Related Track One',
                'normalised_title' => 'related track one',
                'spotify_uri' => 'spotify:track:related-one',
            ],
            [
                'title' => 'Related Track Two',
                'normalised_title' => 'related track two',
                'spotify_uri' => 'spotify:track:related-two',
            ],
        ]);

        $unrelatedArtist = Artist::query()->create([
            'name' => 'Unrelated Artist',
            'normalised_name' => 'unrelated artist',
        ]);
        $unrelatedGenre = Genre::query()->create([
            'name' => 'Ambient',
            'normalised_name' => 'ambient',
        ]);
        $unrelatedArtist->genres()->attach($unrelatedGenre->id, ['source' => 'manual', 'suppressed' => false]);
        $unrelatedAlbum = Album::query()->create([
            'title' => 'Unrelated Album',
            'normalised_title' => 'unrelated album',
            'release_date' => '2025-01-01',
            'total_tracks' => 1,
        ]);
        $unrelatedAlbum->artists()->attach($unrelatedArtist->id);
        $unrelatedAlbum->tracks()->create([
            'title' => 'Unrelated Track',
            'normalised_title' => 'unrelated track',
            'spotify_uri' => 'spotify:track:unrelated',
        ]);

        $this->post(route('album-playlists.discover', $playlist), ['listened_within' => 'all_time'])
            ->assertRedirect();

        $run = RecommendationRun::query()->latest()->firstOrFail();
        $this->assertSame('playlist_discovery', $run->source);
        $this->assertSame($playlist->id, $run->album_playlist_id);
        $this->assertSame(['Related 2025 Album'], $run->albumRecommendations->map(
            fn ($recommendation): string => $recommendation->album->title
        )->all());
        $this->assertStringContainsString('Playlist styles: post metal', $run->albumRecommendations->firstOrFail()->match_reason);
        $this->assertStringContainsString('Release year: 2025', $run->albumRecommendations->firstOrFail()->match_reason);

        $this->post(route('recommendations.add-to-playlist', $run))
            ->assertRedirect(route('album-playlists.show', $playlist))
            ->assertSessionHas('success', 'Included albums added to the Effemeral playlist.');

        $this->assertDatabaseHas('album_playlist_items', [
            'album_playlist_id' => $playlist->id,
            'album_id' => $candidateAlbum->id,
            'position' => 2,
        ]);

        $run->update(['status' => 'synced']);

        $this->get(route('recommendations.review.page', $run))
            ->assertOk()
            ->assertSee('Effemeral playlist');

        $this->get(route('recommendations.review.page', $run))
            ->assertOk()
            ->assertSee('Suggested albums')
            ->assertDontSee('Related 2025 Album');
    }

    public function test_user_can_delete_a_playlist_without_deleting_the_spotify_destination(): void
    {
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Accidental Playlist',
            'spotify_playlist_id' => 'spotify-playlist-id',
        ]);

        $this->delete(route('album-playlists.destroy', $playlist))
            ->assertRedirect(route('playlists.index'))
            ->assertSessionHas('success', 'Accidental Playlist was deleted from Effemeral. Any Spotify playlist remains unchanged.');

        $this->assertDatabaseMissing('album_playlists', ['id' => $playlist->id]);
    }

    public function test_a_playlist_cannot_be_deleted_while_it_is_syncing(): void
    {
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Syncing Playlist',
            'spotify_sync_status' => 'syncing',
        ]);

        $this->delete(route('album-playlists.destroy', $playlist))
            ->assertRedirect()
            ->assertSessionHas('error', 'Wait for the Spotify sync to finish before changing this playlist.');

        $this->assertDatabaseHas('album_playlists', ['id' => $playlist->id]);
    }

    public function test_unnamed_playlist_creation_generates_a_two_word_draft_name(): void
    {
        $this->post(route('album-playlists.store'), ['name' => '   '])
            ->assertRedirect();

        $playlist = AlbumPlaylist::query()->firstOrFail();

        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+ [A-Z][a-z]+$/', $playlist->name);
    }

    public function test_unnamed_playlist_names_store_deduplicated_words_from_owned_spotify_playlists(): void
    {
        $this->mock(SpotifyClient::class, function ($mock): void {
            $mock->shouldReceive('currentUser')->once()->andReturn([
                'id' => 'owned-user',
                'display_name' => 'Owned User',
            ]);
        });
        SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'owned-one',
            'name' => 'Mourning Earth',
            'owner_id' => 'owned-user',
        ]);
        SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'owned-two',
            'name' => 'Mourning Garden',
            'owner_id' => 'owned-user',
        ]);
        SpotifyPlaylist::query()->create([
            'spotify_playlist_id' => 'other-one',
            'name' => 'Unrelated Static',
            'owner_id' => 'other-user',
        ]);

        $this->post(route('album-playlists.store'), ['name' => '   '])
            ->assertRedirect();

        $this->assertDatabaseHas('playlist_name_options', [
            'word' => 'mourning',
            'source' => 'spotify_playlist',
        ]);
        $this->assertDatabaseHas('playlist_name_options', ['word' => 'earth']);
        $this->assertDatabaseHas('playlist_name_options', ['word' => 'garden']);
        $this->assertDatabaseMissing('playlist_name_options', ['word' => 'unrelated']);
        $this->assertSame(3, (int) \DB::table('playlist_name_options')->count());
    }

    public function test_user_can_add_remove_and_reorder_albums_independently_of_other_playlists(): void
    {
        $first = $this->createAlbumWithTrack('First Album', 'spotify:track:first');
        $second = $this->createAlbumWithTrack('Second Album', 'spotify:track:second');
        $third = $this->createAlbumWithTrack('Third Album', 'spotify:track:third');
        $playlist = AlbumPlaylist::query()->create(['name' => 'Doom']);
        $otherPlaylist = AlbumPlaylist::query()->create(['name' => 'Post Metal']);

        foreach ([$first, $second, $third] as $album) {
            $this->post(route('album-playlists.albums.store', $playlist), ['album_id' => $album->id])
                ->assertRedirect();
        }
        $this->post(route('album-playlists.albums.store', $otherPlaylist), ['album_id' => $first->id])
            ->assertRedirect();

        $this->post(route('album-playlists.albums.move', [$playlist, $third]), ['direction' => 'up'])
            ->assertRedirect();
        $this->assertSame([$first->id, $third->id, $second->id], $playlist->fresh()->albums->pluck('id')->all());

        $this->delete(route('album-playlists.albums.destroy', [$playlist, $first]))
            ->assertRedirect();
        $this->assertSame([$third->id, $second->id], $playlist->fresh()->albums->pluck('id')->all());
        $this->assertSame([$first->id], $otherPlaylist->fresh()->albums->pluck('id')->all());
        $this->assertNull($playlist->fresh()->spotify_playlist_id);
    }

    /**
     * Ensure drag-and-drop ordering persists the complete playlist order.
     */
    public function test_albums_can_be_reordered_as_a_complete_list(): void
    {
        $first = $this->createAlbumWithTrack('First Album', 'spotify:track:first');
        $second = $this->createAlbumWithTrack('Second Album', 'spotify:track:second');
        $third = $this->createAlbumWithTrack('Third Album', 'spotify:track:third');
        $playlist = AlbumPlaylist::query()->create(['name' => 'Doom']);

        foreach ([$first, $second, $third] as $album) {
            $this->post(route('album-playlists.albums.store', $playlist), ['album_id' => $album->id])
                ->assertRedirect();
        }

        $this->patchJson(route('album-playlists.albums.reorder', $playlist), [
            'album_ids' => [$third->id, $first->id, $second->id],
        ])->assertOk();

        $this->assertSame(
            [$third->id, $first->id, $second->id],
            $playlist->fresh()->albums->pluck('id')->all(),
        );
    }

    public function test_empty_albums_cannot_be_added_to_a_playlist(): void
    {
        $album = $this->createAlbum('Empty Album');
        $playlist = AlbumPlaylist::query()->create(['name' => 'Doom']);

        $this->post(route('album-playlists.albums.store', $playlist), ['album_id' => $album->id])
            ->assertRedirect()
            ->assertSessionHas('error', 'Only albums with Spotify tracks can be added to a playlist.');

        $this->assertDatabaseMissing('album_playlist_items', [
            'album_playlist_id' => $playlist->id,
            'album_id' => $album->id,
        ]);
    }

    public function test_spotify_is_not_searched_until_the_local_catalogue_returns_no_match(): void
    {
        $playlist = AlbumPlaylist::query()->create(['name' => 'Spotify fallback']);
        $this->mock(SpotifyClient::class, function ($mock): void {
            $mock->shouldReceive('searchAlbumsByQuery')->once()->with('Missing album')->andReturn([
                [
                    'id' => 'spotify-album-id',
                    'name' => 'Missing album',
                    'artists' => [['name' => 'Spotify Artist']],
                    'album_type' => 'album',
                    'release_date' => '2026-01-01',
                ],
            ]);
        });

        $this->get(route('album-playlists.show', [$playlist, 'q' => 'Missing album', 'spotify' => '1']))
            ->assertOk()
            ->assertSee('Spotify fallback')
            ->assertSee('Missing album')
            ->assertSee('Import And Add');
    }

    public function test_confirmed_spotify_album_is_imported_and_added_to_the_playlist(): void
    {
        $playlist = AlbumPlaylist::query()->create(['name' => 'Spotify import']);
        $this->mock(SpotifyClient::class, function ($mock): void {
            $mock->shouldReceive('album')->once()->with('spotify-album-id')->andReturn([
                'id' => 'spotify-album-id',
                'uri' => 'spotify:album:spotify-album-id',
                'name' => 'Imported album',
                'artists' => [['id' => 'spotify-artist-id', 'name' => 'Spotify Artist']],
                'album_type' => 'album',
                'total_tracks' => 1,
                'release_date' => '2026-01-01',
                'release_date_precision' => 'day',
                'external_urls' => ['spotify' => 'https://open.spotify.com/album/spotify-album-id'],
                'images' => [],
            ]);
            $mock->shouldReceive('albumTracks')->once()->with('spotify-album-id')->andReturn([
                [
                    'id' => 'spotify-track-id',
                    'uri' => 'spotify:track:spotify-track-id',
                    'name' => 'Imported track',
                    'disc_number' => 1,
                    'track_number' => 1,
                    'duration_ms' => 1000,
                ],
            ]);
        });

        $this->post(route('album-playlists.spotify-albums.store', $playlist), [
            'spotify_album_id' => 'spotify-album-id',
        ])->assertRedirect(route('album-playlists.show', $playlist));

        $this->assertDatabaseHas('albums', [
            'spotify_id' => 'spotify-album-id',
            'title' => 'Imported album',
        ]);
        $this->assertDatabaseHas('album_playlist_items', [
            'album_playlist_id' => $playlist->id,
        ]);
        $this->assertDatabaseHas('tracks', [
            'spotify_id' => 'spotify-track-id',
        ]);
    }

    public function test_empty_spotify_track_state_explains_how_to_review_or_remove_albums(): void
    {
        $album = $this->createAlbum('Unmatched Album');
        $playlist = AlbumPlaylist::query()->create(['name' => 'Unmatched Draft']);
        $playlist->albums()->attach($album->id, ['position' => 1]);

        $this->post(route('album-playlists.spotify.preview', $playlist), ['destination' => 'new'])
            ->assertRedirect(route('album-playlists.show', $playlist))
            ->assertSessionHas('error', 'No Spotify-linked tracks are available. Add albums with matched Spotify tracks before syncing.');

        $this->get(route('album-playlists.show', $playlist))
            ->assertOk()
            ->assertSee('Missing Spotify tracks')
            ->assertSee('Review album')
            ->assertSee(route('albums.show', $album, false), false)
            ->assertSee(route('album-playlists.albums.destroy', [$playlist, $album], false), false);
    }

    public function test_all_albums_can_be_removed_without_deleting_catalogue_records(): void
    {
        $first = $this->createAlbum('First Unmatched Album');
        $second = $this->createAlbum('Second Unmatched Album');
        $playlist = AlbumPlaylist::query()->create(['name' => 'Unmatched Draft']);
        $playlist->albums()->attach([$first->id => ['position' => 1], $second->id => ['position' => 2]]);

        $this->delete(route('album-playlists.albums.destroy-all', $playlist))
            ->assertRedirect(route('album-playlists.show', $playlist))
            ->assertSessionHas('success', 'All albums removed from playlist.');

        $this->assertDatabaseMissing('album_playlist_items', ['album_playlist_id' => $playlist->id]);
        $this->assertDatabaseHas('albums', ['id' => $first->id]);
        $this->assertDatabaseHas('albums', ['id' => $second->id]);
    }

    public function test_playlist_page_searches_canonical_albums_and_lists_saved_playlists(): void
    {
        $album = $this->createAlbumWithTrack('Mariner', 'spotify:track:mariner');
        $artist = Artist::query()->create([
            'name' => 'Cult of Luna',
            'normalised_name' => 'cult of luna',
        ]);
        $genre = Genre::query()->create([
            'name' => 'post-metal',
            'normalised_name' => 'post metal',
        ]);
        $artist->genres()->attach($genre->id, ['source' => 'manual', 'suppressed' => false]);
        $album->artists()->attach($artist->id);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Listening Queue']);

        $this->get(route('playlists.index'))
            ->assertOk()
            ->assertSee('Create an album playlist')
            ->assertSee('Listening Queue')
            ->assertSee('Manage')
            ->assertDontSee('Delete')
            ->assertSee(route('album-playlists.show', $playlist, false), false);

        $this->get(route('album-playlists.show', [$playlist, 'q' => 'Mariner']))
            ->assertOk()
            ->assertSee('Mariner')
            ->assertSee('name="album_ids[]"', false)
            ->assertSee(route('album-playlists.albums.bulk-store', [], false), false);

        $this->get(route('album-playlists.show', [$playlist, 'q' => 'post-metal']))
            ->assertOk()
            ->assertSee('Mariner');

        $this->get(route('album-playlists.show', [$playlist, 'q' => 'post-metal.']))
            ->assertOk()
            ->assertSee('Mariner');

        $this->assertDatabaseHas('albums', ['id' => $album->id]);
    }

    public function test_playlist_search_hides_albums_without_tracks(): void
    {
        $artist = Artist::query()->create([
            'name' => 'Urfaust',
            'normalised_name' => 'urfaust',
        ]);
        $emptyAlbum = $this->createAlbum('Empty Release');
        $availableAlbum = $this->createAlbumWithTrack('Available Release', 'spotify:track:available');
        $artist->albums()->attach([$emptyAlbum->id, $availableAlbum->id]);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Listening Queue']);

        $response = $this->get(route('album-playlists.show', [$playlist, 'q' => 'Urfaust']))
            ->assertOk();

        $this->assertSame([$availableAlbum->id], $response->viewData('albums')->pluck('id')->all());
    }

    public function test_playlist_search_prioritises_related_recent_albums_and_caps_results(): void
    {
        $playlist = AlbumPlaylist::query()->create(['name' => 'Listening Queue']);
        $exact = $this->createAlbumWithTrack('Metal', 'spotify:track:metal-exact');
        $exact->update(['release_date' => '2020-01-01']);
        $older = $this->createAlbumWithTrack('Metal Older', 'spotify:track:metal-older');
        $older->update(['release_date' => '2019-01-01']);
        $newer = $this->createAlbumWithTrack('Metal Newer', 'spotify:track:metal-newer');
        $newer->update(['release_date' => '2026-01-01']);

        foreach (range(1, 50) as $number) {
            $this->createAlbumWithTrack('Metal Result '.$number, 'spotify:track:metal-result-'.$number);
        }

        $response = $this->get(route('album-playlists.show', [$playlist, 'q' => 'Metal']))
            ->assertOk();
        $albums = $response->viewData('albums');

        $this->assertCount(50, $albums);
        $this->assertSame($exact->id, $albums->first()->id);
        $this->assertSame($newer->id, $albums->get(1)->id);
        $this->assertSame($older->id, $albums->get(2)->id);

        $oldestFirst = $this->get(route('album-playlists.show', [$playlist, 'q' => 'Metal', 'sort' => 'release_oldest']))
            ->assertOk()
            ->viewData('albums');

        $this->assertSame($older->id, $oldestFirst->first()->id);
    }

    public function test_artist_search_lists_albums_in_release_order(): void
    {
        $artist = Artist::query()->create([
            'name' => 'Cult of Luna',
            'normalised_name' => 'cult of luna',
        ]);
        $oldest = $this->createAlbumWithTrack('Oldest Release', 'spotify:track:oldest');
        $oldest->update(['release_date' => '2010-01-01']);
        $newest = $this->createAlbumWithTrack('Newest Release', 'spotify:track:newest');
        $newest->update(['release_date' => '2024-01-01']);
        $middle = $this->createAlbumWithTrack('Middle Release', 'spotify:track:middle');
        $middle->update(['release_date' => '2018-01-01']);
        $deluxe = $this->createAlbumWithTrack('Middle Release Deluxe', 'spotify:track:deluxe');
        $deluxe->update(['release_date' => '2018-01-01']);
        $artist->albums()->attach([$oldest->id, $newest->id, $middle->id, $deluxe->id]);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Listening Queue']);

        $response = $this->get(route('album-playlists.show', [$playlist, 'q' => 'Cult']))
            ->assertOk();

        $this->assertSame(
            [$oldest->id, $middle->id, $newest->id],
            $response->viewData('albums')->pluck('id')->all(),
        );
    }

    public function test_playlist_name_can_be_saved_or_refreshed_from_album_contents(): void
    {
        $album = $this->createAlbum('Sun Estuary');
        $playlist = AlbumPlaylist::query()->create(['name' => 'Old Name']);
        $playlist->albums()->attach($album->id, ['position' => 1]);

        $this->patch(route('album-playlists.update', $playlist), ['name' => 'New Name'])
            ->assertRedirect();
        $this->assertSame('New Name', $playlist->fresh()->name);

        $this->patch(route('album-playlists.update', $playlist), ['name' => 'Sun Estuary'])
            ->assertRedirect();

        $this->post(route('album-playlists.name.refresh', $playlist))
            ->assertRedirect()
            ->assertSessionHas('success', 'Playlist name refreshed.');
        $firstSuggestion = $playlist->fresh()->name;
        $this->assertNotSame('Sun Estuary', $firstSuggestion);
        $this->assertStringNotContainsString('Sun Estuary 2', $firstSuggestion);

        $this->post(route('album-playlists.name.refresh', $playlist))
            ->assertRedirect()
            ->assertSessionHas('success', 'Playlist name refreshed.');
        $this->assertNotSame($firstSuggestion, $playlist->fresh()->name);
    }

    public function test_bulk_album_add_generates_a_name_for_an_unnamed_new_playlist(): void
    {
        $album = $this->createAlbumWithTrack('Mariner', 'spotify:track:mariner');

        $this->post(route('album-playlists.albums.bulk-store'), [
            'album_ids' => [$album->id],
            'destination' => 'new',
            'playlist_name' => '   ',
        ])->assertRedirect();

        $playlist = AlbumPlaylist::query()->firstOrFail();
        $this->assertStringContainsString('Mariner', $playlist->name);
        $this->assertSame([$album->id], $playlist->albums->pluck('id')->all());
    }

    public function test_selected_albums_can_be_added_to_an_existing_playlist(): void
    {
        $first = $this->createAlbumWithTrack('Mariner', 'spotify:track:mariner');
        $second = $this->createAlbumWithTrack('The Silent Life', 'spotify:track:the-silent-life');
        $playlist = AlbumPlaylist::query()->create(['name' => 'Fossil Gardens']);

        $this->post(route('album-playlists.albums.bulk-store'), [
            'album_ids' => [$first->id, $second->id],
            'destination' => 'existing',
            'playlist_id' => $playlist->id,
        ])->assertRedirect(route('album-playlists.show', $playlist));

        $this->assertSame([$first->id, $second->id], $playlist->fresh()->albums->pluck('id')->all());
    }

    public function test_playlist_can_be_exported_as_csv_without_spotify(): void
    {
        $artist = Artist::query()->create([
            'name' => 'Cult of Luna',
            'normalised_name' => 'cult of luna',
        ]);
        $genre = Genre::query()->create([
            'name' => 'Post-Metal',
            'normalised_name' => 'post metal',
        ]);
        $artist->genres()->attach($genre->id, ['source' => 'manual', 'suppressed' => false]);
        $album = $this->createAlbum('Mariner');
        $album->update([
            'release_date' => '2016-06-08',
            'spotify_url' => 'https://open.spotify.com/album/mariner',
        ]);
        $album->artists()->attach($artist->id);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Fossil Gardens']);
        $playlist->albums()->attach($album->id, ['position' => 1]);

        $response = $this->get(route('album-playlists.export', $playlist));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $rows = array_map('str_getcsv', explode("\n", trim($response->streamedContent())));

        $this->assertSame(['Position', 'Album', 'Artist', 'Release date', 'Styles', 'Spotify URL'], $rows[0]);
        $this->assertSame([
            '1',
            'Mariner',
            'Cult of Luna',
            '2016-06-08',
            'post-metal',
            'https://open.spotify.com/album/mariner',
        ], $rows[1]);
    }

    public function test_reordering_a_playlist_does_not_remove_its_spotify_tracks(): void
    {
        $first = $this->createAlbumWithTrack('First Album', 'spotify:track:first');
        $second = $this->createAlbumWithTrack('Second Album', 'spotify:track:second');
        $first->update(['total_tracks' => 1]);
        $second->update(['total_tracks' => 1]);
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Mourning Earth',
            'spotify_playlist_id' => 'spotify-playlist-id',
            'spotify_managed_track_uris' => ['spotify:track:first', 'spotify:track:second'],
            'spotify_sync_status' => 'synced',
        ]);
        $playlist->albums()->attach($second->id, ['position' => 1]);
        $playlist->albums()->attach($first->id, ['position' => 2]);

        $this->mock(SpotifyClient::class, function ($mock): void {
            $mock->shouldReceive('playlistDetails')
                ->once()
                ->with('spotify-playlist-id')
                ->andReturn([
                    'id' => 'spotify-playlist-id',
                    'name' => 'Mourning Earth',
                    'snapshot_id' => 'snapshot-id',
                    'external_urls' => ['spotify' => 'https://open.spotify.com/playlist/spotify-playlist-id'],
                ]);
            $mock->shouldReceive('playlistItems')
                ->once()
                ->with('spotify-playlist-id')
                ->andReturn([
                    ['track' => ['uri' => 'spotify:track:first', 'name' => 'First track', 'album' => ['name' => 'First Album']]],
                    ['track' => ['uri' => 'spotify:track:second', 'name' => 'Second track', 'album' => ['name' => 'Second Album']]],
                ]);
        });

        $preview = app(AlbumPlaylistSyncService::class)->preview($playlist, 'linked');

        $this->assertSame([], $preview['remove_uris']);
        $this->assertSame([], $preview['add_uris']);
    }

    public function test_sync_reorders_managed_spotify_tracks_without_moving_unmanaged_tracks(): void
    {
        $first = $this->createAlbumWithTrack('First Album', 'spotify:track:first');
        $second = $this->createAlbumWithTrack('Second Album', 'spotify:track:second');
        $first->update(['total_tracks' => 1]);
        $second->update(['total_tracks' => 1]);
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Mourning Earth',
            'spotify_playlist_id' => 'spotify-playlist-id',
            'spotify_managed_track_uris' => ['spotify:track:first', 'spotify:track:second'],
            'spotify_sync_status' => 'synced',
        ]);
        $playlist->albums()->attach($second->id, ['position' => 1]);
        $playlist->albums()->attach($first->id, ['position' => 2]);

        $client = $this->mock(SpotifyClient::class);
        $client->shouldReceive('playlistDetails')->twice()->with('spotify-playlist-id')->andReturn([
            'id' => 'spotify-playlist-id',
            'name' => 'Mourning Earth',
            'snapshot_id' => 'snapshot-id',
            'external_urls' => ['spotify' => 'https://open.spotify.com/playlist/spotify-playlist-id'],
        ]);
        $client->shouldReceive('playlistItems')->once()->with('spotify-playlist-id')->andReturn([
            ['track' => ['uri' => 'spotify:track:first']],
            ['track' => ['uri' => 'spotify:track:unmanaged']],
            ['track' => ['uri' => 'spotify:track:second']],
        ]);
        $client->shouldReceive('reorderPlaylistItem')->once()->with(
            'spotify-playlist-id',
            2,
            0,
            'snapshot-id',
        )->andReturn('snapshot-reordered');
        $client->shouldReceive('reorderPlaylistItem')->once()->with(
            'spotify-playlist-id',
            2,
            1,
            'snapshot-reordered',
        )->andReturn('snapshot-reordered-again');
        $client->shouldReceive('updatePlaylistName')->never();

        $preview = app(AlbumPlaylistSyncService::class)->preview($playlist, 'linked');
        app(AlbumPlaylistSyncService::class)->sync($playlist, $preview);

        $this->assertSame('synced', $playlist->fresh()->spotify_sync_status);
    }

    public function test_spotify_writes_are_not_retried_after_a_server_error(): void
    {
        config(['services.spotify.access_token' => 'test-token']);
        Http::fake(fn () => Http::response([], 503));

        $response = app(SpotifyApiTransport::class)->post('/playlists/test/items', ['uris' => ['spotify:track:test']]);

        $this->assertSame(503, $response->status());
        Http::assertSentCount(1);
    }

    public function test_sync_adds_before_removing_and_reorders_after_membership_changes(): void
    {
        $old = $this->createAlbumWithTrack('Old', 'spotify:track:old');
        $kept = $this->createAlbumWithTrack('Kept', 'spotify:track:kept');
        $new = $this->createAlbumWithTrack('New', 'spotify:track:new');
        foreach ([$old, $kept, $new] as $album) {
            $album->update(['total_tracks' => 1]);
        }
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Test',
            'spotify_playlist_id' => 'remote',
            'spotify_managed_track_uris' => ['spotify:track:old', 'spotify:track:kept'],
            'spotify_sync_status' => 'synced',
        ]);
        $playlist->albums()->attach($new->id, ['position' => 1]);
        $playlist->albums()->attach($kept->id, ['position' => 2]);

        $client = $this->mock(SpotifyClient::class);
        $client->shouldReceive('playlistDetails')->andReturn(['name' => 'Test', 'snapshot_id' => 's1']);
        $client->shouldReceive('playlistItems')->andReturn(
            [['track' => ['uri' => 'spotify:track:old']], ['track' => ['uri' => 'spotify:track:kept']]],
            [['track' => ['uri' => 'spotify:track:kept']], ['track' => ['uri' => 'spotify:track:new']]],
        );
        $client->shouldReceive('addPlaylistItems')->once()->with('remote', ['spotify:track:new'])->ordered();
        $client->shouldReceive('removePlaylistItems')->once()->with('remote', ['spotify:track:old'], null)->ordered()->andReturn('s2');
        $client->shouldReceive('reorderPlaylistItem')->once()->with('remote', 1, 0, 's1')->ordered()->andReturn('s3');

        $service = app(AlbumPlaylistSyncService::class);
        $service->sync($playlist, $service->preview($playlist, 'linked'));
        $this->assertSame('synced', $playlist->fresh()->spotify_sync_status);
    }

    public function test_spotify_sync_preview_preserves_current_track_order_for_confirmation(): void
    {
        $album = $this->createAlbumWithTrack('Complete Album', 'spotify:track:complete');
        $album->update(['total_tracks' => 1]);
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Mourning Earth',
            'spotify_playlist_id' => 'spotify-playlist-id',
            'spotify_managed_track_uris' => ['spotify:track:complete'],
            'spotify_sync_status' => 'synced',
        ]);
        $playlist->albums()->attach($album->id, ['position' => 1]);

        $this->mock(SpotifyClient::class, function ($mock): void {
            $mock->shouldReceive('playlistDetails')->once()->andReturn([
                'id' => 'spotify-playlist-id',
                'name' => 'Mourning Earth',
                'snapshot_id' => 'snapshot-id',
                'external_urls' => ['spotify' => 'https://open.spotify.com/playlist/spotify-playlist-id'],
            ]);
            $mock->shouldReceive('playlistItems')->once()->andReturn([
                ['track' => ['uri' => 'spotify:track:complete']],
                ['track' => ['uri' => 'spotify:track:spotify-only']],
            ]);
        });

        $this->post(route('album-playlists.spotify.preview', $playlist), ['destination' => 'linked'])
            ->assertOk()
            ->assertSee('Spotify-only additions')
            ->assertSeeText('1 existing Spotify track was added outside Effemeral.')
            ->assertSessionHas('album_playlist_sync_preview_'.$playlist->id.'.current_uris', [
                'spotify:track:complete',
                'spotify:track:spotify-only',
            ]);
    }

    public function test_spotify_sync_preview_describes_unmanaged_tracks_without_importing_them(): void
    {
        $album = $this->createAlbumWithTrack('Complete Album', 'spotify:track:complete');
        $album->update(['total_tracks' => 1]);
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Mourning Earth',
            'spotify_playlist_id' => 'spotify-playlist-id',
            'spotify_managed_track_uris' => ['spotify:track:complete'],
            'spotify_sync_status' => 'synced',
        ]);
        $playlist->albums()->attach($album->id, ['position' => 1]);

        $client = $this->mock(SpotifyClient::class);
        $client->shouldReceive('playlistDetails')->once()->andReturn([
            'id' => 'spotify-playlist-id',
            'name' => 'Mourning Earth',
            'snapshot_id' => 'snapshot-id',
            'external_urls' => ['spotify' => 'https://open.spotify.com/playlist/spotify-playlist-id'],
        ]);
        $client->shouldReceive('playlistItems')->once()->andReturn([
            ['track' => [
                'uri' => 'spotify:track:complete',
                'name' => 'Managed track',
            ]],
            ['track' => [
                'uri' => 'spotify:track:spotify-only',
                'name' => 'Spotify-only track',
                'album' => ['name' => 'Spotify-only album'],
                'artists' => [['name' => 'Spotify-only artist']],
            ]],
        ]);

        $preview = app(AlbumPlaylistSyncService::class)->preview($playlist, 'linked');

        $this->assertSame([
            [
                'uri' => 'spotify:track:spotify-only',
                'title' => 'Spotify-only track',
                'album' => 'Spotify-only album',
                'artist' => 'Spotify-only artist',
            ],
        ], $preview['unmanaged_tracks']);
        $this->assertSame(1, $preview['unmanaged_count']);
    }

    public function test_spotify_sync_preview_blocks_incomplete_albums(): void
    {
        $album = $this->createAlbumWithTrack('Incomplete Album', 'spotify:track:available');
        $album->update(['total_tracks' => 2]);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Incomplete Draft']);
        $playlist->albums()->attach($album->id, ['position' => 1]);

        $preview = app(AlbumPlaylistSyncService::class)->preview($playlist, 'new');

        $this->assertFalse($preview['sync_allowed']);
        $this->assertSame([['album_id' => $album->id, 'title' => 'Incomplete Album', 'artist' => 'Unknown artist', 'available_tracks' => 1, 'total_tracks' => 2]], $preview['incomplete_albums']);
    }

    public function test_sync_review_can_remove_all_incomplete_albums_without_removing_complete_albums(): void
    {
        $incompleteAlbum = $this->createAlbumWithTrack('Incomplete Album', 'spotify:track:available');
        $incompleteAlbum->update(['total_tracks' => 2]);
        $completeAlbum = $this->createAlbumWithTrack('Complete Album', 'spotify:track:complete');
        $completeAlbum->update(['total_tracks' => 1]);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Incomplete Draft']);
        $playlist->albums()->attach([
            $incompleteAlbum->id => ['position' => 1],
            $completeAlbum->id => ['position' => 2],
        ]);

        $this->post(route('album-playlists.spotify.preview', $playlist), ['destination' => 'new'])
            ->assertOk()
            ->assertSee('Remove All')
            ->assertSee('>Confirm</button>', false)
            ->assertSee(route('album-playlists.incomplete-albums.destroy', $playlist, false), false);

        $this->delete(route('album-playlists.incomplete-albums.destroy', $playlist), [
            'album_ids' => [$incompleteAlbum->id, $completeAlbum->id],
        ])
            ->assertRedirect(route('album-playlists.show', $playlist))
            ->assertSessionHas('success', '1 incomplete album removed from playlist.');

        $this->assertDatabaseMissing('album_playlist_items', [
            'album_playlist_id' => $playlist->id,
            'album_id' => $incompleteAlbum->id,
        ]);
        $this->assertDatabaseHas('album_playlist_items', [
            'album_playlist_id' => $playlist->id,
            'album_id' => $completeAlbum->id,
        ]);
    }

    public function test_spotify_sync_rechecks_incomplete_albums_without_trusting_the_preview(): void
    {
        $album = $this->createAlbumWithTrack('Incomplete Album', 'spotify:track:available');
        $album->update(['total_tracks' => 2]);
        $playlist = AlbumPlaylist::query()->create(['name' => 'Incomplete Draft']);
        $playlist->albums()->attach($album->id, ['position' => 1]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Complete every album before syncing this playlist to Spotify.');

        app(AlbumPlaylistSyncService::class)->sync($playlist, ['destination' => 'new']);
    }

    public function test_a_stale_spotify_sync_can_be_reset_without_touching_spotify(): void
    {
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Stale Draft',
            'spotify_sync_status' => 'syncing',
            'spotify_sync_started_at' => now()->subMinutes(20),
            'spotify_pending_track_uris' => ['spotify:track:pending'],
        ]);

        $this->post(route('album-playlists.spotify.recover', $playlist))
            ->assertRedirect()
            ->assertSessionHas('success', 'The stale Spotify sync was reset. Review the changes before retrying.');

        $playlist->refresh();
        $this->assertSame('failed', $playlist->spotify_sync_status);
        $this->assertNull($playlist->spotify_sync_started_at);
        $this->assertNull($playlist->spotify_pending_track_uris);
    }

    public function test_an_active_spotify_sync_cannot_be_reset(): void
    {
        $playlist = AlbumPlaylist::query()->create([
            'name' => 'Active Draft',
            'spotify_sync_status' => 'syncing',
            'spotify_sync_started_at' => now()->subMinute(),
        ]);

        $this->post(route('album-playlists.spotify.recover', $playlist))
            ->assertRedirect()
            ->assertSessionHas('error', 'This Spotify sync is still within its recovery window.');

        $this->assertSame('syncing', $playlist->fresh()->spotify_sync_status);
    }

    private function createAlbum(string $title): Album
    {
        return Album::query()->create([
            'title' => $title,
            'normalised_title' => strtolower($title),
            'total_tracks' => 8,
        ]);
    }

    private function createAlbumWithTrack(string $title, string $spotifyUri): Album
    {
        $album = $this->createAlbum($title);
        $album->tracks()->create([
            'title' => $title.' track',
            'normalised_title' => strtolower($title).' track',
            'spotify_uri' => $spotifyUri,
            'disc_number' => 1,
            'track_number' => 1,
        ]);

        return $album;
    }
}
