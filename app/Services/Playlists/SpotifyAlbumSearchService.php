<?php

namespace App\Services\Playlists;

use App\Models\Album;
use App\Services\Catalog\CatalogWriter;
use App\Services\Spotify\SpotifyClient;
use Illuminate\Support\Collection;

/**
 * Finds and imports albums from Spotify only after the local catalogue returns no matches.
 */
class SpotifyAlbumSearchService
{
    /**
     * Create the Spotify album search service.
     *
     * @param  SpotifyClient  $spotifyClient  The authenticated Spotify client.
     * @param  CatalogWriter  $catalogWriter  The canonical catalogue writer.
     */
    public function __construct(
        private readonly SpotifyClient $spotifyClient,
        private readonly CatalogWriter $catalogWriter,
    ) {}

    /**
     * Search Spotify for albums matching the user's fallback query.
     *
     * @param  string  $query  The album or artist search term.
     * @return Collection<int, array<string, mixed>> The Spotify album results.
     */
    public function search(string $query): Collection
    {
        /** @var Collection<int, array<string, mixed>> $results */
        $results = collect();

        foreach ($this->spotifyClient->searchAlbumsByQuery($query) as $album) {
            if (isset($album['id'], $album['name'])) {
                $results->push($album);
            }
        }

        return $results;
    }

    /**
     * Import one confirmed Spotify album into the canonical catalogue.
     *
     * @param  string  $spotifyAlbumId  The Spotify album ID.
     * @return Album The imported or enriched canonical album.
     */
    public function import(string $spotifyAlbumId): Album
    {
        $album = $this->spotifyClient->album($spotifyAlbumId);
        $album['tracks']['items'] = $this->spotifyClient->albumTracks($spotifyAlbumId);

        return $this->catalogWriter->spotifyAlbum($album, collectionType: null);
    }
}
