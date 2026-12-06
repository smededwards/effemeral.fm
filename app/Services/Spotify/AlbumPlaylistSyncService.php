<?php

namespace App\Services\Spotify;

use App\Models\AlbumPlaylist;
use App\Models\SpotifyPlaylist;
use RuntimeException;

/**
 * Builds reviewable album-level Spotify changes and applies approved syncs.
 */
class AlbumPlaylistSyncService
{
    public function __construct(
        private SpotifyClient $client,
        private AlbumPlaylistTrackResolver $trackResolver,
    ) {}

    /**
     * Compare the local album playlist with Spotify without changing either side.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The local playlist to compare.
     * @param  string  $destination  The requested Spotify destination mode.
     * @param  SpotifyPlaylist|null  $selectedPlaylist  The existing destination, if selected.
     * @return array<string, mixed> The reviewable sync preview.
     */
    public function preview(AlbumPlaylist $albumPlaylist, string $destination, ?SpotifyPlaylist $selectedPlaylist = null): array
    {
        $targetPlaylistId = match ($destination) {
            'existing' => $selectedPlaylist?->spotify_playlist_id,
            'linked' => $albumPlaylist->spotify_playlist_id,
            default => null,
        };

        if ($destination === 'existing' && $targetPlaylistId === null) {
            throw new RuntimeException('Choose an imported Spotify playlist before reviewing the sync.');
        }

        if ($destination === 'linked' && $targetPlaylistId === null) {
            throw new RuntimeException('This Effemeral playlist is not linked to Spotify.');
        }

        if ($targetPlaylistId !== null && AlbumPlaylist::query()
            ->where('spotify_playlist_id', $targetPlaylistId)
            ->whereKeyNot($albumPlaylist->id)
            ->exists()) {
            throw new RuntimeException('That Spotify playlist is already linked to another Effemeral playlist.');
        }

        $remotePlaylist = $targetPlaylistId === null ? null : $this->client->playlistDetails($targetPlaylistId);
        $currentItems = $remotePlaylist === null ? [] : $this->client->playlistItems($targetPlaylistId);
        $currentUris = $remotePlaylist === null
            ? []
            : collect($currentItems)
                ->map(fn (array $item): mixed => data_get($item, 'track.uri'))
                ->filter(fn (mixed $uri): bool => is_string($uri))
                ->values()
                ->all();
        $managedUris = $albumPlaylist->spotify_pending_track_uris
            ?? $albumPlaylist->spotify_managed_track_uris
            ?? [];
        $occurrences = array_count_values($currentUris);

        foreach (array_unique($managedUris) as $uri) {
            if (($occurrences[$uri] ?? 0) > 1) {
                throw new RuntimeException('A Spotify playlist contains duplicate tracks that Effemeral manages. Remove the duplicate in Spotify, then review the sync again.');
            }
        }

        $managedCurrentUris = array_values(array_filter(
            $currentUris,
            fn (string $uri): bool => in_array($uri, $managedUris, true),
        ));
        $unmanagedUris = array_values(array_filter(
            $currentUris,
            fn (string $uri): bool => ! in_array($uri, $managedUris, true),
        ));
        $desired = $this->trackResolver->resolve($albumPlaylist);
        // Never remove a managed track merely because the local album order changed.
        // A failed add after a destructive remove would otherwise make a reorder
        // appear as lost tracks in Spotify.
        $removeUris = array_values(array_diff($managedCurrentUris, $desired['uris']));
        $addUris = array_values(array_diff($desired['uris'], $currentUris));
        $removeUriSet = array_flip($removeUris);
        $addUriSet = array_flip($addUris);

        if ($desired['uris'] === []) {
            throw new RuntimeException('No Spotify-linked tracks are available. Add albums with matched Spotify tracks before syncing.');
        }

        $incompleteAlbums = $this->incompleteAlbums($desired['albums']);
        $addTracks = array_values(array_filter(
            $desired['tracks'],
            fn (array $track): bool => isset($addUriSet[$track['uri']]),
        ));

        return [
            'destination' => $destination,
            'target_playlist_id' => $targetPlaylistId,
            'destination_name' => $remotePlaylist['name'] ?? 'New private Spotify playlist',
            'remote_name' => $remotePlaylist['name'] ?? null,
            'spotify_url' => data_get($remotePlaylist, 'external_urls.spotify'),
            'snapshot_id' => $remotePlaylist['snapshot_id'] ?? null,
            'current_uris' => $currentUris,
            'remove_uris' => $removeUris,
            'add_uris' => $addUris,
            'remove_tracks' => collect($currentItems)
                ->map(fn (array $item): array => $item['track'] ?? [])
                ->filter(fn (array $track): bool => isset($removeUriSet[$track['uri'] ?? '']))
                ->map(fn (array $track): array => [
                    'title' => $track['name'] ?? 'Untitled track',
                    'album' => data_get($track, 'album.name', 'Unknown album'),
                    'uri' => $track['uri'],
                ])
                ->values()
                ->all(),
            'add_tracks' => $addTracks,
            'add_albums' => $this->summariseAddedAlbums($addTracks),
            'unmanaged_tracks' => $this->summariseUnmanagedTracks($currentItems, $managedUris),
            'desired_uris' => $desired['uris'],
            'managed_uris' => array_values(array_diff($desired['uris'], $unmanagedUris)),
            'unmanaged_count' => count($unmanagedUris),
            'albums' => $desired['albums'],
            'incomplete_albums' => $incompleteAlbums,
            'sync_allowed' => $incompleteAlbums === [],
            'local_hash' => $this->playlistHash(
                $albumPlaylist,
                $destination,
                $targetPlaylistId,
                $desired['uris'],
            ),
        ];
    }

