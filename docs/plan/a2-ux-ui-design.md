# A2: UX and UI design

Stage A, step 2: how the app looks, reads and behaves, decided before any code, so the page is built in one
pass and the end-to-end tests and the walkthrough can target it. What it must do is in
[A1](a1-requirements.md); how it moves between states is in [A3](a3-flows-and-states.md).

**Revised after the first page review (2026-11-15).** The look changed to a clean, light-only admin dashboard
(white cards on a light grey ground, thin borders, one blue accent), adding domains moved into a sheet that
slides in from the right, the kit's Appearance setting and dark mode were removed, and the landing page and the
logo were designed. The copy deck is unchanged apart from the empty state's body (the paste box is no longer
"above") and the landing page's lines. A static mockup was approved from this section and is kept as a reference in
`docs/design/mockup.html` (the logo alone: `docs/design/logo.svg`); this file stays the
source of truth.

## Design principles

1. **Most urgent first.** A user should know in five seconds whether anything needs action.
2. **Say what happened, in plain words.** Every result, rejection and failure has a sentence a non-technical
   user understands. No HTTP codes, except in the one registry-error message.
3. **Never overstate certainty.** "Not registered" isn't "available"; a failed lookup is "Unknown", never a
   guess; an old result shows its age.
4. **Text, not colour alone.** Every status has a label and an icon as well as a colour.
5. **One page.** Everything happens on `/watchlist`. Adding happens in a sheet over the page; the only other
   modal is the remove confirmation.

## Journeys

| # | Journey | Steps | Screen states (below) |
|---|---|---|---|
| J1 | First visit | Log in → the empty watchlist explains what it's for and offers Add domains → the add sheet opens → paste → Add domains → rows "Checking…" → results fill in | S0 → S10 → S2 → S3 → S4 |
| J2 | Routine check | Open → the most urgent rows are at the top → read the badges → done | S4 |
| J3 | Fix a bad paste | The sheet stays open: its summary lists each invalid entry and why → they're back in the box → edit → add again | S10 → S2 → S2 |
| J4 | Too much at once | Paste 60 names in the sheet → "Paste up to 50 domains at a time (you pasted 60)" → nothing added; the sheet stays open and the text stays to trim | S10 → S1 |
| J5 | Clean up | Tick rows or select all → Remove selected → confirm → "Removed 3 domains." | S5 → S6 → S7 |
| J6 | Too fast | The 11th action in a minute → "Too many requests. Try again in 42 seconds.", in the sheet for an add, above the table for a remove | S8 |
| J7 | Registry trouble | A row shows Unknown with the reason and keeps its last confirmed data and time | S9 |

## Information architecture

- **Starter kit pages, unchanged in structure** apart from the app name "Domain Watchlist": log in, register,
  forgot password, two-factor, settings (profile, security). They take the new look through the tokens below.
  The **Appearance** settings page is removed: the app is light only.
