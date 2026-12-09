<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_focused_pages_are_reachable(): void
    {
        $this->get(route('imports.index'))
            ->assertOk()
            ->assertSee('Queue Full Import')
            ->assertSee(route('imports.lastfm', [], false), false);

        $this->get(route('library.index'))
            ->assertOk()
            ->assertSee('Saved Albums')
            ->assertSee('Spotify Playlists');

        $this->get(route('playlists.index'))
            ->assertOk()
            ->assertSee('Effemeral Playlists')
            ->assertSee('Create Playlist')
            ->assertSee(route('spotify-playlists.index', [], false), false)
            ->assertDontSee('Import All Playlists');

        $this->get(route('spotify-playlists.index'))
            ->assertOk()
            ->assertSee('Spotify Playlist Archive')
            ->assertSee('Import Spotify Playlists');

        $this->get(route('listening.index'))
            ->assertOk()
            ->assertSee('Listening Archive')
            ->assertSee('aria-label="Listening Views"', false);

        $this->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('To Complete')
            ->assertSee(route('recommendations.generate', [], false), false);

        $this->get(route('catalogue.index'))
            ->assertOk()
            ->assertSee('text-ef-accent-strong uppercase', false)
            ->assertSee('Catalogue / 05');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('aria-hidden="true">♪</span>', false)
            ->assertSee('>Playlists</a>', false)
            ->assertSee('>Explore</a>', false)
            ->assertSee('>Listening</a>', false)
            ->assertSee('>Library</a>', false)
            ->assertSee('>Settings</a>', false)
            ->assertSeeInOrder([
                'aria-label="Main Navigation"',
                '>Playlists</a>',
                '>Explore</a>',
                '>Listening</a>',
                '>Library</a>',
                '>Settings</a>',
                'aria-label="Supporting Navigation"',
                '>To Complete</a>',
            ], false)
            ->assertSee('>Spotify Archive</a>', false)
            ->assertSee('>Sources</a>', false)
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('aria-controls="archive-sidebar-panel"', false)
            ->assertSee('data-sidebar-panel', false)
            ->assertSee('data-sidebar-close', false)
            ->assertSee('>Close Menu</button>', false)
            ->assertSee('<link rel="manifest" href="/site.webmanifest">', false)
            ->assertSee('href="/favicon-32x32.png"', false);

        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Settings')
            ->assertSee('data-theme-toggle', false)
            ->assertSee('Theme: System');
    }
}
