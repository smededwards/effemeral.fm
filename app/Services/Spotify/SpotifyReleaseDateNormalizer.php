<?php

namespace App\Services\Spotify;

/**
 * Normalises release dates returned by Spotify before they enter the catalogue.
 */
class SpotifyReleaseDateNormalizer
{
    /**
     * Remove Spotify's placeholder date while preserving valid provider dates.
     *
     * @param  string|null  $releaseDate  The release date returned by Spotify.
     * @return string|null The usable release date, or null when it is unknown.
     */
    public function normalize(?string $releaseDate): ?string
    {
        if ($releaseDate === null || $releaseDate === '') {
            return null;
        }

        $year = (int) substr($releaseDate, 0, 4);

        return in_array($year, [0, 1900], true) ? null : $releaseDate;
    }
}
