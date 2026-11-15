# Phase 3B: Web track

Security headers, rate limits, the HTTP endpoints, the page and the seeders.

Owner: the **web** session, in worktree `../dw-web`, branch `phase3/web`. Time box: **50 minutes**, the last 8 for the AI
review.
Started: 2026-11-15 12:53
Finished: 2026-11-15 14:45

**Exit gate:** `composer qa` green in this worktree; steps B1–B7 committed; the page reviewed by a human; the AI
review done; the Review brief written.

Until Phase 4, the job is a stub and the health rules return Pending, so every row shows "Checking…". That's
expected. Test what this track owns (access, limits, shape, headers), not the health rules.

## Files this track owns

Create or edit only these, plus this phase file (its checkboxes, `Done:` notes, times, Review brief, Open questions and Handover). For anything else, stop and ask.

- `app/Http/Middleware/SecurityHeaders.php`, `bootstrap/app.php`, `app/Providers/AppServiceProvider.php`
- `app/Http/Requests/AddDomainsRequest.php`, `app/Http/Requests/SelectedDomainsRequest.php`
- `app/Actions/AddDomainsToWatchlist.php`, `app/Actions/Fortify/CreateNewUser.php`
- `app/Http/Controllers/WatchlistController.php` (stub from Phase 2), `app/Http/Presenters/WatchlistPresenter.php`
- `config/fortify.php` (the home path only)
- `resources/views/app.blade.php`, `resources/css/app.css`, `resources/js/pages/watchlist/**`,
  `resources/js/components/watchlist/**`, the kit's sidebar or navigation component (one nav item)
- `database/seeders/**`
- `tests/Feature/Watchlist/**`, `tests/Feature/Security/**`

## Steps

- [x] **B0 Prepare the worktree** (no commit): `cp ../domain-watchlist/.env .env`, `composer install`,
  `npm ci`, `touch database/database.sqlite`, `php artisan migrate`. Check: `composer qa` green.
  Done: `composer qa` green on the untouched worktree, 160 tests.

- [x] **B1 Security headers.** `SecurityHeaders` sets every header in `docs/security.md`, with a CSP nonce from
  `Vite::useCspNonce()`. Allow the Vite dev origin only while Vite's hot file exists. Give the kit's inline
  script in `app.blade.php` the nonce. Remove the external font link and use the system font stack. Register
  the middleware for the `web` group in `bootstrap/app.php`. Remove PHP's own `X-Powered-By` header
  (`header_remove()`): the demo runs on PHP's built-in server, which would otherwise send it (T13).
  Tests: `/login` and `/watchlist` carry every header; the CSP nonce matches the nonce on the page's script
  tags; there's no `X-Powered-By`.
  Check: `composer qa`.
  Commit: `feat(security): add the security headers and CSP`
  Done: `composer qa` green, 166 tests; `tests/Feature/Security/SecurityHeadersTest.php` (6) checks every header on `/login` and `/watchlist`, the nonce on every executable script tag, no `X-Powered-By`, no font link, the Vite origin only with a hot file (T4, T13, T17). After the AI review the middleware is **global**, not the `web` group (human decision): `docs/security.md` says "on every web response", and the group missed redirects from auth and throttle, 429s, 404s and `/up` (`cbc82aa`).

