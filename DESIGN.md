---
name: Effemeral
description: A quiet personal record shop for album-first listening discovery.
colors:
  canvas-dark: "#0b0c0a"
  surface-dark: "#111411"
  surface-raised-dark: "#171b17"
  line-dark: "#2d352e"
  text-dark: "#f4f7f4"
  muted-dark: "#a7b1a8"
  accent-dark: "#00e676"
  accent-hover-dark: "#00b864"
  accent-ink-dark: "#0b0c0a"
  canvas-light: "#f4f8f5"
  surface-light: "#ffffff"
  surface-raised-light: "#e8f0ea"
  line-light: "#b8c8bc"
  text-light: "#142119"
  muted-light: "#526259"
  accent-light: "#008f5b"
  accent-hover-light: "#00784d"
  accent-ink-light: "#ffffff"
typography:
  display:
    fontFamily: "Noto Serif, Georgia, Cambria, Times New Roman, serif"
    fontSize: "clamp(2.25rem, 6vw, 4.5rem)"
    fontWeight: 600
    lineHeight: 1.05
    letterSpacing: "-0.04em"
  headline:
    fontFamily: "Noto Serif, Georgia, Cambria, Times New Roman, serif"
    fontSize: "2rem"
    fontWeight: 600
    lineHeight: 1.15
  body:
    fontFamily: "Noto Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.75
  label:
    fontFamily: "Noto Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "0.18em"
rounded:
  sm: "0.35rem"
  md: "0.55rem"
spacing:
  sm: "0.5rem"
  md: "1rem"
  lg: "1.5rem"
components:
  button-primary:
    backgroundColor: "{colors.accent-dark}"
    textColor: "{colors.accent-ink-dark}"
    rounded: "{rounded.sm}"
    padding: "0.65rem 1rem"
    height: "2.75rem"
  button-default:
    backgroundColor: "{colors.surface-dark}"
    textColor: "{colors.text-dark}"
    rounded: "{rounded.sm}"
    padding: "0.65rem 1rem"
    height: "2.75rem"
  card:
    backgroundColor: "{colors.surface-dark}"
    rounded: "{rounded.md}"
    padding: "1.5rem"
---

# Design System: Effemeral

## Overview

**Creative North Star: "The Personal Record Shop"**

Effemeral is a quiet, focused, exploratory workspace for building personal album playlists. Its visual language combines the restraint of a listening archive with the useful density of a well-kept record shop: clear shelves, strong album titles, restrained metadata, and green signals for actions that move a collection forward.

The interface is deliberately flat and layered. Depth comes from tonal surfaces, thin rules, and small elevation changes rather than floating panels or decorative effects. Noto Serif gives albums and page headings an editorial voice; Noto Sans keeps controls, metadata, and source distinctions practical.

**Key Characteristics:**

- Quiet archive surfaces with a vivid green action signal.
- Album-first hierarchy: title, artist, availability, then supporting detail.
- Focused controls with explicit source and sync states.
- Flat layered depth with restrained borders and small shadows.
- Responsive layouts that preserve working order on mobile.

## Colors

The palette is a near-black or cool-paper canvas with muted green surfaces and a single bright green action accent. Light mode preserves the same relationships with softer paper-like neutrals and a deeper green for readable contrast.

### Primary

- **Signal Green:** the primary action, active state, focus ring, and progress signal in dark mode.
- **Deep Archive Green:** the primary action and active state in light mode, where a darker accent keeps white text legible.

### Neutral

- **Night Canvas:** the dark page background.
- **Archive Surface:** the dark card and panel surface.
- **Raised Surface:** the subtle dark hover and secondary surface layer.
- **Cool Paper:** the light page background.
- **White Surface:** the light card and panel surface.
- **Archive Text:** primary text in each theme.
- **Muted Metadata:** secondary text, helper copy, and source metadata.
- **Rule Line:** borders, dividers, and track lines.

**The Signal Rule.** Use the bright accent for actions and state changes, not as a general decoration. Its scarcity keeps playlist decisions legible.

## Typography

**Display Font:** Noto Serif (with Georgia, Cambria, and Times New Roman fallbacks)
**Body Font:** Noto Sans (with system sans-serif fallbacks)
**Label/Mono Font:** Noto Sans; no separate monospace role is established.

**Character:** The serif voice makes album and playlist names feel collected and editorial. The sans voice makes controls, metadata, and source boundaries easy to scan.

### Hierarchy