- **The landing page `/`** (the kit's welcome page), redesigned: see "Landing page" below.
- **One app page: `/watchlist`.** It's the home page after login and the only item in the navigation.
  `/dashboard` redirects to it.

## Layout

The kit's sidebar layout, restyled. The page is the header, the messages, and one card holding the toolbar and
the table (a list of cards on phones). The paste box lives in the add sheet.

**Desktop (1024 px and wider):** a 256 px white sidebar, a 64 px white top bar with the sidebar toggle and the
breadcrumb, and the content on the light grey ground, 32 px padding, at most 1216 px wide.

```
┌ Sidebar ───────┐┌ [▯] │ Watchlist ─────────────────────────────────────────────────────────┐
│ [◴] Domain     │├────────────────────────────────────────────────────────────────────────┤
│     Watchlist  ││ Watchlist                                    8 of 200  [ + Add domains ] │
│                ││ Domains you watch, most urgent first.                                    │
│ ▸ Watchlist    ││ ┌ ✓ Removed 2 domains. ─────────────────────────────────────────────────┐│
│                ││ └────────────────────────────────────────────────────────────────────────┘│
│                ││ ┌───────────────────────────────────────────────────────────────────────┐│
│                ││ │ [▣] Select all   2 selected                      [ 🗑 Remove selected ] ││
│                ││ ├───┬──────────────────┬────────────┬───────────────────────┬───────────┤│
│                ││ │   │ Domain           │ Expires    │ Status                │ Last      ││
│                ││ │   │                  │            │                       │ confirmed ││
│                ││ ├───┼──────────────────┼────────────┼───────────────────────┼───────────┤│
│                ││ │ ☑ │ oldsite.net      │ 2026-10-02 │ ✕ Expired (in         │ 5 min ago ││
│                ││ │   │                  │            │   redemption)         │           ││
│                ││ │   │                  │            │ The registry will …   │           ││
│                ││ │ ☐ │ closedshop.org   │ 2026-11-03 │ ✕ Expired             │ 5 min ago ││
│                ││ │   │                  │ 12 days ago│                       │           ││
│ (DU) Demo user ││ │ ☑ │ mybakery.net     │ 2026-11-30 │ ◷ Expiring soon       │ 5 min ago ││
│      …     ⇕   ││ │   │                  │ in 15 days │                       │           ││
└────────────────┘│ └───┴──────────────────┴────────────┴───────────────────────┴───────────┘│
                  └────────────────────────────────────────────────────────────────────────┘
```

- **Header:** the title and subtitle on the left; on the right the count ("8 of 200") and the primary
  **Add domains** button, which opens the add sheet.
- **Messages:** between the header and the card, one at a time: the removed message (S7), an add summary when
  the sheet closed itself (S2), and the rate-limit message when a remove hit the limit (S8).
- **The card:** the toolbar row (Select all, "N selected", Remove selected) on top, then the table. In S0 the
  toolbar stays, with its controls disabled, and the empty state takes the table's place.
- **Rows:** the domain name in the monospace stack (it makes "rn" and "m" easy to tell apart), dates in tabular
  figures, the small text under a date or badge in `ink-muted`. A ticked row is tinted `brand-soft`; a hovered
  row `ground`.

**The add sheet** (480 px wide from the right; the full screen below 640 px), shown after a mixed paste:

```
                                          ┌ Add sheet ───────────────────────────────────┐
   the page behind, dimmed by the scrim   │ Add domains                              [✕] │
                                          │ Expiry dates and statuses appear as each one │
                                          │ is checked.                                  │
                                          ├──────────────────────────────────────────────┤
                                          │ ┌ ✓ Added 4. 1 already on your list. ──────┐ │
                                          │ │   2 not valid:                            │ │
                                          │ │   shop..com: Has an empty part (two dots  │ │
                                          │ │   in a row)                               │ │
                                          │ │   https://x.com: Enter just the domain,   │ │
                                          │ │   like example.com                        │ │
                                          │ └───────────────────────────────────────────┘ │
                                          │ Domains to add                               │
                                          │ ┌──────────────────────────────────────────┐ │
                                          │ │ shop..com                                │ │
                                          │ │ https://x.com                            │ │
                                          │ └──────────────────────────────────────────┘ │
                                          │ Separate with spaces, commas or new lines.   │
                                          │ Up to 50 at a time.                          │
                                          │ (a whole-paste error shows here, in red)     │
                                          ├──────────────────────────────────────────────┤
                                          │                            [ Add domains ]   │
                                          └──────────────────────────────────────────────┘
```

The message slot at the top of the sheet holds the summary (S2) or the rate-limit message (S8), never both.
The whole-paste error (S1) sits under the box it's about. The footer stays at the bottom of the sheet while the
body scrolls.

**Phone (below 640 px):** the sidebar folds into the top bar's menu; Add domains spans the width under the
title; the toolbar sits in its own card above the list; each row is a card.

```
┌ [▯] │ Watchlist ─────────────────────┐
│ Watchlist                            │
│ Domains you watch, most urgent first.│
│ 8 of 200                             │
│ [          + Add domains           ] │
│ ┌──────────────────────────────────┐ │
│ │ [▣] Select all  2 selected       │ │
│ │                 [Remove selected]│ │
│ └──────────────────────────────────┘ │
│ ┌──────────────────────────────────┐ │
│ │ ☑ mybakery.net                   │ │
│ │   ◷ Expiring soon   in 15 days   │ │
│ │   Expires 2026-11-30             │ │
│ │   Last confirmed 5 min ago       │ │
│ └──────────────────────────────────┘ │
└──────────────────────────────────────┘
```

Checked at 375, 768 and 1280 px wide, and at 200% zoom.

## The add sheet

The kit's `Sheet` (`side="right"`), opened by the header's **Add domains** button or the empty state's.

| After Add domains in the sheet | The sheet | Where the result shows | The box | Focus |
|---|---|---|---|---|
| Nothing left to fix: every entry added or already listed | Closes itself | The summary on the page, above the card (S2) | Empty | The header's Add domains button |
| Some entries not valid | Stays open | The summary at the top of the sheet, with each invalid entry and its reason (S2) | Only the invalid entries | The box |
| Whole paste rejected | Stays open | The paste error under the box (S1) | Unchanged | The box |
| Rate limited | Stays open | The rate-limit message at the top of the sheet (S8) | Unchanged | The box |

- **Opening:** focus moves to the paste box. The page behind is dimmed and inert (the dialog traps focus and
  hides the rest from assistive technology).
- **Closing:** the ✕ button (labelled "Close"), Esc, or a click on the dimmed page. Focus returns to the button
  that opened the sheet, or to the header's Add domains button if that one is gone (the empty state's, after
  the first add).
