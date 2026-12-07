<?php

namespace App\Services\Spotify;

use RuntimeException;

/**
 * Reads and classifies the current contents of a Spotify playlist.
 */
class SpotifyPlaylistSnapshotService
{
    public function __construct(private SpotifyClient $client) {}

    /**
     * Capture the remote playlist state needed for a sync preview.
     *
     * @param  string|null  $playlistId  The Spotify playlist to inspect.
     * @param  list<string>  $managedUris  Track URIs currently managed by Effemeral.
     * @return array{remote_playlist: array<string, mixed>|null, current_items: list<array<string, mixed>>, current_uris: list<string>, unmanaged_uris: list<string>, unmanaged_tracks: list<array{uri: string, title: string, album: string, artist: string}>, unmanaged_track_details: list<array<string, mixed>>, unavailable_count: int}
     */
    public function capture(?string $playlistId, array $managedUris): array
    {
        $remotePlaylist = $playlistId === null ? null : $this->client->playlistDetails($playlistId);
        $currentItems = $remotePlaylist === null ? [] : $this->client->playlistItems($playlistId);
        $currentUris = collect($currentItems)
            ->map(fn (array $item): mixed => data_get($item, 'track.uri'))
            ->filter(fn (mixed $uri): bool => is_string($uri))
            ->values()
            ->all();
        $occurrences = array_count_values($currentUris);

        foreach (array_unique($managedUris) as $uri) {
            if (($occurrences[$uri] ?? 0) > 1) {
                throw new RuntimeException('A Spotify playlist contains duplicate tracks that Effemeral manages. Remove the duplicate in Spotify, then review the sync again.');
            }
        }

        $unmanagedUris = array_values(array_filter(
            $currentUris,
            fn (string $uri): bool => ! in_array($uri, $managedUris, true),
        ));

        return [
            'remote_playlist' => $remotePlaylist,
            'current_items' => $currentItems,
            'current_uris' => $currentUris,
            'unmanaged_uris' => $unmanagedUris,
            'unmanaged_tracks' => $this->summariseUnmanagedTracks($currentItems, $managedUris),
            'unmanaged_track_details' => $this->summariseUnmanagedTrackDetails($currentItems, $managedUris),
            'unavailable_count' => collect($currentItems)
                ->filter(fn (array $item): bool => ! is_array($item['track'] ?? null)
                    || ! is_string(data_get($item, 'track.uri')))
                ->count(),
        ];
    }

    /**
     * Find albums whose local tracklists cannot produce a complete Spotify sync.
     *
     * @param  array<int, array<string, mixed>>  $albums  The resolved album data.
     * @return array<int, array<string, mixed>> The incomplete albums.
     */
    public function incompleteAlbums(array $albums): array
    {
        return array_values(array_filter(
            $albums,
            fn (array $album): bool => $album['available_tracks'] < $album['total_tracks'],
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $items  The current Spotify playlist items.
     * @param  list<string>  $managedUris  The Spotify track URIs managed by Effemeral.
     * @return list<array{uri: string, title: string, album: string, artist: string}> The unmanaged tracks.
     */
    private function summariseUnmanagedTracks(array $items, array $managedUris): array
    {
        return collect($items)
            ->map(fn (array $item): array => $item['track'] ?? [])
            ->filter(fn (array $track): bool => is_string($track['uri'] ?? null)
                && ! in_array($track['uri'], $managedUris, true))
            ->map(function (array $track): array {
                $artistNames = collect($track['artists'] ?? [])
                    ->map(fn (mixed $artist): mixed => is_array($artist) ? ($artist['name'] ?? null) : null)
                    ->filter(fn (mixed $artist): bool => is_string($artist) && $artist !== '')
                    ->implode(', ');

                return [
                    'uri' => $track['uri'],
                    'title' => $track['name'] ?? 'Untitled track',
                    'album' => data_get($track, 'album.name', 'Unknown album'),
                    'artist' => $artistNames !== '' ? $artistNames : 'Unknown artist',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $items  The current Spotify playlist items.
     * @param  list<string>  $managedUris  The Spotify track URIs currently managed by Effemeral.
     * @return list<array<string, mixed>> The enriched unmanaged track details.
     */
    private function summariseUnmanagedTrackDetails(array $items, array $managedUris): array
    {
        return collect($items)
            ->map(fn (array $item): array => $item['track'] ?? [])
            ->filter(fn (array $track): bool => is_string($track['uri'] ?? null)
                && ! in_array($track['uri'], $managedUris, true))
            ->map(function (array $track): array {
                $artists = collect($track['artists'] ?? [])
                    ->filter(fn (mixed $artist): bool => is_array($artist))
                    ->map(fn (array $artist): array => [
                        'id' => is_string($artist['id'] ?? null) ? $artist['id'] : null,
                        'name' => is_string($artist['name'] ?? null) ? $artist['name'] : null,
                    ])
                    ->filter(fn (array $artist): bool => is_string($artist['name']))
                    ->values()
                    ->all();

                return [
                    'uri' => $track['uri'],
                    'title' => $track['name'] ?? 'Untitled track',
                    'album' => data_get($track, 'album.name', 'Unknown album'),
                    'artist' => collect($artists)->pluck('name')->implode(', ') ?: 'Unknown artist',
                    'album_id' => is_string(data_get($track, 'album.id')) ? data_get($track, 'album.id') : null,
                    'artists' => $artists,
                ];
            })
            ->values()
            ->all();
    }
}
