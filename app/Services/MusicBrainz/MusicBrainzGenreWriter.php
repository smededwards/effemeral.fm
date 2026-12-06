<?php

namespace App\Services\MusicBrainz;

use App\Models\Genre;

/**
 * Persists MusicBrainz identity on an existing local genre without creating catalogue data.
 */
class MusicBrainzGenreWriter
{
    /**
     * Link a local genre to a verified MusicBrainz genre identifier.
     *
     * @param  Genre  $genre  The existing local genre.
     * @param  array{musicbrainz_mbid: string, name: string}  $metadata  Provider metadata.
     */
    public function write(Genre $genre, array $metadata): void
    {
        $genre->forceFill(['musicbrainz_mbid' => $metadata['musicbrainz_mbid']])->save();
    }
}