- **Nothing is lost by closing:** the box's text is kept by the page until it reloads, so reopening shows it
  again; the sheet's summary stays until the next add, so reopening still explains the entries left in the box.
- **The answer lands where the user is:** if the sheet was closed before an add's answer came back, the summary
  or the rate-limit message shows on the page instead.
- **Submitting:** the button or Ctrl/⌘+Enter in the box; while submitting, the button shows a spinner and is
  disabled.
- **Behind the sheet:** polling goes on, so the rows update while it's open.

## Landing page

`/`, the kit's welcome page replaced. Always light, centred, nothing else on the page:

```
┌──────────────────────────────────────────────────────────────────┐
│                                                                  │
│                              [◴]          56 px brand tile       │
│                        Domain Watchlist                          │
│     Paste the domains you look after and see, most urgent first, │
│     which ones are about to expire. Each one is checked with its │
│     registry in the background.                                  │
│                    [ Log in → ]   [ Register ]                   │
│                                                                  │
│   ∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿∿  a soft brand line over a wash      │
│   ╷╷╷╷╿╷╷╷╷╷╷╿╷╷╷╷╷╷╿╷╷╷╷╷╷╿╷╷╷  day ticks, week ticks, a few markers│
└──────────────────────────────────────────────────────────────────┘
```

- The brand tile (56 px, radius 14, the mark at 32 px, a soft brand-tinted shadow); the name as the `h1`
  (30 px on phones, 36 px from 640 px, 44 px from 1024 px, semibold, tight tracking); the two sentences in
  `ink-muted` at 16–18 px, balanced; then the actions.
- **Signed out:** **Log in** (primary, with an arrow) and **Register** (secondary). **Signed in:** one primary
  button, **Open watchlist**. On phones the buttons stack at full width.
- **The backdrop**, at the bottom, decoration only (`aria-hidden`): a calendar strip of thin day ticks
  (`line`), taller week ticks (`line-strong`) and a few taller `brand-ring` markers with a faint brand dot (the
  expiry dates), under a soft brand line with a fading wash; the edges fade out. Brand and neutral tints only,
  never a status colour, so it can't be read as a status. Its pattern is fixed (no random numbers at render).
- The page fades in once (`motion-safe` only).

## Logo

A countdown ring: a clock face whose ring stops short of twelve o'clock, with a dot in the gap where the time
runs out, and two hands. It says "time left on a domain" and stays legible at 16 px. White on the brand tile
(32 px tile, radius 9, in the sidebar; 56 px on the landing page; the favicon is the tile itself); `ink` when
it stands alone.

```svg
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25"
     stroke-linecap="round" stroke-linejoin="round">
  <path d="M12 4a8 8 0 1 1-6.93 4"/>
  <path d="M12 8.5V12l2.75 1.75"/>
  <circle cx="8" cy="5.07" r="1.25" fill="currentColor" stroke="none"/>
</svg>
```

