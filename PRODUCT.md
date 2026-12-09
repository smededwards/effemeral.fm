# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Effemeral is primarily for one listener managing their own listening archive and building album-first playlists for personal discovery.

## Product Purpose

Effemeral combines listening history from Last.fm with catalogue and playlist data from Spotify so the listener can create full-album playlists and expand their musical tastes deliberately.

Success means the listener can move from listening history to a considered album playlist, review the proposed albums and tracks, and sync the result to Spotify without losing the distinction between personal listening data and Spotify availability.

## Positioning

Last.fm records what the listener has heard but is not a strong playlist-building tool. Spotify is useful for catalogue access and playlist playback but does not provide the same listening-history context. Effemeral combines both sources into an album-first discovery and playlist workflow.

## Operating Context

- The listener works from a private web application.
- Last.fm supplies listening-history and listening-statistics context.
- Spotify supplies catalogue availability, tracks, playlist destinations, and sync behaviour.
- Album playlists are assembled, reviewed, ordered, and then synced explicitly.
- The application includes catalogue exploration, recommendations, listening history, imports, playlist management, and Spotify archive views.

## Capabilities and Constraints

- Playlists are album-first; track-level Spotify associations support review and sync.
- Spotify-only additions are preserved and are not imported into an Effemeral playlist automatically.
- Missing Spotify availability must remain visible without implying that an album can be synced.
- Data from Last.fm and Spotify must remain distinguishable by source and purpose.
- The interface should use semantic HTML for actions rather than requiring a custom button component.
- The application supports light and dark themes, with the theme preference persisting across navigation.
- The visual system is still an open design decision: the current design is not considered final and should be improved without sacrificing workflow clarity.

## Brand Commitments

- Product name: Effemeral.
- The music-note mark and existing Effemeral identity remain in use unless explicitly changed.
- Noto Sans and Noto Serif are the preferred font family, using sans and serif roles as appropriate.

## Evidence on Hand

- The repository contains working Laravel routes and Blade views for the dashboard, playlists, catalogue, listening archive, recommendations, imports, settings, artists, albums, genres, and Spotify playlists.
- The repository contains Last.fm and Spotify import, enrichment, recommendation, and sync workflows.
- Existing product data and user workflows are the source of truth; future design work must not fabricate catalogue or listening evidence.

## Product Principles

- Start with albums, then resolve tracks for playback and sync.
- Use listening history to support discovery without confusing it with catalogue availability.
- Keep playlist changes deliberate, reviewable, and reversible.
- Explain source ownership and sync consequences at the point of action.
- Improve visual clarity without obscuring the listener's working context.

## Accessibility & Inclusion

- Preserve semantic links, buttons, forms, labels, focus states, and keyboard-operable workflows.
- Support responsive use on desktop and mobile web layouts.
- Maintain readable contrast and usable controls in both light and dark themes.
