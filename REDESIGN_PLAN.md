# Effemeral Design and UX Discovery

This plan will identify the most valuable improvements to Effemeral’s visual design and user experience before implementation begins. It will turn the discussion into an ordered redesign scope with clear decisions, tradeoffs, and checks for success.

## In Scope

- Understand the workflows that currently feel unclear, slow, or frustrating.
- Improve the visual hierarchy of album-first playlist creation.
- Improve the distinction between Last.fm evidence, Spotify availability, and Effemeral playlist state.
- Simplify playlist creation to create, search, select, and sync.
- Treat Effemeral playlists and their Spotify destinations as connected views of the same playlist where appropriate.
- Decide how navigation, playlist rows, album rows, actions, filters, recommendations, and sync review should work together.
- Define desktop and mobile expectations.
- Record decisions in the existing [visual redesign document](./REDESIGN.md).

## Existing Constraints

- Album-first playlist creation remains the core job.
- Last.fm remains the listening-history source.
- Spotify remains the availability, track, and sync source.
- Noto Sans and Noto Serif remain preferred.
- The music-note identity, green palette, light mode, and dark mode remain available.
- Existing playlist actions and Spotify behaviour must be preserved.
- Planning will finish before implementation begins.

## Discovery Record

### Current Problems

The user has identified four connected problems:

- Building a playlist feels clunky and takes too long.
- Several pages feel cluttered because they expose too many filters or options that do not match the user’s task.
- Visual patterns and layout decisions are inconsistent between pages.
- Labels and action names often do not explain what will happen clearly.

### 1. Most Important Workflow Problem

The highest priority is simplifying the playlist-building workflow. The visual consistency and wording problems should be addressed as part of that workflow rather than treated as separate polish work.

### 2. Preferred Playlist-Building Sequence

The preferred sequence is:

1. Create a new playlist.
2. Search by genre, artist, or album.
3. Select the albums to include.
4. Sync to Spotify.

The current split between Spotify playlists and Effemeral playlists should be reduced where the two represent the same working playlist. The remaining question is how edits and conflicts should be handled when both sides change.

### 3. Reconciliation and Conflicts

Spotify remains the canonical playlist state when an Effemeral playlist and its Spotify destination differ. Refreshing or reconciling a connected playlist should reflect Spotify’s current albums, tracks, and order in Effemeral.

The remaining question is how to represent Effemeral albums that are absent from Spotify or cannot currently be synced.

Possible approaches include:

- Effemeral remains the canonical album list and Spotify changes are reviewed before being adopted.
- Spotify and Effemeral changes are shown together and the user chooses which additions, removals, or order changes to keep.
- The latest edited side wins, with a clear warning when data will be replaced.

### 4. Albums Missing From Spotify

What should happen to an album that exists in Effemeral but is not available in the connected Spotify playlist?

Unavailable albums remain in Effemeral and are clearly marked as unavailable. They are retained for reference and future availability, but cannot be included in a Spotify sync until a usable Spotify association exists.

Possible approaches include:

- Keep it in Effemeral as unavailable and show that it cannot be synced.
- Move it to a separate pending or unavailable area while preserving it for later.
- Remove it from the connected Effemeral playlist when Spotify does not contain it.

### 5. Search Model

The playlist creation flow needs search by genre, artist, or album without exposing a large filter wall by default.

Use separate search modes: the user chooses Album, Artist, or Genre, then searches within that mode. This keeps the search intent clear without presenting every filter at once.

### 6. Selection While Searching

Selected albums remain visible while the user searches and adds more albums.

The proposed interface uses a persistent selection tray: beside the search results on desktop and below them on mobile.

Possible approaches include:

- Keep a selected-albums tray visible beside or below the search results.
- Move selected albums to a separate review step after searching is complete.
- Add albums immediately and show only a count until the user opens the playlist.

### 7. Spotify Refresh Timing

Effemeral refreshes a connected playlist from Spotify only when the user chooses a clearly labelled `Refresh Spotify` action. The interface should show when the last refresh occurred and make clear that Spotify remains canonical after the refresh.

Possible approaches include:

- Refresh automatically when opening the connected playlist.
- Refresh only when the user chooses a clearly labelled Refresh Spotify action.
- Refresh automatically when the data is stale, with the last refresh time and pending changes shown first.

### 8. Saving Album Selections

Album selections save immediately in Effemeral. Spotify sync remains a separate explicit action, so work is not lost and external changes remain deliberate.

Possible approaches include:

- Save selections immediately as the current Effemeral playlist, with Spotify sync remaining a separate explicit action.
- Hold selections locally until the user confirms the whole selection, then save and sync together.
- Save a draft selection first, then promote it to the connected playlist during sync.

### 9. Creating a Playlist