- [x] **B2 Rate limits.** The limiters exist since Phase 2; wire up the rest:
    - Registration: if `validation.md` V12 says Fortify doesn't throttle it, apply the `registration` limiter
      in `CreateNewUser` (a validation error when it's hit).
    - In `bootstrap/app.php`: a `ThrottleRequestsException` on an Inertia **write** comes back as a redirect to
      the page with a `rateLimitedFor` flash (seconds), as `validation.md` V17 decides. Reads keep the default
      429; polling stays well under their limit.

  Tests: the 6th failed login in a minute gets 429; the 4th registration in an hour fails; the 11th write in a
  minute redirects with the flash; the 61st read gets 429.
  Check: `composer qa`.
  Commit: `feat(security): rate-limit registration and the watchlist`
  Done: `composer qa` green, 171 tests; `tests/Feature/Security/RateLimitTest.php` (5): 6th failed login 429, 4th registration a validation error, 11th Inertia write redirects with `rateLimitedFor` 60, a non-Inertia write and the 61st read keep 429 (T10, T12).

- [x] **B3 Add pasted domains.**
    - `AddDomainsRequest`: `paste` required, a string, at most `pasteCharacters`. Its `after()` hook parses once
      with `DomainListParser` and adds an error to `paste` if `entryCount` exceeds `perPaste` or the list would
      exceed `perUser`. `parsedList()` returns the result.
    - `AddDomainsToWatchlist`, in one transaction: create the new names through `$user->watchedDomains()`,
      count the ones already listed, set `check_queued_at`, and dispatch `CheckWatchedDomain` per row with
      `afterCommit()`. It returns the summary from the UI contract, with `rejectedInput` being the rejected
      entries, one per line.
    - `WatchlistController::store`: flash the summary, redirect to `watchlist.index`.

  Tests (`Queue::fake`): a mixed paste creates the right rows, queues one job each, and flashes the right
  summary; 5,001 characters, 51 entries or a list going over 200 add nothing; `user_id` and result fields in
  the payload change nothing (T2); guests are redirected to login.
  Check: `composer qa`.
  Commit: `feat(watchlist): add pasted domains and queue their checks`
  Done: `composer qa` green, 181 tests; `tests/Feature/Watchlist/AddDomainsTest.php` (10): mixed paste rows, 2 jobs with `afterCommit`, exact summary; 5,001 characters (also 422 as JSON), 51 entries and 201 domains add nothing (T9); smuggled `user_id` and result fields change nothing (T2); guests go to login.

- [x] **B4 Remove selected domains.** `SelectedDomainsRequest`: `ids` required, 1–200 distinct integers.
  `WatchlistController::destroy`: delete through `$user->watchedDomains()->whereKey($ids)`; log the user id,
  the action and the count; flash `removed`.
  Tests: removes your own rows; **user B's request with user A's ids removes nothing and A's rows still exist
  (T1)**; invalid `ids` give 422.
  Check: `composer qa`.
  Commit: `feat(watchlist): remove selected domains`
  Done: `composer qa` green, 191 tests; `tests/Feature/Watchlist/RemoveDomainsTest.php` (10): own rows removed with `removed` 2 and the log line (id, action, count); user B with A's ids removes 0 and A's rows remain (T1); missing, empty, non-list, non-integer, duplicate and 201 ids get 422 (T9).

- [x] **B5 Page data.** `WatchlistPresenter`: models → `DomainSnapshot` → `HealthClassifier` →
  `WatchlistEntry` → `ExpiryOrder` → rows exactly as the UI contract's `WatchlistRow`.
  `WatchlistController::index` passes `domains`, `summary`, `removed` (from the session) and `limits`.
  Tests: a user sees only their own rows (T1); every key in the contract is present with the right type;
  `checking` follows `check_queued_at`; the page runs the same number of queries with 1 row as with 200
  (no N+1).
  Check: `composer qa`.
  Commit: `feat(watchlist): serve the watchlist page data`
  Done: `composer qa` green, 198 tests; `tests/Feature/Watchlist/WatchlistPageTest.php` (7): only your own rows (T1); every contract key typed, dates ISO 8601 `Z`; flashes and config limits passed; `checking` follows `check_queued_at`; a reload of `domains` alone; the same query count for 1 and 200 rows.

- [x] **B6 The page**, built to **A2**: the layouts, every screen state S0–S9, the badges, the copy deck word
  for word, the interaction details and the accessibility checklist, using the components A2 lists. It follows
  the page state machine (D8 in A3) and the UI contract in `a1-requirements.md`, with every `data-testid`:
  the paste form (with `paste-error`, and `rejectedInput` put back in the box); the summary, with invalid
  entries as plain text; the rate-limit message from the flash; the table with badges, days left, last
  confirmed and a "Checking…" indicator; `usePoll` every 2 s, started while any row is checking and stopped
  otherwise; checkboxes, select all, and Remove selected with a confirmation dialog; the empty state; a nav item;
  `config/fortify.php` home set to `/watchlist`.
  Check: `composer qa`; **[you]** with `composer dev` running: paste a mixed list and check the summary; paste
  `<img src=x onerror=alert(1)>.com` and see it as text, with no alert; remove two rows; no CSP errors in the
  console; look at 375 px and 1280 px wide; tick through A2's accessibility checklist.
  Commit: `feat(watchlist): add the watchlist page`
  Done: `composer qa` green, 202 tests (`HomePathTest`: login lands on `/watchlist`); the human checked the page: ok. Ownership exception, approved by the human: the six `route('dashboard', ...)` assertions in `tests/Feature/Auth/{Authentication,Registration,EmailVerification,VerificationNotification}Test.php` now expect `watchlist.index`, for the new home path. Human-accepted additions to the copy deck: the registration-limit message, the "Last confirmed" column header, a fixed number of seconds (no countdown) in the rate-limit message, and the relative times ("just now", "N min ago", "today", "1 day"). `SecurityHeadersTest` now ignores a running Vite dev server.

- [x] **B6b Redesign** (added after the first page review; the human approved the amended A2 in `d70beef`):
  light only (the kit's Appearance setting and dark mode removed), the new tokens, logo and SVG favicon; adding
  moved into a right-side sheet (A2 "The add sheet", A3 D8 `AddSheet`, A1's new test ids); the landing page.
  Check: `composer qa`; **[you]** the real page against A2 and the approved mockup.
  Commits: `feat(ui): make the app light-only with the new tokens and logo`,
  `feat(watchlist): move adding into a side sheet`, `feat(ui): add the Domain Watchlist landing page`
  Done: `composer qa` green after each commit, 209 tests at the end; `LightOnlyTest` (the Appearance page gives
  404; light only; the SVG favicon alone), `LandingPageTest` (3), `SecurityHeadersTest` still green with no inline
  theme script. The sheet's behaviour has no PHP test (no frontend runner): the end-to-end specs prove it; every
  A1 test id is on its element. Ownership extension approved by the human for B6b: `app.css`, the logo, favicon
  and binary icons, `welcome.tsx` and `welcome-backdrop.tsx`, the dark-mode and Appearance files, `sonner.tsx`,
  the settings layout, `app.blade.php`, `routes/settings.php` and `EmailVerificationTest.php`.
  `hooks/use-appearance.tsx` stays for now: the kit's `two-factor-setup-modal.tsx`, not in the list, still
  imports it (see Open questions).

- [x] **B7 Seeders.** `DemoSeeder`: the two demo users and their domains from `a1-requirements.md`, verified,
  idempotent, each new row queued. `E2eSeeder`: `e2e-1@example.com` … `e2e-12@example.com`, verified, no
  domains. `DatabaseSeeder` calls `DemoSeeder`.
  Check: `php artisan migrate:fresh --seed` runs twice without errors or duplicates.
  Commit: `feat(watchlist): seed the demo and end-to-end users`
  Done: `DemoSeeder` adds A1's domains through `AddDomainsToWatchlist`, so only new rows are added and queued; `DatabaseSeeder` calls it; `DemoSeederTest` (2); `composer qa` green, 204 tests. `E2eSeeder` moved to `main` as a contract (`3eb9802`, human decision), so it isn't built here. Deviation: the plan's `migrate:fresh --seed` twice is denied by the human's global settings; the human chose this equivalent, which also proves a second run against existing data adds nothing: on a new scratch SQLite file, `migrate --seed` gave 2 verified users (demo, other), 10 rows all with `check_queued_at`, 10 jobs; `db:seed` again on the same file left 2 users, 10 distinct rows, 10 jobs. The scratch file was deleted; the dev database was untouched.

- [x] **B8 Gate.** `composer qa` green. Run the **AI review** (see "How the build is checked" in
  `README.md`) and fix what it confirms. Fill in `Finished:`, write the **Review brief** below, and add a
  Handover entry: "ready to merge", plus the test count. Commit: `docs(plan): hand over phase 3B at step B8`
  Done: `composer qa` green, 217 tests; the AI review ran in a fresh session (12 findings, none high): 11 fixed in their own commits, 1 process item ticked here, 7 rejected with reasons (Review brief).

**Optional, only if ahead:** Should 4 (the registrar column; the parser already provides it), then Should 5
(sortable column headers). One commit each.

## Review brief

Written at the gate, for the human who reviews this track before it's merged.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|
| `app/Http/Middleware/SecurityHeaders.php` | Sets the CSP with a per-request nonce and the other headers; allows Vite's origin only while its hot file exists | `docs/security.md` "Response headers"; T4, T17 | `SecurityHeadersTest` (7) |
| `bootstrap/app.php` | Registers the headers globally; turns a throttled Inertia watchlist write into a redirect with `rateLimitedFor`; drops the appearance cookie and middleware | A1 rate limits (V17); T10, T13, T17 | `SecurityHeadersTest` "…auth and throttle middleware answer, and on a 404"; `RateLimitTest` 11th write |
| `app/Providers/AppServiceProvider.php` | `header_remove('X-Powered-By')` at boot | T13 | E12 (real server); checked by hand on `php artisan serve`: no `X-Powered-By` on `/up`, a 404, `/login`. The feature test's `assertHeaderMissing` can't fail in-process |
| `app/Actions/Fortify/CreateNewUser.php` | Applies the `registration` limiter (3 an hour per IP) as a validation error | A1 rate limits; V12; T12 | `RateLimitTest` 4th registration; singular/plural minutes |
| `app/Http/Requests/AddDomainsRequest.php` | Caps the paste at 5,000 characters before parsing, parses once, rejects over 50 entries or over 200 on the list | A1 "Pasted lists"; T9 | `AddDomainsTest` 5,001 characters (also 422), 51 entries, 201 domains, exactly 200 |
| `app/Actions/AddDomainsToWatchlist.php` | In one transaction: inserts through the user's relation, a duplicate counted as already listed, the cap re-checked under a user lock, one job per new row after commit | A1 "Pasted lists", "Background checks"; D3 → Queued; T2, T9 | `AddDomainsTest` mixed paste (rows, 2 jobs `afterCommit`, summary), the cap re-check, the unique-index path |
| `app/Http/Requests/SelectedDomainsRequest.php` | `ids`: 1–200 distinct integers, per-item rules only once the list is within 200 | A1 "Bulk actions"; T9 | `RemoveDomainsTest` 422 dataset; exactly 200 |
| `app/Http/Controllers/WatchlistController.php` | `index` (page data, flashes kept through polls), `store`, `destroy` scoped to `$user->watchedDomains()`, the log line | A1 UI contract; D8; T1, T18 (log) | `WatchlistPageTest`, `AddDomainsTest`, `RemoveDomainsTest` (user B can't remove A's rows); the poll-between-write-and-redirect test |
| `app/Http/Presenters/WatchlistPresenter.php` | Models → `DomainSnapshot` → `HealthClassifier` → `WatchlistEntry` → `ExpiryOrder` → `WatchlistRow` | A1 UI contract; `last_http_status` decision | `WatchlistPageTest` keys and types, `checking`, same queries for 1 and 200 rows |
| `config/fortify.php` | Home is `/watchlist` | A2 "Information architecture" | `HomePathTest` |
| `database/seeders/DemoSeeder.php`, `DatabaseSeeder.php` | The two demo users and A1's domains through the add action, idempotent | A1 "Demo data" | `DemoSeederTest` (2); the scratch-database check twice (B7) |
| `resources/views/app.blade.php`, `resources/css/app.css` | Light only (no theme script, `color-scheme: light`), A2's tokens and system fonts, unlayered overrides for the kit's scrim, ✕ buttons and reduced motion | A2 "Visual"; T4 (no inline script without the nonce) | `LightOnlyTest`; `SecurityHeadersTest`; Chromium measurements (scrim `rgba(16,24,40,.4)`, ✕ 40 × 40 at 14/16 px, radius 8, no animation under reduced motion) |
| `resources/js/app.tsx`, `components/ui/sonner.tsx`, `layouts/settings/layout.tsx`, `routes/settings.php`, `components/two-factor-setup-modal.tsx`; deleted `HandleAppearance.php`, `use-appearance.tsx`, `appearance-tabs.tsx`, `pages/settings/appearance.tsx` | The Appearance setting and every dark-mode switch removed | A2 "Information architecture", "Visual" | `LightOnlyTest` (404, light only, no `useAppearance` in the sources) |
| `public/favicon.svg` (and the deleted `.ico`, `.png`), `components/app-logo-icon.tsx`, `components/app-logo.tsx`, `components/app-sidebar.tsx` | The countdown-ring mark, its tile, and Watchlist as the only nav item | A2 "Logo", "Navigation" | `LightOnlyTest` (the SVG favicon alone); the human's look |
| `pages/welcome.tsx`, `components/welcome-backdrop.tsx` | The landing page and its fixed calendar-strip backdrop | A2 "Landing page" | `LandingPageTest` (2 real, 1 reads the source: the words and links) |
| `pages/watchlist/index.tsx`, `components/watchlist/watchlist-header.tsx`, `watchlist-body.tsx` | The page: header with count and `open-add-sheet`, messages, the card with toolbar and rows | A2 "Layout", S0–S9; D8 | No frontend runner: the end-to-end specs; the human's look ("redesign ok") |
| `components/watchlist/add-domains-sheet.tsx`, `add-domains-form.tsx` | The add sheet: form state kept across close, its own summary and rate limit, focus rules | A2 "The add sheet", S1, S2, S8, S10; D8 `AddSheet` | End-to-end specs; Chromium run: focus back in the box, the sheet's live region, no remove rate limit in the sheet |
| `components/watchlist/use-watchlist-state.ts` | Polling while any row checks, the clock, the selection, the removal, the sheet's open state and focus | A1 "Live updates"; D8 Polling, Selection, Removing (ticks kept on a rate limit) | End-to-end specs; Chromium run: ticks kept and dialog closed on a rate-limited remove |
| `components/watchlist/messages.tsx` | Summary, removed, rate-limit and empty-state messages, and the always-mounted live regions | A2 copy deck, S0, S2, S7, S8; accessibility checklist | End-to-end specs; Chromium run: page live region "Added 1." |
| `components/watchlist/status-badge.tsx`, `row-parts.tsx`, `watchlist-table.tsx`, `watchlist-cards.tsx`, `watchlist-toolbar.tsx`, `remove-dialog.tsx`, `copy.ts`, `use-watchlist-media.ts` | Badges, rows (table on desktop, cards below 640 px, so each test id appears once), toolbar, confirmation, plurals and relative times | A2 "Status badges", S3–S7, S9; copy deck | `CopyDeckTest` (enum labels); end-to-end specs; the human's look |
| `tests/Feature/Auth/*` (four files) | Expect `watchlist.index` after login, register and verify (human-approved ownership exception) | A2 home path | themselves |

The human checked the page twice: B6 ("ok") and the redesign ("redesign ok"). Human-accepted additions to the copy
deck: the registration-limit message, "Last confirmed" as the column header, a fixed number of seconds in the
rate-limit message, and the relative times ("just now", "N min ago", "today", "1 day").

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected. `/security-review` couldn't run (it needs `origin/HEAD`), so the reviewer applied its method by hand.

| # | Finding | Fix | Test or check (fails without the fix?) |
|---|---|---|---|
| 1 | Medium, T13/T17: headers missing on auth/throttle redirects, 429s, 404s and `/up`; `X-Powered-By` on 404s and `/up` | `cbc82aa` global middleware; `header_remove` at boot | `SecurityHeadersTest` new test (failed before); real server checked by hand. T13's proof is E12 |
| 2 | Medium: the `[data-slot]` overrides sat in `@layer components` and lost to the kit's utilities | `7115f00` unlayered | Chromium against the built CSS: scrim, ✕ and `animation-name: none` under reduced motion now as A2 says |
| 3 | Medium-low: focus not back in the box when an add keeps the sheet open | `51f8c23` | Chromium on the real app: focus on `paste-input` |
| 4 | Low-medium: a poll between a write and its redirect used up the flash | `6792d24`, server side: a partial reload keeps the flashes it doesn't return. Chosen over pausing polls in the client because it's one tested place and also covers a second tab's poll | `WatchlistPageTest` dataset (summary, removed): failed before |
| 5 | Low: a rate-limited remove cleared the ticks | `15bb672`, per D8's new transition | Chromium on the real app: ticks kept, dialog closed, message above the card |
| 6 | Low: the sheet showed a remove's stale rate limit | `efe353b`, the sheet keeps its own add's rate limit, cleared on open | Chromium on the real app: none in the sheet; back above the card after closing |
| 7 | Low: the live regions were mounted with their text inside | `48938e7`, always-mounted polite regions on the page and in the sheet | Chromium on the real app: the regions carry the words; the visible alerts have `role="none"` |
| 8 | Low, T9/T10: the cap and the duplicate check could race | `3ced6c9` | `AddDomainsTest`: the cap re-check (failed before); the unique-index path (passes either way: one in-memory SQLite connection can't stage the race). SQLite has one writer, so a second paste fails with "database is locked" and is retried (3 attempts), then sees the first one's rows; the user-row lock does the same on MySQL/PostgreSQL |
| 9 | Low: the remove dialog's ✕ 16 px, buttons 36 px on phones | `d08b094` | Chromium: ✕ 40 × 40; buttons 44 px at 375, 40 px at 1280 |
| 10 | Low: functions over 50 lines; no `AddDomainsForm` | `1b7d117`, behaviour unchanged | `composer qa`; the Chromium runs after it |
| 11 | Low: "Try again in 1 minutes." | `3aba4cb` | `RateLimitTest` 1 and 2 minutes (failed before) |
| 12 | Process: B1 not ticked | ticked in this commit | — |

Rejected, with the reviewer's reasons: the sheet's summary persisting after reopen (A2 says it stays until the
next add); `rateLimitedFor === null` hiding the summary (they're never both set); frozen seconds (human-accepted);
`dark:` classes in kit files (A2 keeps them inert); a rate-limited DELETE looping on a 302 (Inertia turns it into
a 303); three queries per paste and the invalid count taken from `rejectedInput` (not defects).

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

1. `app/Actions/AddDomainsToWatchlist.php:24` and `:63`: the concurrency guarantees rest on SQLite's single
   writer plus 3 transaction attempts, and on a user-row lock elsewhere. No test can stage two connections on the
   in-memory test database, so the race itself is untested.
2. `app/Http/Controllers/WatchlistController.php:64`: finding 4 fixed on the server (`session()->keep()` on
   partial reloads) instead of the suggested client pause. It assumes every poll is a partial reload that
   doesn't ask for the flashed props.
3. `resources/js/components/watchlist/use-watchlist-state.ts:13–29`: `usePoll` started and stopped from an effect
   (if `start`/`stop` aren't stable, the timer restarts on each render but still fires every 2 s), and the "All
   checks finished." flag set during render. Proven only by the end-to-end specs.

## Open questions

- **`hooks/use-appearance.tsx` can't be deleted yet (B6b).** *Answered by the human:* the approved removal of
  dark mode covers `components/two-factor-setup-modal.tsx`. Done in
  `fix(ui): drop the last dark-mode switch from the two-factor setup`: the hook, its import and the QR code's
  `filter` style are gone (the `<img>` and its `data:` URL stay); `LightOnlyTest` checks no source uses it.

- **B7's check can't be run by this session.** *Answered by the human:* `migrate:fresh` stays denied; the check
  ran on a scratch SQLite file instead (`migrate --seed`, then `db:seed` again). Done in B7's commit.

**For Phase 4 (integration notes, not this track's to fix):**

- E12 should also check a 404 and `/up` for the headers and for no `X-Powered-By` (the feature test can't see
  PHP's own header).
- The narration and D9's `%% source x_cancel` name `components/watchlist/RemoveDialog.tsx`; the file is
  `remove-dialog.tsx`. Correct the narration, not the code.
- Two open tabs while checks run make 60 reads a minute and hit the read limit.
- `vite.config.ts` still fetches Instrument Sans from a third party at build time (nothing loads it at run time).
- `composer qa` fails in a checkout where `composer dev` is running (`public/hot` makes Inertia render through
  Vite); a `useHotFile` line in `tests/TestCase.php` would fix it.

## Handover

- **2026-11-15 14:45. Ready to merge.** Last step: B8. `composer qa` green, 217 tests, 918 assertions. The AI
  review's 11 fixes are committed (`cbc82aa` … `48938e7`); the Review brief above lists them, the rejections and
  three places to open first. Integration notes for Phase 4 are under Open questions.

- **2026-11-15 13:42.** (Superseded: B7 was committed in `c3c8380`.) Last step done: B6 (`c0a6b6a`). Next: B7's
  check (see Open questions), then commit B7 with its message; then the redesign step the orchestrator will hand over (amended A2), and only after it the B8 gate
  and AI review. Surprises: while `composer dev` runs, `public/hot` makes Inertia render through the Vite dev
  server, so every page-rendering test hits `preventStrayRequests` and `composer qa` fails in that checkout (a
  one-line `useHotFile` in `tests/TestCase.php` would fix it; not this track's file). The kit has no `Textarea`,
  `Table` or `AlertDialog` component, so the page uses native markup and the kit's `Dialog`.
