# A2: UX and UI design

Stage A, step 2: how the app looks, reads and behaves, decided before any code, so the page is built in one
pass and the end-to-end tests and the walkthrough can target it. What it must do is in
[A1](a1-requirements.md); how it moves between states is in [A3](a3-flows-and-states.md).

## Design principles

1. **Most urgent first.** A user should know in five seconds whether anything needs action.
2. **Say what happened, in plain words.** Every result, rejection and failure has a sentence a non-technical
   user understands. No HTTP codes, except in the one registry-error message.
3. **Never overstate certainty.** "Not registered" isn't "available"; a failed lookup is "Unknown", never a
   guess; an old result shows its age.
4. **Text, not colour alone.** Every status has a label and an icon as well as a colour.
5. **One page.** Everything happens on `/watchlist`. No modals except the remove confirmation.

## Journeys

| # | Journey | Steps | Screen states (below) |
|---|---|---|---|
| J1 | First visit | Log in → empty watchlist explains what to paste → paste → summary → rows "Checking…" → results fill in | S0 → S2 → S3 → S4 |
| J2 | Routine check | Open → the most urgent rows are at the top → read the badges → done | S4 |
| J3 | Fix a bad paste | Summary lists each invalid entry and why → they're back in the box → edit → add again | S2 → S2 |
| J4 | Too much at once | Paste 60 names → "Paste up to 50 domains at a time (you pasted 60)" → nothing added; the text stays to trim | S1 |
| J5 | Clean up | Tick rows or select all → Remove selected → confirm → "Removed 3 domains." | S5 → S6 → S7 |
| J6 | Too fast | The 11th action in a minute → "Too many requests. Try again in 42 seconds." | S8 |
| J7 | Registry trouble | A row shows Unknown with the reason and keeps its last confirmed data and time | S9 |

## Information architecture

- **Starter kit pages, unchanged** apart from the app name "Domain Watchlist": log in, register, forgot
  password, two-factor, settings.
- **One app page: `/watchlist`.** It's the home page after login and the only item in the navigation.
  `/dashboard` redirects to it.

## Layout

**Desktop (1024 px and wider):**

```
┌ Sidebar ──────┐┌───────────────────────────────────────────────────────────────────────┐
│ ◆ Domain      ││ Watchlist                                               12 of 200     │
│   Watchlist   ││ Domains you watch, most urgent first.                                 │
│               ││ ┌ Add domains ──────────────────────────────────────────────────────┐ │
│ ▸ Watchlist   ││ │ ┌──────────────────────────────────────────────────────────────┐ │ │
│               ││ │ │ example.com, example.org                                     │ │ │
│               ││ │ │                                                              │ │ │
│               ││ │ └──────────────────────────────────────────────────────────────┘ │ │
│               ││ │ Separate with spaces, commas or new lines. Up to 50 at a time.    │ │
│               ││ │                                              [ Add domains ]      │ │
│               ││ └───────────────────────────────────────────────────────────────────┘ │
│               ││ ┌ ✓ Added 4. 1 already on your list. 1 not valid: ─────────────────┐ │
│               ││ │   shop..com: has an empty part (two dots in a row)                 │ │
│               ││ └───────────────────────────────────────────────────────────────────┘ │
│               ││ [☐] Select all      2 selected                   [ Remove selected ]  │
│               ││ ┌───┬──────────────────┬────────────┬─────────────────────┬─────────┐ │
│               ││ │ ☐ │ Domain           │ Expires    │ Status              │ Checked │ │
│               ││ ├───┼──────────────────┼────────────┼─────────────────────┼─────────┤ │
│ ◯ demo user   ││ │ ☑ │ oldsite.net      │ 2027-10-01 │ ✕ Expired (in       │ 5 min   │ │
└───────────────┘│ │   │                  │            │   redemption)       │ ago     │ │
                 │ │ ☐ │ mybakery.net     │ 2026-11-30 │ ◷ Expiring soon     │ 5 min   │ │
                 │ │   │                  │ in 17 days │                     │ ago     │ │
                 │ └───┴──────────────────┴────────────┴─────────────────────┴─────────┘ │
                 └───────────────────────────────────────────────────────────────────────┘
```

**Phone (below 640 px):** the paste box spans the width; the table becomes a list of cards; the toolbar stays
above the list.

```
┌──────────────────────────────────┐
│ ☐ mybakery.net                   │
│ ◷ Expiring soon · in 17 days     │
│ Expires 2026-11-30               │
│ Checked 5 min ago                │
└──────────────────────────────────┘
```