`Create New Playlist` creates the playlist immediately. Naming is optional, with a generated fallback name when the user leaves it blank.

Possible approaches include:

- Create it immediately with an optional name field and a generated fallback name.
- Require a playlist name before creating it.
- Create it immediately as an unnamed draft, then ask for a name after the first album is selected.

### 10. Recommendations In The Build Flow

Related-album recommendations remain a secondary action from the playlist page. They should support discovery without competing with direct Album, Artist, or Genre search.

Possible approaches include:

- Keep recommendations as a secondary action after the main search results.
- Include recommendations alongside search results by default.
- Keep recommendations on a separate discovery page and out of playlist building.

### 11. Action Labels

Use short verb-object labels that make the result of an action obvious without requiring the user to interpret internal terminology. Use supporting text near the control when an action has sync or data consequences.

Should labels use short verb-object phrases, or include more explanation in the label itself?

Examples of the proposed short style:

- `Add Album`
- `Remove Album`
- `Refresh Spotify`
- `Sync To Spotify`
- `Keep In Effemeral`

### 12. Connected Playlist Presentation

Connected playlists use one unified page. Effemeral album information, Spotify status, last refresh, and `Refresh Spotify` appear in the same working context.

Possible approaches include:

- Use one unified playlist page, with the Spotify connection and `Refresh Spotify` action shown in the header or status area.
- Use separate Effemeral and Spotify tabs within the same playlist page.
- Make Spotify the main view and show Effemeral-only metadata as a secondary section.

### 13. Album Order

Album order is edited in Effemeral. `Sync To Spotify` pushes the proposed album order to Spotify, after which Spotify remains canonical for later refreshes.

Possible approaches include:

- Reorder albums in Effemeral, show the proposed order, and push that order to Spotify during sync.
- Change order only in Spotify, then use `Refresh Spotify` to reflect it in Effemeral.
- Allow both, but require an explicit order review before either side changes.

### 14. Sync Removal Behaviour

`Sync To Spotify` shows Spotify items absent from Effemeral in the sync review and requires explicit confirmation before removing them.

Possible approaches include:

- Mirror Effemeral exactly and remove Spotify items that are no longer present.
- Append or reorder Effemeral albums while preserving Spotify-only items.
- Show removals in the sync review and require explicit confirmation for each one.

### 15. Spotify-Only Tracks

Spotify-only tracks appear in a separate group in the unified playlist and sync review. They are preserved unless explicitly removed.

Possible approaches include:

- Group them as Spotify-only tracks and preserve them unless explicitly removed.
- Treat them as removals by default and include them in the confirmation list.
- Hide them from the main album view but show a count and details in the sync review.

### 16. Mobile Selection Tray

On mobile, the persistent selection tray is a compact expandable section below the search results. It shows the selected count without taking over the screen and expands when the user needs to review or remove selections.

Possible approaches include:

- Keep it below the search results as a compact expandable section.
- Make it a sticky bottom drawer that opens when the selection count is tapped.
- Show only a selection count while searching, then expand it when the user pauses or chooses `Review Selection`.

### 17. Default Search Mode

Artist Search is selected by default when the user opens a new playlist, supporting discography-led discovery.

Possible approaches include:

- Start with Album search because the workflow is album-first.
- Start with the last search mode the user used.
- Start with Artist search because it supports exploring a full discography.

### 18. Artist Search Results

Artist results use a grouped discography. Albums, EPs, live releases, compilations, and other release types remain visibly separate.

Possible approaches include:

- Show the artist’s eligible albums as one selectable discography list.
- Group the discography by album, EP, live, compilation, and other release types.
- Show only eligible albums by default, with an optional control for other release types.

### 19. Group Selection Actions

The eligible album group supports `Add All Albums`. Other release groups remain individually selectable so live, compilation, demo, bootleg, and special releases are not added accidentally.

Possible approaches include:

- Allow individual album selection and group actions such as `Add All Albums`.
- Allow only individual album selection for precise control.
- Allow group actions only for eligible studio albums, with individual selection for other groups.

### 20. Genre Search Results

Genre results are grouped by artist, with each artist showing their selectable albums.

Possible approaches include:

- Group results by artist, with each artist showing selectable albums.
- Show one ranked album list with artist and genre metadata.
- Group results by genre sub-style first, then by artist.

### 21. Search Result Order

Search results are ordered newest release first by default, supporting current discovery.

Possible approaches include:

- Newest release first, supporting current discovery.
- Relevance first, using the selected search mode and listening context.
- Artist and release order, supporting a chronological discography view.

### 22. Album Selection Control

An album uses one toggling action: it starts as `Add Album` and changes to `Remove Album` after selection.

Possible approaches include:

- Use one action that changes from `Add Album` to `Remove Album` after selection.
- Use a checkbox on each album and keep the selected tray as the place where changes are confirmed.
- Use an `Add Album` action and remove selected albums only from the selection tray.

