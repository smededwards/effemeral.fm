# Effemeral Visual Redesign

Status: Discovery

This document records decisions for the next visual redesign. It is deliberately separate from `DESIGN.md`, which describes the current interface. Nothing in this document is considered approved until marked `Approved`.

## Redesign Goal

Make Effemeral feel clearer, calmer, and more purposeful while making album-first playlist creation easier to understand and use across desktop and mobile.

The redesign should improve the interface without weakening the product's central distinction:

- Last.fm explains what the listener has heard.
- Spotify explains what can be played and synced.
- Effemeral turns both sources into deliberate album playlists for discovery.

## Confirmed Constraints

These decisions are already established and should not be reopened during visual exploration:

- Effemeral is primarily for one listener's personal music archive.
- Playlist creation is album-first.
- Last.fm remains the listening-history source.
- Spotify remains the availability, track, and sync source.
- The music-note identity remains.
- The green palette remains, although its application may be refined.
- Noto Sans and Noto Serif remain the preferred fonts.
- Light and dark themes remain supported.
- Semantic HTML remains preferred for actions.
- Existing playlist actions and Spotify behaviour must be preserved.
- Desktop and mobile layouts are both in scope.

## Problems To Solve

The redesign must address these observed problems:

- Playlist hierarchy is not immediately clear.
- Draft, synced, archived, and Effemeral states need stronger distinction.
- Playlist rows and album rows need a more consistent archive structure.
- Buttons, links, hover states, radii, and alignment have drifted between screens.
- Search, sort, date, and filter controls need clearer grouping and feedback.
- Mobile navigation and dense playlist controls need a more deliberate layout.
- Recommendation and Spotify-sync consequences need to be understandable at the point of action.
- Empty, unavailable, loading, error, and partial-sync states need equal design attention.

## Product Success Criteria

The redesign is successful when the listener can:

1. Understand where they are and what state a playlist is in immediately.
2. Create or edit a playlist without guessing which controls are relevant.
3. Scan albums by title, artist, order, availability, and completion.
4. Distinguish Last.fm evidence from Spotify availability.
5. Review proposed Spotify changes before anything is synced.
6. Recover from missing tracks, failed imports, and partial syncs without losing work.
7. Use the same workflows comfortably on a narrow mobile screen.

## Candidate Visual Directions

These are exploration directions, not final choices.

### Direction A: The Personal Record Shop

Curated, editorial, tactile, and quietly distinctive. Album titles carry the visual focus; metadata behaves like shelf information; actions feel like deliberate shop controls.

**Strengths:** strongest fit for album-first discovery and the existing Noto pairing.

**Risks:** can become decorative or slow to scan if the editorial treatment is too strong.

### Direction B: The Listening Archive

Quiet, structured, chronological, and evidence-led. The interface feels like a personal collection ledger with strong source and state markers.

**Strengths:** clearest for history, completion, provenance, and archive states.

**Risks:** may feel too utilitarian for exploration and recommendation.

### Direction C: The Modern Music Workshop

Clear, practical, and responsive, with stronger control grouping and a more contemporary application shell.

**Strengths:** strongest for complex playlist editing, filtering, and sync review.

**Risks:** could lose the distinctive personal-archive character if it becomes generic software UI.

## Decision Criteria

Score each direction against these criteria before choosing one:

| Criterion | Question |
| --- | --- |
| Album-first clarity | Does the design make albums the primary unit? |
| Source clarity | Can the listener tell Last.fm and Spotify responsibilities apart? |
| Workflow confidence | Are playlist edits, review, and sync consequences obvious? |
| Scanability | Can dense lists be understood quickly? |
| Discoverability | Does the design encourage exploration without noise? |
| Responsive quality | Does the structure survive mobile widths? |
| Accessibility | Are contrast, focus, labels, and keyboard actions clear? |
| Distinctiveness | Does it feel like Effemeral rather than a generic dashboard? |
| Implementation fit | Can it evolve from the current Laravel, Blade, Tailwind, and CSS structure? |

## Decisions To Make

### 1. Visual Direction

Status: Open

Choose one candidate direction, or combine only specific principles with a stated reason.

### 2. Application Shell

Status: Open

Decide whether the sidebar remains the primary frame, becomes a compact rail, or becomes a responsive top-level navigation pattern.

### 3. Playlist Hierarchy

Status: Open

Define the visual order of:

- Playlist name
- Playlist type
- Draft, synced, or archived state
- Album count
- Spotify status
- Last sync information
- Playlist actions

### 4. Album Row

Status: Open

Define one reusable row pattern for artwork, order, album title, artist, release year, track availability, completion, and actions.

### 5. Controls

Status: Open

Define one consistent language for primary actions, secondary actions, destructive actions, links, filters, tabs, chips, and icon-only controls.

### 6. State Language

Status: Open

Define how Effemeral, draft, synced, archived, unavailable, pending, failed, and partial states differ through text, colour, borders, icons, and placement.

### 7. Search and Filtering

Status: Open

Define how search, sort, release year, genre, country, listening period, completion, and release type are grouped and how applied filters are shown.

### 8. Theme Behaviour

Status: Confirmed direction, details open

Keep light and dark themes, then verify contrast, accent usage, borders, focus states, and status colours in both.

### 9. Mobile Behaviour

Status: Open

Define what remains visible, what collapses, and how album actions, playlist actions, filters, and Spotify review behave on narrow screens.

## Required Review Surfaces

The selected direction must be tested against these screens before broad implementation:

1. Dashboard
2. Playlist index
3. Playlist detail
4. Spotify sync review
5. Catalogue and search filters
6. Recommendations review
7. Listening archive
8. Settings

## Implementation Sequence

Once a direction is approved:

1. Update the visual direction and token decisions in this document.
2. Update `DESIGN.md` to reflect the approved system rather than the incumbent system.
3. Establish shared tokens and semantic action styles.
4. Rework the application shell and navigation.
5. Rework playlist index and playlist detail together.
6. Rework album rows and state indicators.
7. Rework search, sort, and filter controls.
8. Rework recommendations and Spotify review/sync.
9. Complete mobile layouts and edge states.
10. Run accessibility, visual, regression, and workflow QA.

## Decision Record Template

Use this format for each approved decision:

```md
## Decision: [short name]

Status: Approved | Open | Rejected

### Choice

[The selected design decision.]

### Why

[The product or workflow reason.]

### Alternatives considered

- [Alternative]: [why it was not selected]

### Affected surfaces

- [Screen or component]

### Validation

- [QA or visual check required]
```

## Current Recommendation

Start with Direction A, The Personal Record Shop, using Direction B's discipline for source provenance and state language. This keeps the product distinctive without sacrificing the clarity required for playlist editing and Spotify sync.

Status: Proposed, not yet approved.
