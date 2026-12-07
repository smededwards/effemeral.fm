<?php

namespace App\Services\Spotify;

use App\Models\Album;
use App\Models\AlbumPlaylist;
use App\Models\SpotifyPlaylist;
use App\Services\Playlists\SpotifyAlbumSearchService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reviews Spotify-only playlist additions and imports only explicitly selected albums.
 */
class SpotifyPlaylistReconciliationService
{
    public function __construct(
        private readonly SpotifyClient $client,
        private readonly SpotifyPlaylistSnapshotService $snapshotService,
        private readonly SpotifyAlbumSearchService $albumSearch,
        private readonly SpotifyImportPolicy $importPolicy,
    ) {}

    /**
     * Build a read-only comparison between a linked Spotify playlist and Effemeral.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The linked local playlist.
     * @return array<string, mixed> The reconciliation preview.
     */
    public function preview(AlbumPlaylist $albumPlaylist): array
    {
        $playlistId = $this->linkedPlaylistId($albumPlaylist);
        $snapshot = $this->snapshotService->capture(
            $playlistId,
            $albumPlaylist->spotify_pending_track_uris
                ?? $albumPlaylist->spotify_managed_track_uris
                ?? [],
        );
        $this->assertPlaylistAllowed($playlistId, $snapshot['remote_playlist']);

        $tracks = collect($snapshot['unmanaged_track_details']);
        $candidates = $tracks
            ->filter(fn (array $track): bool => is_string($track['album_id'] ?? null))
            ->groupBy('album_id')
            ->map(function ($albumTracks, string $spotifyAlbumId) use ($albumPlaylist): array {
                /** @var array<string, mixed> $firstTrack */
                $firstTrack = $albumTracks->first();
                $catalogueAlbum = Album::query()->where('spotify_id', $spotifyAlbumId)->first();

                return [
                    'spotify_album_id' => $spotifyAlbumId,
                    'title' => (string) ($firstTrack['album'] ?? 'Unknown album'),
                    'artist' => (string) ($firstTrack['artist'] ?? 'Unknown artist'),
                    'artists' => $firstTrack['artists'] ?? [],
                    'track_count' => $albumTracks->count(),
                    'track_titles' => $albumTracks->pluck('title')->values()->all(),
                    'catalogue_album_id' => $catalogueAlbum?->id,
                    'already_in_playlist' => $catalogueAlbum !== null
                        && $albumPlaylist->albums()->whereKey($catalogueAlbum->id)->exists(),
                    'excluded_artist' => $albumTracks->contains(
                        fn (array $track): bool => collect($track['artists'] ?? [])
                            ->contains(fn (mixed $artist): bool => is_array($artist) && $this->importPolicy->excludesArtist($artist)),
                    ),
                ];
            })
            ->values()
            ->all();

        return [
            'playlist_name' => data_get($snapshot['remote_playlist'], 'name', 'Spotify playlist'),
            'spotify_url' => data_get($snapshot['remote_playlist'], 'external_urls.spotify'),
            'snapshot_id' => data_get($snapshot['remote_playlist'], 'snapshot_id'),
            'spotify_only_tracks' => $tracks->count(),
            'unavailable_count' => $snapshot['unavailable_count'],
            'duplicate_track_count' => $this->duplicateTrackCount($tracks->pluck('uri')->all()),
            'albums' => $candidates,
        ];
    }

    /**
     * Import selected Spotify albums after confirming the remote snapshot is unchanged.
     *
     * @param  AlbumPlaylist  $albumPlaylist  The linked local playlist.
     * @param  list<string>  $spotifyAlbumIds  The approved Spotify album IDs.
     * @param  string  $snapshotId  The snapshot reviewed by the user.
     * @return int The number of albums added to the local playlist.
     */
    public function import(AlbumPlaylist $albumPlaylist, array $spotifyAlbumIds, string $snapshotId): int
    {
        $preview = $this->preview($albumPlaylist);
        if ($preview['snapshot_id'] !== $snapshotId) {
            throw new RuntimeException('The Spotify playlist changed after the preview. Review the current additions before importing them.');
        }

        $candidateIds = collect($preview['albums'])
            ->filter(fn (array $album): bool => ! $album['excluded_artist'])
            ->pluck('spotify_album_id')
            ->all();
        $selectedIds = array_values(array_intersect(array_values(array_unique($spotifyAlbumIds)), $candidateIds));

        if ($selectedIds === []) {
            throw new RuntimeException('Choose at least one supported Spotify-only album to import.');
        }

        return DB::transaction(function () use ($albumPlaylist, $selectedIds): int {
            $position = (int) ($albumPlaylist->albums()->max('album_playlist_items.position') ?? 0);
            $added = 0;

            foreach ($selectedIds as $spotifyAlbumId) {
                $album = $this->albumSearch->import($spotifyAlbumId);
                if ($albumPlaylist->albums()->whereKey($album->id)->exists()) {
                    continue;
                }

                $albumPlaylist->albums()->attach($album->id, ['position' => ++$position]);
                $added++;
            }

            if ($added > 0) {
                $albumPlaylist->update([
                    'spotify_sync_status' => 'pending',
                    'spotify_sync_error' => null,
                ]);
            }

            return $added;
        });
    }

    /**
     * @param  list<string>  $uris  The unmanaged Spotify URIs.
     */
    private function duplicateTrackCount(array $uris): int
    {
        return array_sum(array_map(
            fn (int $count): int => max(0, $count - 1),
            array_count_values($uris),
        ));
    }

    /**
     * @param  array<string, mixed>|null  $remotePlaylist  The remote playlist metadata.
     */
    private function assertPlaylistAllowed(string $playlistId, ?array $remotePlaylist): void
    {
        if (SpotifyPlaylist::query()->where('spotify_playlist_id', $playlistId)->exists()) {
            return;
        }

        if ($remotePlaylist === null || ! $this->importPolicy->allowsPlaylist(
            $remotePlaylist,
            $this->importPolicy->ownerId($this->client),
        )) {
            throw new RuntimeException('This Spotify playlist is not owned by an allowed Spotify account. It cannot be reconciled into Effemeral.');
        }
    }

    private function linkedPlaylistId(AlbumPlaylist $albumPlaylist): string
    {
        $playlistId = $albumPlaylist->spotify_playlist_id;
        if (! is_string($playlistId) || $playlistId === '') {
            throw new RuntimeException('This Effemeral playlist is not linked to Spotify.');
        }

        return $playlistId;
    }
}
