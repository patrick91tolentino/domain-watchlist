# Phase 3B: Web track

Security headers, rate limits, the HTTP endpoints, the page and the seeders.

Owner: the **web** session, in worktree `../dw-web`, branch `phase3/web`. Time box: **50 minutes**, the last 8 for the AI
review.
Started: 2026-11-15 12:53
Finished:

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

- [ ] **B1 Security headers.** `SecurityHeaders` sets every header in `docs/security.md`, with a CSP nonce from
  `Vite::useCspNonce()`. Allow the Vite dev origin only while Vite's hot file exists. Give the kit's inline
  script in `app.blade.php` the nonce. Remove the external font link and use the system font stack. Register
  the middleware for the `web` group in `bootstrap/app.php`. Remove PHP's own `X-Powered-By` header
  (`header_remove()`): the demo runs on PHP's built-in server, which would otherwise send it (T13).
  Tests: `/login` and `/watchlist` carry every header; the CSP nonce matches the nonce on the page's script
  tags; there's no `X-Powered-By`.
  Check: `composer qa`.
  Commit: `feat(security): add the security headers and CSP`
  Done: `composer qa` green, 166 tests; `tests/Feature/Security/SecurityHeadersTest.php` (6) checks every header on `/login` and `/watchlist`, the nonce on every executable script tag, no `X-Powered-By`, no font link, the Vite origin only with a hot file (T4, T13, T17).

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

- [ ] **B8 Gate.** `composer qa` green. Run the **AI review** (see "How the build is checked" in
  `README.md`) and fix what it confirms. Fill in `Finished:`, write the **Review brief** below, and add a
  Handover entry: "ready to merge", plus the test count. Commit: `docs(plan): hand over phase 3B at step B8`

**Optional, only if ahead:** Should 4 (the registrar column; the parser already provides it), then Should 5
(sortable column headers). One commit each.

## Review brief

Written at the gate, for the human who reviews this track before it's merged.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected:

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

## Open questions

- **`hooks/use-appearance.tsx` can't be deleted yet (B6b).** The kit's `components/two-factor-setup-modal.tsx`
  imports it to invert the 2FA QR code when the system theme is dark; that file isn't in B6b's list. Needed:
  in it, remove the `useAppearance` import, the `const { resolvedAppearance } = useAppearance();` line and the
  `style={{ filter: ... }}` on the QR `<img>`; then delete `hooks/use-appearance.tsx`. Until then, on a system
  set to dark, the QR code shows inverted on the light page.

- **B7's check can't be run by this session.** `php artisan migrate:fresh --seed --force` was refused by the
  permission settings (as in Phase 2). B7's code is written and uncommitted: `database/seeders/DemoSeeder.php`,
  `database/seeders/DatabaseSeeder.php` (calls `DemoSeeder` only; the kit's `test@example.com` is gone),
  `tests/Feature/Watchlist/DemoSeederTest.php` (2 tests: users, domains and 10 queued checks; a second run adds
  and queues nothing). `composer qa` is green with it (204 tests). Needed: someone allowed to run, in this
  worktree, `php artisan migrate:fresh --seed --force` twice, then check 2 users, 10 rows, 10 with
  `check_queued_at`, 10 jobs. Or permission for this session to run it.

## Handover

- **2026-11-15 13:42.** Last step done: B6 (`c0a6b6a`). Next: B7's check (see Open questions), then commit B7 with
  its message; then the redesign step the orchestrator will hand over (amended A2), and only after it the B8 gate
  and AI review. Surprises: while `composer dev` runs, `public/hot` makes Inertia render through the Vite dev
  server, so every page-rendering test hits `preventStrayRequests` and `composer qa` fails in that checkout (a
  one-line `useHotFile` in `tests/TestCase.php` would fix it; not this track's file). The kit has no `Textarea`,
  `Table` or `AlertDialog` component, so the page uses native markup and the kit's `Dialog`.
