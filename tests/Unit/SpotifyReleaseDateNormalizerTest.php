<?php

namespace Tests\Unit;

use App\Services\Spotify\SpotifyReleaseDateNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Verifies that Spotify release-date placeholders do not become catalogue dates.
 */
class SpotifyReleaseDateNormalizerTest extends TestCase
{
    public function test_spotify_placeholder_years_are_treated_as_unknown(): void
    {
        $normalizer = new SpotifyReleaseDateNormalizer;

        $this->assertNull($normalizer->normalize('1900-01-29'));
        $this->assertNull($normalizer->normalize('0000-00-00'));
        $this->assertSame('1952-01-01', $normalizer->normalize('1952-01-01'));
    }
}