The favicon (`public/favicon.svg`) is the same mark on a `#2F54EB` tile, 32 × 32 with radius 9. SVG only: the kit's
`favicon.ico` and `apple-touch-icon.png` (the kit's logo) are deleted, with their `<link>` tags.

## Screen states

Every state exists, has a test id where a test needs one, and appears in the walkthrough or the end-to-end
tests.

| # | State | Trigger | What the user sees | Test id |
|---|---|---|---|---|
| S0 | Empty | No domains | In the table card, under the toolbar (its controls disabled): the logo mark in a soft tile, "No domains yet.", "Paste the domains you want to watch. Expiry dates and statuses appear as each one is checked." and an **Add domains** button that opens the sheet | `empty-state`, `empty-state-add` |
| S1 | Whole paste rejected | Over 5,000 characters, over 50 entries, or the list would pass 200 | A red message under the paste box, in the sheet, naming the limit; nothing is added; the text stays and the sheet stays open | `paste-error` |
| S2 | Summary | After an add | A success alert (neutral if nothing was added) with the counts; invalid entries listed with their reasons and put back in the box. At the top of the sheet when something is left to fix; on the page, above the card, when the sheet closed itself | `add-summary`, `add-summary-invalid` |
| S3 | Checking | Rows with a queued check | A blue "Checking…" badge with a spinner, next to the last known data if any. A polite announcement: "Checking 4 domains…", then "All checks finished." | `status-{name}` |
| S4 | Results | Checks done | The status badges (below), sorted by urgency | `row-{name}`, `status-{name}` |
| S5 | Selection | Rows ticked | "N selected" in the toolbar; Remove selected enabled; select all is indeterminate when some are ticked | `select-{name}`, `select-all`, `remove-selected` |
| S6 | Confirm | Remove selected | A dialog: "Remove 3 domains?" / "They'll be removed from your watchlist. This can't be undone." / Cancel, Remove | `confirm-remove` |
| S7 | Removed | After confirming | An alert: "Removed 3 domains." | — |
| S8 | Rate limited | A write over the limit | A warning alert: "Too many requests. Try again in 42 seconds." At the top of the sheet for an add (the sheet stays open, the text stays); above the card for a remove | `rate-limit-message` |
| S9 | Lookup failed | The registry didn't answer properly | An Unknown badge with the reason in small text under it; the last confirmed expiry and time stay visible | `status-{name}` |
| S10 | Add sheet open | Add domains, in the header or the empty state | The sheet from the right over the dimmed page: title "Add domains", the paste box with its label and help, the Add domains button; focus in the box | `open-add-sheet`, `add-sheet` |

## Status badges

| Health | Label | Fill / border / text | Contrast | Icon | Small text under it |
|---|---|---|---|---|---|
| Expired, in redemption | Expired (in redemption) | solid red `#B42318` / `#B42318` / white | 6.57:1 | ✕ in a circle | "The registry will delete it unless it's restored" |
| Expired | Expired | solid red `#B42318` / `#B42318` / white | 6.57:1 | ✕ in a circle | "12 days ago" |
| Expiring soon | Expiring soon | amber `#FEC84B` / `#FEC84B` / `#7A2E0E` | 6.10:1 | clock | "in 17 days" |
| Unknown | Unknown | grey `#F2F4F7` / `#EAECF0` / `#344054` | 9.49:1 | question mark | the reason, e.g. "No answer within 5 seconds" |
| Pending or checking | Checking… | blue `#EEF2FF` / `#C7D2FE` / `#2443D0` | 6.73:1 | spinner (a static icon when reduced motion is on) | — |
| OK | OK | pale green `#ECFDF3` / `#ABEFC6` / `#067647` | 5.40:1 | check in a circle | "in 474 days" |
| Not registered | Not registered | white / `#D0D5DD` / `#475467` (outline) | 7.69:1 | dash | tooltip: "The registry has no record. That doesn't guarantee you can buy it." |

A pill: 22 px high, fully rounded, a 1 px border, 12 px semibold text, a 14 px icon in the text colour. **The
fill's lightness follows urgency**, so the three that must be told apart differ in lightness, not only in hue:
solid red (L\* 40), amber (L\* 83), pale green (L\* 98). Each keeps its label and icon, so colour is never
the only cue. Light only: there is no dark variant.

## Copy deck

The single source of every message. The enums' `label()` methods and the page must match this table word for
word; a unit test compares the enum labels with it.

**Page:** title "Watchlist"; subtitle "Domains you watch, most urgent first."; count "{n} of 200"; paste label
"Domains to add"; placeholder "example.com, example.org"; help "Separate with spaces, commas or new lines. Up
to 50 at a time."; button "Add domains".

**Summary:** "Added {n}." (or "Nothing added."), then "{n} already on your list.", then "{n} not valid:" and one
line per entry: "{entry}: {reason}". Singular and plural forms throughout ("1 domain", "3 domains").

**Whole-paste errors:**
- "Paste up to 50 domains at a time (you pasted {n})."
- "That's more than 5,000 characters. Paste fewer domains at a time."
- "This would take your list over 200 domains (you have {n}, and {m} are new)."

**Name rejections (`NameRejection`):**

| Case | Label |
|---|---|
| `NotAscii` | Internationalised names aren't supported yet |
| `LooksLikeUrl` | Enter just the domain, like example.com |
| `Subdomain` | Enter the registered domain (example.com), not a subdomain |
| `EmptyLabel` | Has an empty part (two dots in a row) |
| `BadLabel` | Use only letters, digits and hyphens, with no hyphen at the start or end |
| `TooLong` | Too long: 63 characters per part, 253 in total |
| `NoExtension` | Add the extension, like .com |
| `UnsupportedExtension` | Only .com, .net and .org are supported |

`Empty` entries are ignored silently; they're what separators leave behind.

**Lookup failures (`LookupFailure`):**

| Case | Label |
|---|---|
| `UnexpectedResponse` | Unexpected answer from the registry |
| `ResponseTooLarge` | The registry's answer was too large |
| `RateLimitedByRegistry` | Rate limited by the registry |
| `RegistryError` | The registry answered with an error (HTTP {code}) |
| `NoAnswer` | No answer within 5 seconds |
| `NoRdapServer` | No registry lookup server found |
| `CheckDidNotFinish` | The check didn't finish. Try again later. |

**Add sheet:** title "Add domains"; description "Expiry dates and statuses appear as each one is checked." (the
empty state's second sentence, reused); the close button's label "Close" (the kit's); then the page's paste
label, placeholder, help and button as above.

**Other:** "No expiry date published by the registry"; confirm title "Remove {n} domains?", body "They'll be
removed from your watchlist. This can't be undone.", buttons "Cancel" and "Remove"; "Removed {n} domains.";
"Too many requests. Try again in {n} seconds."; empty state as in S0 (its body no longer says "above": the
paste box is in the sheet); the empty state's button "Add domains".

**Landing page:** the name "Domain Watchlist"; "Paste the domains you look after and see, most urgent first,
which ones are about to expire. Each one is checked with its registry in the background."; buttons "Log in"
and "Register" (the kit's words), or "Open watchlist" when signed in.

**Dates:** the expiry date as `YYYY-MM-DD` (unambiguous in NZ, the Philippines and the US) with "in 17 days"
or "12 days ago" under it; last checked as relative time ("5 min ago"), with the exact UTC time in a tooltip.

## Interaction details

- **Adding:** in the add sheet; its opening, closing, focus and outcomes are in "The add sheet" above.
- **Submitting:** the button or Ctrl/⌘+Enter in the paste box. While submitting, the button shows a spinner and
  is disabled, so a double click can't send twice.
- **After an add:** the paste box holds only the rejected entries (empty if there were none). If something is
  left to fix, the sheet stays open and focus stays in the box; if not, the sheet closes and focus goes to the
  header's Add domains button.
- **Polling:** starts when any row is checking and stops when none is. The selection survives polling, keyed by
  row id.
- **Removing:** the dialog traps focus; afterwards, focus returns to the toolbar and the selection clears.
- **Keyboard:** every action is reachable by keyboard, with a visible focus ring. Each checkbox has a label:
  "Select mybakery.net".
- **Reduced motion:** no spinning; the Checking badge uses a static icon.

## Accessibility checklist

- [ ] The paste box has a label, its help text is linked with `aria-describedby`, and an error sets
      `aria-invalid` and is linked too.
- [ ] Badges carry text and an icon, never colour alone.
- [ ] The summary and check progress use a polite live region; the rate-limit alert uses `role="alert"`.
- [ ] The desktop table uses real table markup with header cells; the phone cards are a list.
- [ ] Targets are at least 24 × 24 px (44 px tall buttons on phones).
- [ ] Checked at 375, 768 and 1280 px, at 200% zoom, and by keyboard only.
- [ ] Text contrast at least 4.5:1 everywhere (the tokens below are measured on white and on the ground);
      focus rings and input borders that carry meaning at least 3:1.

**The add sheet:**
- [ ] It's a modal dialog (`role="dialog"`, `aria-modal`), named by its title ("Add domains") and described
      by its description; the page behind is inert while it's open.
- [ ] Opening moves focus into the paste box; Tab stays inside the sheet.
- [ ] Esc, the ✕ button (labelled "Close") and a click on the dimmed page close it; focus returns to the button
      that opened it, or to the header's Add domains button if that one is gone.
- [ ] When an add closes it, the page's summary is announced (polite live region) and focus is on the header's
      Add domains button, not lost to the page body.
- [ ] The paste box keeps its label, `aria-describedby` (help, and the error when there is one) and
      `aria-invalid` inside the sheet.
- [ ] Below 640 px it takes the full screen; its footer button stays reachable above the on-screen keyboard
      (the body scrolls, the footer doesn't); the box uses 16 px text so phones don't zoom in.
- [ ] Reduced motion: the sheet appears without the slide.

## Components

The kit's shadcn/ui components, nothing new installed: Sheet, Card, Textarea, Button, Alert, Table, Checkbox,
Badge, AlertDialog, Tooltip, Sidebar.

The page's own components, in `resources/js/components/watchlist/`: `AddDomainsSheet` (the sheet, holding
`AddDomainsForm`), `AddSummary`, `RateLimitAlert`, `WatchlistToolbar`, `WatchlistTable` (desktop),
`WatchlistCards` (phone), `StatusBadge`, `RemoveDialog`, `EmptyState`. Shared: `AppLogoIcon` (the new mark) and
`WelcomeBackdrop` (the landing page's strip).

## Visual

A clean admin dashboard: white surfaces on a light grey ground, thin borders, one restrained blue accent,
generous whitespace and compact tables. **Light only:** no dark variant, no theme switch, `color-scheme: light`.
The kit's class-based `dark` variant stays defined and the `dark` class is never set, so the kit's `dark:` classes stay
inert and its files untouched; removing the variant would make Tailwind follow the operating system's setting instead.
The palette, type scale, radii and component styles follow a reference design canvas; its web fonts are not
used (see Type).

**Colour tokens.** Defined once in `resources/css/app.css` under `@theme` as `--color-*`, and mapped onto the
kit's shadcn variables so the kit's components follow:

| Token | Hex | Use | Contrast |
|---|---|---|---|
| `ink` | `#101828` | Headings, domain names, main text (shadcn `--foreground`) | 17.75:1 on white |
| `body` | `#344054` | Table text, labels, secondary-button text, Unknown badge text (`--secondary-foreground`) | 10.46:1 |
| `ink-muted` | `#475467` | Subtitles, small text under dates and badges, help text, icons (`--muted-foreground`) | 7.69:1; 7.36:1 on the ground |
| `subtle` | `#667085` | Table header text and placeholders only | 4.97:1; 4.76:1 on the ground |
| `line` | `#EAECF0` | Card, table, sidebar and top-bar borders, row dividers (`--border`, `--sidebar-border`) | — |
| `line-strong` | `#D0D5DD` | Input, checkbox and secondary-button borders, the Not registered outline (`--input`) | — |
| `surface` | `#FFFFFF` | Cards, sidebar, top bar, sheet, inputs, dialogs, landing page (`--card`, `--popover`, `--sidebar`) | — |
| `ground` | `#F9FAFB` | The page behind the cards, the table header row, row hover (`--background`, `--accent`) | — |
| `surface-muted` | `#F2F4F7` | The Unknown badge fill (`--muted`, `--secondary`) | — |
| `brand` | `#2F54EB` | The one accent: primary buttons, the active nav item's text, links, focus rings, the logo tile (`--primary`, `--ring`, `--sidebar-primary`) | 5.85:1 on white; white on it 5.85:1 |
| `brand-hover` | `#2443D0` | Primary hover; the Checking… text | 6.73:1 on `brand-soft` |
| `brand-soft` | `#EEF2FF` | The active nav item, a ticked row, the Checking… fill, the avatar (`--sidebar-accent`) | — |
| `brand-ring` | `#C7D2FE` | The Checking… border, the landing backdrop's markers | — |
| `danger` | `#B42318` | Expired badges' fill, error text, Remove selected's text | 6.57:1 on white |
| `danger-strong` | `#D92D20` | The dialog's Remove button, an invalid box's border (`--destructive`) | white on it 4.83:1 |
| `danger-soft` | `#FEF3F2` | Error alert fill (border `#FECDCA`) | — |
| `warning-ink` | `#7A2E0E` | Expiring soon text, the rate-limit message's text | 6.10:1 on `warning`; 9.05:1 on `warning-soft` |
| `warning` | `#FEC84B` | Expiring soon fill | — |
| `warning-icon` | `#B54708` | The rate-limit message's icon | — |
| `warning-soft` | `#FFFAEB` | The rate-limit message's fill (border `#FEDF89`) | — |
| `success` | `#067647` | OK text and icon, the success summary's icon | 5.40:1 on `success-soft` |
| `success-soft` | `#ECFDF3` | OK fill (border `#ABEFC6`); the success summary's border is `#ABEFC6` on white | — |
| scrim | `#101828` at 40% | Behind the sheet and the remove dialog | — |

`--radius` becomes `0.5rem`, so the kit's `rounded-lg` is 8 px (buttons, inputs, nav items) and `rounded-xl`
12 px (cards, the table card, alerts). Status pills are fully rounded; the 32 px logo tile has radius 9.
Shadows: `0 1px 2px rgba(16,24,40,.05)` on cards, buttons and inputs; the sheet
`0 20px 24px -4px rgba(16,24,40,.08), 0 8px 8px -4px rgba(16,24,40,.03)`.

**Type.** The system font stacks, because the CSP allows no external fonts and a bundled font would be a new
package (the reference canvas uses two web fonts; they are not carried over): sans `ui-sans-serif, system-ui,
-apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif`; mono `ui-monospace, SFMono-Regular,
Menlo, Consolas, "Liberation Mono", monospace` for domain names and the paste box.

| Size / line | Weight | Use |
|---|---|---|
| 44 / 52 (30 / 36 on phones) | 600, tracking −0.02em | The landing page's name |
| 24 / 32 (20 / 28 on phones) | 600, tracking −0.01em | Page title |
| 18 / 28 | 600 | Sheet title |
| 16 / 24 | 600 | Empty-state title |
| 15 / 22 | 700 | The brand name in the sidebar |
| 14 / 20 | 400–600 | Body, table cells, buttons (600), nav items (500; 600 when active) |
| 13 / 18 | 400 | Small text under dates and badges, help text, card meta; mono 13 / 20 (600) for domain names |
| 12 / 18 | 600 | Table headers, badges |

Numbers in the count and the dates use tabular figures.

**Spacing.** A 4 px scale. Page padding 32 px (16 px on phones); 24 px from the header to the card; the toolbar
12 × 16 px; table cells 12 × 16 px (header cells 10 × 16 px); the sheet's header, body and footer 20–24 px
across; the sidebar 256 px wide with 40 px nav items; the top bar 64 px (56 px on phones).

**Components.**
- **Buttons:** 40 px high (44 px on phones, 36 px in the toolbar), radius 8, 14 px semibold. Primary: `brand`
  fill, white text, `brand-hover` on hover. Secondary: white, `line-strong` border, `body` text, `ground` on
  hover. Remove selected: secondary with `danger` text and a trash icon; disabled, it greys out
  (`#98A2B3` text, `line` border). The dialog's Remove: `danger-strong` fill, white text.
- **Focus:** a 2 px `brand` ring outside a 2 px white gap on buttons, links, checkboxes and badges with a
  tooltip; inputs turn their border `brand` and add a soft 4 px halo (`brand` at 24%).
- **Inputs:** white, `line-strong` border, radius 8, 10 × 14 px padding; placeholder `subtle`; an invalid box
  has a `danger-strong` border and its message in `danger` under it.
- **Checkboxes:** 16 px, radius 4, `line-strong` border; ticked or indeterminate, `brand` fill with a white
  mark; each in a 24 px target.
- **Table:** inside the card, header row on `ground` with `subtle` 12 px semibold headers, 1 px `line` dividers,
  no outer table border (the card has it).
- **Alerts:** white with a 1 px border, radius 12, a 20 px icon on the left: success (`#ABEFC6` border,
  `success` icon), neutral (`line` border, `ink-muted` icon), warning (`warning-soft` fill, `#FEDF89` border).
- **Sheet:** white, a `line` left border and the sheet shadow over the scrim; header (title, description, ✕ in
  a 40 px button) and footer separated from the body by `line` rules.
- **Navigation:** the sidebar's brand row (the 32 px logo tile and "Domain Watchlist"), one nav item
  "Watchlist" (`brand-soft` fill and `brand` text when active), the user menu at the bottom above a `line`
  rule. The top bar holds the sidebar toggle and the breadcrumb.

## Review gate

**[you]** Before the clock starts: walk through J1–J7 against the layout and the states, read the copy deck
aloud once, and confirm the badges. Changes are made here, not during the build.