### 23. Discography Density

Eligible albums remain open by default. EPs, live releases, compilations, and other release groups are collapsed but available.

Possible approaches include:

- Keep eligible albums open and collapse other release groups by default.
- Keep every release group open for a complete discography view.
- Collapse every group and let the user open only the group they need.

### 24. Playlist State Language

Use labelled status badges for Draft, Synced, Archived, Pending, and Unavailable. Add brief supporting text only when the state or its consequence needs explanation.

Possible approaches include:

- Use a labelled status badge with a short explanation when needed.
- Use colour, icon, and label together for every state.
- Use separate page sections for each state and avoid badges.

### 25. Playlist Index Scope

The playlist index shows active playlists by default. Archived playlists remain available through a filter.

Possible approaches include:

- Show active playlists by default and reveal archived playlists through a filter.
- Show every playlist together, with status badges and sorting.
- Separate active, draft, synced, and archived playlists into dedicated sections.

### 26. Active Playlist Order

Active playlists are ordered with pinned playlists first, followed by recently updated playlists.

Possible approaches include:

- Pinned playlists first, then recently updated playlists.
- Recently updated playlists only.
- Alphabetical order, with a separate pinned section.

### 27. Navigation Hierarchy

Primary navigation is reduced to Playlists, Explore, and Listening. Home and the remaining areas sit under More.

Possible approaches include:

- Keep Home, Playlists, Explore, and Listening as primary navigation, with Library, To Complete, Spotify Archive, Sources, and Settings under More.
- Put every major area in one navigation list with no primary/secondary distinction.
- Reduce the primary navigation to Playlists, Explore, and Listening, with Home and the remaining areas under More.

### 28. Home Destination

Home remains a compact overview with recent playlists, listening context, pending actions, and useful shortcuts. Playlists remains the main working area.

Possible approaches include:

- Keep Home as a compact overview with recent playlists, listening context, and pending actions.
- Make Home redirect to Playlists as the main working area.
- Remove Home and use Playlists as the application entry point.

### 29. Home Priority

Home prioritises recent playlists, their states, and the next useful action.

Possible approaches include:

- Recent playlists and the next playlist action.
- Pending Spotify refreshes, sync reviews, and unavailable albums.
- Listening activity and discovery context from Last.fm.

### 30. Source Distinction

Use compact `Last.fm` and `Spotify` source labels beside the relevant data. Avoid adding separate source sections when a label can preserve the context.

Possible approaches include:

- Use small source labels such as `Last.fm` and `Spotify` beside the relevant data.
- Use separate Last.fm and Spotify sections on each page.
- Explain the source only in supporting text and help content.

### 31. Visual Direction

Which visual direction should guide the redesign?

Use **The Personal Record Shop**: curated, editorial, tactile, and quietly distinctive. It should retain the archive discipline needed for clear source labels, state badges, and Spotify review.

The alternatives were:

- **The Personal Record Shop:** curated, editorial, tactile, and quietly distinctive.
- **The Listening Archive:** quiet, structured, chronological, and evidence-led.
- **The Modern Music Workshop:** clear, practical, and responsive, with stronger control grouping.

### 32. Success Test

The primary success test is the core playlist flow: create a playlist, search by artist, select several albums, and see the saved selection without leaving the main workflow.

## Decisions

- Visual direction: **The Personal Record Shop**, with archive discipline for source labels, state badges, and Spotify review.
- Primary success test: the core playlist flow remains continuous from playlist creation through artist search, album selection, and saved selection.
- Navigation: keep More expanded on desktop and collapsed on mobile.
- Mobile More navigation: open secondary links in a full-screen menu.
- Playlist search: open the unified playlist page with a prominent Artist Search panel; Album and Genre remain separate modes.
- Selection tray: show it after the first album selection rather than displaying an empty tray.
- Reference hierarchy: use Last.fm and Spotify for structure and interaction, Bandcamp for album presentation, and Are.na for simplicity and restraint.
- Album metadata: show essential details by default; keep genres, listening history, and deeper source details expandable.
- Album presentation: use medium editorial rows with noticeable artwork, rather than large cards or dense archive rows.
- Album row interaction: keep selection as a separate right-side action; album content remains available for opening details.
- Selection tray: provide a full playlist editor with artwork, metadata, ordering, removal, and Spotify status; keep it collapsed on mobile until opened.
- Builder layout: show search and the playlist editor side by side on desktop, then stack them on mobile with the editor expandable.

## Deferred

- Implementation details.
- Component and CSS changes.
- New data sources or recommendation rules.
- Any change to Spotify or Last.fm behaviour.

## Success Measures