    /**
     * Apply a previously reviewed and still-current preview to Spotify.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The local playlist to sync.
     * @param  array<string, mixed>  $preview  The previously reviewed preview.
     */
    public function sync(AlbumPlaylist $albumPlaylist, array $preview): void
    {
        $destination = (string) ($preview['destination'] ?? '');
        $targetPlaylistId = $preview['target_playlist_id'] ?? null;
        $desired = $this->trackResolver->resolve($albumPlaylist);
        $incompleteAlbums = $this->incompleteAlbums($desired['albums']);

        if ($incompleteAlbums !== []) {
            throw new RuntimeException('Complete every album before syncing this playlist to Spotify.');
        }

        if ($this->playlistHash(
            $albumPlaylist,
            $destination,
            is_string($targetPlaylistId) ? $targetPlaylistId : null,
            $desired['uris'],
        ) !== ($preview['local_hash'] ?? null)) {
            throw new RuntimeException('This Effemeral playlist changed after the preview. Review the Spotify changes again before syncing.');
        }

        $claimedSync = false;

        try {
            if ($destination === 'new') {
                if ($albumPlaylist->spotify_playlist_id !== null) {
                    throw new RuntimeException('This Effemeral playlist is already linked. Review the current Spotify destination before syncing.');
                }

                $this->claimSync($albumPlaylist, $preview['desired_uris']);
                $claimedSync = true;
                $this->assertPreviewStillCurrent($albumPlaylist, $preview, 'new', null);
                $created = $this->client->createPrivatePlaylist(
                    $albumPlaylist->name,
                    'Album playlist managed by Effemeral.',
                );
                $targetPlaylistId = $created['id'];
                $spotifyUrl = $created['external_urls']['spotify'] ?? null;
                $albumPlaylist->update([
                    'spotify_playlist_id' => $targetPlaylistId,
                    'spotify_playlist_url' => $spotifyUrl,
                ]);
                $snapshotId = null;
            } else {
                if (! is_string($targetPlaylistId) || $targetPlaylistId === '') {
                    throw new RuntimeException('The selected Spotify playlist is no longer available. Review the sync again.');
                }

                if ($albumPlaylist->spotify_playlist_id !== null && $albumPlaylist->spotify_playlist_id !== $targetPlaylistId) {
                    throw new RuntimeException('This Effemeral playlist is already linked to another Spotify destination.');
                }

                if (AlbumPlaylist::query()
                    ->where('spotify_playlist_id', $targetPlaylistId)
                    ->whereKeyNot($albumPlaylist->id)
                    ->exists()) {
                    throw new RuntimeException('That Spotify playlist is already linked to another Effemeral playlist.');
                }

                $remotePlaylist = $this->client->playlistDetails($targetPlaylistId);
                if (($remotePlaylist['snapshot_id'] ?? null) !== ($preview['snapshot_id'] ?? null)) {
                    throw new RuntimeException('The Spotify playlist changed after the preview. Review the current changes before syncing.');
                }

                $spotifyUrl = data_get($remotePlaylist, 'external_urls.spotify');
                $snapshotId = $remotePlaylist['snapshot_id'];
                $claimed = $albumPlaylist->newQuery()
                    ->whereKey($albumPlaylist->id)
                    ->where('spotify_sync_status', '<>', 'syncing')
                    ->update([
                        'spotify_playlist_id' => $targetPlaylistId,
                        'spotify_playlist_url' => $spotifyUrl,
                        'spotify_sync_status' => 'syncing',
                        'spotify_sync_started_at' => now(),
                        'spotify_sync_error' => null,
                        'spotify_pending_track_uris' => $preview['desired_uris'],
                    ]);

                if ($claimed !== 1) {
                    throw new RuntimeException('A Spotify sync is already in progress. Wait for it to finish before retrying.');
                }
                $claimedSync = true;
                $albumPlaylist->refresh();
                $this->assertPreviewStillCurrent($albumPlaylist, $preview, $destination, $targetPlaylistId);
            }

            if ($destination !== 'new' && $preview['remove_uris'] !== []) {
                $snapshotId = $this->client->removePlaylistItems($targetPlaylistId, $preview['remove_uris'], $snapshotId);
            }

            if ($preview['add_uris'] !== []) {
                $this->client->addPlaylistItems($targetPlaylistId, $preview['add_uris']);
            }

            if ($destination !== 'new' && $preview['remove_uris'] === [] && $preview['add_uris'] === []) {
                $this->syncManagedOrder(
                    $targetPlaylistId,
                    $preview['current_uris'],
                    $preview['desired_uris'],
                    $snapshotId,
                );
            }

            if ($destination !== 'new' && $preview['remote_name'] !== $albumPlaylist->name) {
                $this->client->updatePlaylistName($targetPlaylistId, $albumPlaylist->name);
            }

            $albumPlaylist->update([
                'spotify_managed_track_uris' => $preview['managed_uris'],
                'spotify_pending_track_uris' => null,
                'spotify_sync_status' => 'synced',
                'spotify_sync_started_at' => null,
                'spotify_sync_error' => null,
                'spotify_synced_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            if ($claimedSync) {
                $albumPlaylist->refresh();
                if ($albumPlaylist->spotify_sync_status === 'syncing') {
                    $albumPlaylist->update([
                        'spotify_sync_status' => 'failed',
                        'spotify_sync_started_at' => null,
                        'spotify_sync_error' => $exception->getMessage(),
                    ]);
                }
            }

            throw $exception;
        }
    }

    /**
     * Find albums whose local tracklists cannot produce a complete Spotify sync.
     *
     * @param  array<int, array<string, mixed>>  $albums  The resolved album data.
     * @return array<int, array<string, mixed>> The incomplete albums.
     */
    private function incompleteAlbums(array $albums): array
    {
        return array_values(array_filter(
            $albums,
            fn (array $album): bool => $album['available_tracks'] < $album['total_tracks'],
        ));
    }

    /**
     * Group pending Spotify tracks into album-level changes for the review page.
     *
     * @param  list<array{uri: string, title: string, album: string, artist: string, album_id: int}>  $tracks  The pending tracks.
     * @return list<array{album_id: int, title: string, artist: string, track_count: int}> The pending album changes.
     */
    private function summariseAddedAlbums(array $tracks): array
    {
        return collect($tracks)
            ->groupBy('album_id')
            ->map(function ($albumTracks): array {
                /** @var array{uri: string, title: string, album: string, artist: string, album_id: int} $track */
                $track = $albumTracks->first();

                return [
                    'album_id' => $track['album_id'],
                    'title' => $track['album'],
                    'artist' => $track['artist'],
                    'track_count' => $albumTracks->count(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Describe Spotify tracks that are not managed by this Effemeral playlist.
     *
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
                $artists = collect($track['artists'] ?? [])
                    ->map(fn (mixed $artist): mixed => is_array($artist) ? ($artist['name'] ?? null) : null)
                    ->filter(fn (mixed $artist): bool => is_string($artist) && $artist !== '')
                    ->implode(', ');

                return [
                    'uri' => $track['uri'],
                    'title' => $track['name'] ?? 'Untitled track',
                    'album' => data_get($track, 'album.name', 'Unknown album'),
                    'artist' => $artists !== '' ? $artists : 'Unknown artist',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $desiredUris  The desired managed track URIs.
     */
    private function claimSync(AlbumPlaylist $albumPlaylist, array $desiredUris): void
    {
        $claimed = $albumPlaylist->newQuery()
            ->whereKey($albumPlaylist->id)
            ->where('spotify_sync_status', '<>', 'syncing')
            ->update([
                'spotify_sync_status' => 'syncing',
                'spotify_sync_started_at' => now(),
                'spotify_sync_error' => null,
                'spotify_pending_track_uris' => $desiredUris,
            ]);

        if ($claimed !== 1) {
            throw new RuntimeException('A Spotify sync is already in progress. Wait for it to finish before retrying.');
        }

        $albumPlaylist->refresh();
    }

    /**
     * @param  array<string, mixed>  $preview  The previously generated preview.
     */
    private function assertPreviewStillCurrent(AlbumPlaylist $albumPlaylist, array $preview, string $destination, ?string $targetPlaylistId): void
    {
        $desired = $this->trackResolver->resolve($albumPlaylist);

        if ($this->playlistHash($albumPlaylist, $destination, $targetPlaylistId, $desired['uris']) !== ($preview['local_hash'] ?? null)) {
            throw new RuntimeException('This Effemeral playlist changed after the preview. Review the Spotify changes again before syncing.');
        }
    }

    /**
     * @param  list<string>  $uris  The track URIs used to calculate the hash.
     */
    private function playlistHash(AlbumPlaylist $albumPlaylist, string $destination, ?string $targetPlaylistId, array $uris): string
    {
        return hash('sha256', json_encode([
            $albumPlaylist->id,
            $albumPlaylist->name,
            $destination,
            $targetPlaylistId,
            $uris,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Reorder managed tracks while retaining unmanaged Spotify tracks.
     *
     * @param  string  $playlistId  The Spotify playlist ID.
     * @param  list<string>  $currentUris  The current Spotify playlist order.
     * @param  list<string>  $desiredUris  The desired managed track order.
     * @param  string|null  $snapshotId  The current Spotify snapshot.
     */
    private function syncManagedOrder(
        string $playlistId,
        array $currentUris,
        array $desiredUris,
        ?string $snapshotId,
    ): void {
        $managedUris = array_values(array_intersect($currentUris, $desiredUris));
        if ($managedUris === $desiredUris) {
            return;
        }

        $managedPositions = array_keys(array_intersect($currentUris, $managedUris));
        $targetUris = $currentUris;
        foreach ($managedPositions as $position => $managedPosition) {
            $targetUris[$managedPosition] = $desiredUris[$position];
        }

        foreach ($targetUris as $targetPosition => $targetUri) {
            if (($currentUris[$targetPosition] ?? null) === $targetUri) {
                continue;
            }

            $sourcePosition = array_search($targetUri, $currentUris, true);
            if ($sourcePosition === false) {
                continue;
            }

            $snapshotId = $this->client->reorderPlaylistItem(
                $playlistId,
                $sourcePosition,
                $targetPosition,
                $snapshotId,
            );
            $movedUri = $currentUris[$sourcePosition];
            array_splice($currentUris, $sourcePosition, 1);
            array_splice($currentUris, $targetPosition, 0, [$movedUri]);
        }
    }
}