Checked at 375, 768 and 1280 px wide, and at 200% zoom.

## Screen states

Every state exists, has a test id where a test needs one, and appears in the walkthrough or the end-to-end
tests.

| # | State | Trigger | What the user sees | Test id |
|---|---|---|---|---|
| S0 | Empty | No domains | A card: "No domains yet." and "Paste the domains you want to watch above. Expiry dates and statuses appear as each one is checked." | `empty-state` |
| S1 | Whole paste rejected | Over 5,000 characters, over 50 entries, or the list would pass 200 | A red message under the paste box naming the limit; nothing is added; the text stays | `paste-error` |
| S2 | Summary | After an add | A success alert (neutral if nothing was added) with the counts; invalid entries listed with their reasons and put back in the box | `add-summary`, `add-summary-invalid` |
| S3 | Checking | Rows with a queued check | A blue "Checking…" badge with a spinner, next to the last known data if any. A polite announcement: "Checking 4 domains…", then "All checks finished." | `status-{name}` |
| S4 | Results | Checks done | The status badges (below), sorted by urgency | `row-{name}`, `status-{name}` |
| S5 | Selection | Rows ticked | "N selected" in the toolbar; Remove selected enabled; select all is indeterminate when some are ticked | `select-{name}`, `select-all`, `remove-selected` |
| S6 | Confirm | Remove selected | A dialog: "Remove 3 domains?" / "They'll be removed from your watchlist. This can't be undone." / Cancel, Remove | `confirm-remove` |
| S7 | Removed | After confirming | An alert: "Removed 3 domains." | — |
| S8 | Rate limited | A write over the limit | A warning alert: "Too many requests. Try again in 42 seconds." | `rate-limit-message` |
| S9 | Lookup failed | The registry didn't answer properly | An Unknown badge with the reason in small text under it; the last confirmed expiry and time stay visible | `status-{name}` |

## Status badges

| Health | Label | Colour | Icon | Small text under it |
|---|---|---|---|---|
| Expired, in redemption | Expired (in redemption) | red | ✕ in a circle | "The registry will delete it unless it's restored" |
| Expired | Expired | red | ✕ in a circle | "12 days ago" |
| Expiring soon | Expiring soon | amber | clock | "in 17 days" |
| Unknown | Unknown | grey | question mark | the reason, e.g. "No answer within 5 seconds" |
| Pending or checking | Checking… | blue | spinner (a static icon when reduced motion is on) | — |
| OK | OK | green | check | "in 474 days" |
| Not registered | Not registered | outline, slate | dash | tooltip: "The registry has no record. That doesn't guarantee you can buy it." |

Colours come from the Tailwind palette (600 shades on light backgrounds, 400 on dark), each with text contrast
of at least 4.5:1. The kit's light and dark appearance settings both work.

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

**Other:** "No expiry date published by the registry"; confirm title "Remove {n} domains?", body "They'll be
removed from your watchlist. This can't be undone.", buttons "Cancel" and "Remove"; "Removed {n} domains.";
"Too many requests. Try again in {n} seconds."; empty state as in S0.

**Dates:** the expiry date as `YYYY-MM-DD` (unambiguous in NZ, the Philippines and the US) with "in 17 days"
or "12 days ago" under it; last checked as relative time ("5 min ago"), with the exact UTC time in a tooltip.

## Interaction details

- **Submitting:** the button or Ctrl/⌘+Enter in the paste box. While submitting, the button shows a spinner and
  is disabled, so a double click can't send twice.
- **After an add:** the paste box holds only the rejected entries (empty if there were none), and focus stays in
  it.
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
- [ ] Targets are at least 24 × 24 px.
- [ ] Checked at 375, 768 and 1280 px, at 200% zoom, and by keyboard only.

## Components

The kit's shadcn/ui components, nothing new installed: Card, Textarea, Button, Alert, Table, Checkbox, Badge,
AlertDialog, Tooltip.

The page's own components, in `resources/js/components/watchlist/`: `AddDomainsForm`, `AddSummary`,
`RateLimitAlert`, `WatchlistToolbar`, `WatchlistTable` (desktop), `WatchlistCards` (phone), `StatusBadge`,
`RemoveDialog`, `EmptyState`.

## Visual

The kit's design tokens (Tailwind v4, shadcn/ui), the system font stack (the CSP allows no external fonts),
and the status colours above. No new brand colours.

## Review gate

**[you]** Before the clock starts: walk through J1–J7 against the layout and the states, read the copy deck
aloud once, and confirm the badges. Changes are made here, not during the build.