- A user can create a playlist, search by artist, select several albums, and confirm those selections are saved without leaving the main workflow.
- The workflow makes the next action obvious at each step.
- The selected-album tray remains available while search results change.

## Implementation Breakdown

### Slice 1: Navigation And Application Shell

- Reduce primary navigation to Playlists, Explore, and Listening.
- Move Home, Library, To Complete, Spotify Archive, Sources, and Settings under More.
- Keep More visually anchored and consistent across desktop and mobile.
- Keep Home as a compact overview of recent playlists and the next action.
- Preserve all existing route names and navigation destinations.

### Slice 2: Playlist Creation And Album Selection

- Make `Create New Playlist` the clear starting action.
- Open the unified playlist page immediately after creation.
- Default to Artist Search, with separate Album and Genre modes.
- Group artist results by release type, keeping eligible albums open and other releases collapsed.
- Add `Add Album` and `Remove Album` actions, plus `Add All Albums` for eligible albums.
- Save selections immediately in Effemeral.
- Show the full playlist editor after the first selection; keep it visible on desktop and expandable on mobile.

### Slice 3: Unified Playlist And Spotify State

- Present Effemeral and connected Spotify information on one playlist page.
- Add labelled state badges and compact source labels.
- Add manual `Refresh Spotify` with last-refresh information.
- Preserve unavailable Effemeral albums and Spotify-only tracks in clearly separated sections.

### Slice 4: Sync Review And Ordering

- Keep album ordering in Effemeral.
- Show additions, removals, order changes, and Spotify-only tracks before syncing.
- Require explicit confirmation for removals.
- Use short action labels such as `Sync To Spotify`.

### Slice 5: Playlist Index And Status

- Show active playlists by default, ordered pinned then recent.
- Keep archived playlists behind a filter.
- Show state badges and make active, draft, synced, and archived states easy to scan.

### Slice 6: Visual System And Responsive Polish

- Apply the Personal Record Shop direction using the existing Noto typography and green/light/dark foundations.
- Standardise hierarchy, controls, status badges, source labels, album rows, and action states.
- Reduce clutter and remove controls that do not serve the current task.
- Verify desktop and mobile layouts against the core success test.

### Slice Dependencies

- Slice 1 establishes the shell and entry points without changing domain behaviour.
- Slice 2 establishes the workflow and selection state needed by every later slice.
- Slice 3 depends on the unified playlist model from Slice 2.
- Slice 4 depends on the connected playlist state from Slice 3.
- Slice 5 can follow Slice 1 or run alongside Slice 3, but should use the same state and action vocabulary.
- Slice 6 follows the interaction decisions, so styling does not hide unresolved behaviour.

### Slice Non-Goals

- No new recommendation algorithm or data source.
- No automatic Spotify refresh.
- No change to Spotify or Last.fm ownership rules.
- No replacement of semantic HTML with a component abstraction solely for styling.

## Canonical Implementation Brief

The confirmed decisions above are the source of truth. The earlier approach lists in the discovery record are retained as design history only and are not open alternatives.

### Slice 1 Checklist: Navigation And Application Shell

- Reduce primary navigation to Playlists, Explore, and Listening.
- Move Home, Library, To Complete, Spotify Archive, Sources, and Settings under More.
- Keep More expanded on desktop.
- Collapse More by default on mobile and open it as a full-screen menu.
- Preserve existing route names and destinations.
- Keep the music-note identity, Noto typography, green palette, and light/dark themes.
- Preserve semantic HTML and existing playlist/Spotify behaviour.
- Keep active-link styling clear and keyboard accessible.

### Slice 1 Acceptance Checks

- Existing navigation links still resolve to their current routes.
- The current page has an identifiable active state.
- More is expanded on desktop.
- More opens and closes as a full-screen mobile menu.
- Escape and a visible close control dismiss the mobile menu.
- Keyboard focus remains usable while the menu is open.
- Light and dark themes remain readable.
- Desktop and mobile layouts have no horizontal overflow.

### Later Slice Contract

- Slice 2 introduces the prominent Artist Search panel, separate search modes, grouped discographies, and the full playlist editor after the first selection.
- Slice 3 unifies Effemeral and Spotify state on one playlist page with manual refresh and clear source labels.
- Slice 4 adds explicit sync review for additions, removals, ordering, and Spotify-only tracks.
- Slice 5 simplifies the playlist index around active, pinned, recent, and archived states.
- Slice 6 applies the Personal Record Shop visual system and verifies the core flow on desktop and mobile.

## Reference Principles

- **Last.fm:** personal listening history, time-based evidence, library views, and scrobble context.
- **Spotify:** fast playlist actions, clear connection state, and familiar playback-oriented interactions.
- **Bandcamp:** album-first presentation, artist and label context, and human editorial discovery.
- **Are.na:** restrained layouts, calm browsing, and collection-oriented exploration.