- **Display** (600, responsive 2.25rem-4.5rem, 1.05): page and album titles.
- **Headline** (600, 2rem, 1.15): section and workflow headings.
- **Title** (600, approximately 1.25rem-1.5rem): album, artist, and playlist row titles.
- **Body** (400, 1rem, 1.75): descriptions and explanatory workflow copy.
- **Label** (700, 0.75rem, 0.18em, uppercase where used): section markers and source labels.

**The Album Title Rule.** Let the album or playlist title carry the strongest visual voice; supporting metadata should remain quieter and more compact.

## Layout

The application uses an archive shell: a persistent sidebar/navigation area on wide screens and a collapsible menu on smaller screens, with the working page in a flexible content workspace. Content is organized in bordered panels, two-column workflow regions, and full-width album rows.

Spacing follows a compact rhythm based on 0.5rem, 1rem, and 1.5rem steps, with larger vertical gaps between major workflow sections. Responsive layouts stack controls and columns rather than shrinking text below comfortable reading sizes. Album rows keep their title, artist, and action cluster associated at every breakpoint.

## Elevation & Depth

The system is flat and layered. Tonal changes between canvas, surface, and raised surface provide most depth; borders provide grouping and scanning structure. A small ambient shadow is reserved for hover or raised interactive states, not for every card.

### Shadow Vocabulary

- **Ambient interaction:** `0 1px 2px rgb(0 0 0 / 0.16), 0 8px 24px rgb(0 0 0 / 0.08)` in dark mode, with a softer equivalent in light mode.

**The Flat-By-Default Rule.** Surfaces should sit in the archive until interaction or hierarchy requires a small lift.

## Shapes

Controls and containers use gently curved corners: small controls use 0.35rem and larger cards use 0.55rem. Borders are thin and quiet, with stronger accent lines reserved for selected, focused, or actionable states. Avoid mixing square and heavily rounded action silhouettes on the same surface.

## Components

### Buttons

- **Shape:** gently curved corners (0.35rem), with a consistent 2.75rem minimum height.
- **Primary:** Signal Green or Deep Archive Green with theme-appropriate text, used for the next meaningful action.
- **Default:** surface background with a rule border, used for secondary actions.
- **Ghost:** transparent at rest, muted text, and a raised surface on hover.
- **Destructive:** muted red text and border treatment, without competing with the primary green action.
- **Hover / Focus:** small upward lift and ambient shadow on hover; a visible accent outline on keyboard focus.

### Chips

Genre and status chips use compact bordered silhouettes with muted text. They should communicate classification or state and should not look like primary actions unless they are explicitly interactive.

### Cards / Containers

- **Corner Style:** 0.55rem for major panels; 0.35rem for compact controls.
- **Background:** canvas, surface, and raised surface layers establish hierarchy.
- **Shadow Strategy:** use the ambient interaction shadow sparingly; borders do most of the structural work.
- **Border:** thin rule borders, with accent lines for selected or emphasized states.
- **Internal Padding:** generally 1rem-1.5rem, with compact rows using smaller spacing.

### Inputs / Fields

Inputs use a canvas background, a quiet rule border, compact padding, and the same corner language as buttons. Focus shifts the border to the accent and must remain visibly keyboard accessible. Labels remain semantic and readable rather than relying on placeholder text alone.

### Navigation

Primary navigation is a bordered, compact set of links with an accent edge or underline for the active route. Supporting navigation is visually quieter and grouped under "More." On mobile, the sidebar becomes a menu with the same link order and clear active state.

### Album Rows

Album rows are the signature working surface: an order marker, optional artwork, serif album title, sans-serif artist and availability metadata, and a right-aligned action group. Rows should remain solid or subtly opaque so boundaries are clear against the archive canvas.

## Do's and Don'ts

### Do

- **Do** use Noto Serif for album and playlist titles and Noto Sans for controls and metadata.
- **Do** reserve bright green for actions, active states, focus, and meaningful availability signals.
- **Do** preserve semantic HTML, visible focus states, and keyboard-operable workflows.
- **Do** keep source ownership and Spotify sync consequences visible near the relevant action.
- **Do** use flat tonal layering and quiet borders before adding stronger elevation.

### Don't

- **Don't** introduce competing button silhouettes or unrelated hover treatments.
- **Don't** use bright accent green as decoration across large areas of a page.
- **Don't** hide Last.fm and Spotify source distinctions inside generic metadata.
- **Don't** turn album-first workflows into track-first layouts without an explicit product reason.
- **Don't** use decorative cards, shadows, or rounded shapes that reduce scanability.
