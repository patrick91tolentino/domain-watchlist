# Phase 3A: Core track

Registry lookups, the health and ordering rules, and the queued job. Pure logic first, then the I/O around it.

Owner: the **core** session, in worktree `../dw-core`, branch `phase3/core`. Time box: **50 minutes**, the last 8 for the AI
review.
Started: 2026-11-15 12:53
Finished:

**Exit gate:** `composer qa` green in this worktree; steps A1–A6 committed; the AI review done; the Review brief
written.

## Files this track owns

Create or edit only these, plus this phase file (its checkboxes, `Done:` notes, times, Review brief, Open questions and Handover). For anything else, stop and ask.

- `app/Rdap/RdapBootstrap.php`, `app/Rdap/RdapClient.php`, `app/Rdap/RdapDomainParser.php`,
  `app/Rdap/UnexpectedRdapResponse.php`
- `app/Watchlist/HealthClassifier.php`, `app/Watchlist/ExpiryOrder.php` (stubs from Phase 2)
- `app/Jobs/CheckWatchedDomain.php` (stub from Phase 2)
- `app/Console/Commands/LookupDomain.php` (optional step only)
- `tests/Unit/Rdap/**`, `tests/Unit/Watchlist/HealthClassifierTest.php`, `tests/Unit/Watchlist/ExpiryOrderTest.php`,
  `tests/Feature/Jobs/**`, `tests/Feature/Rdap/**`, `tests/Arch/PurityTest.php`, `tests/fixtures/rdap/edited/**`

Read-only for this track: everything Phase 2 froze, including the real fixtures in `tests/fixtures/rdap/`.

## Steps

- [x] **A0 Prepare the worktree** (no commit): `cp ../domain-watchlist/.env .env`, `composer install`,
  `npm ci`, `touch database/database.sqlite`, `php artisan migrate`. Check: `composer qa` green.
  Done: `composer qa` green, 160 tests.

- [x] **A1 Parse and sanitise RDAP responses.** `RdapDomainParser::parse(array $json, DomainName $requested):
  DomainRecord`, throwing `UnexpectedRdapResponse`, following "Parsing" in `a1-requirements.md`. Create edited
  copies of the real fixtures in `tests/fixtures/rdap/edited/`, changing only the field under test: wrong name,
  not a domain object, unparsable date, no expiration event, junk statuses (not strings, too long, more than 20),
  a registrar name with `<script>` and control characters.
  Check: tests for each fixture, real and edited; `composer qa`.
  Commit: `feat(rdap): parse and sanitise RDAP domain responses`
  Done: 18 parser tests (2 real fixtures, 7 edited, plus in-test date and status cases); statuses are lowercased with
  ASCII-only `strtolower` before the filter (`CLIENT HOLD` kept, the Kelvin-sign `Keep` dropped); Cc and Cf stripped
  (U+202E test); `composer qa` green, 180 tests.

- [x] **A2 Classify health.** `HealthClassifier::classify()`, following "Health" in `a1-requirements.md`. Tests use
  a fixed "today": 31, 30, 0 and −1 days left; `redemption period` with a 2099 date; `pending delete`; no expiry
  date; failed; never checked; not registered.
  Check: `composer qa`.
  Commit: `feat(watchlist): classify domain health`
  Done: 18 tests (31/30/0/−1 days, UTC midnight, redemption and pending delete with 2099, no date, failed with the
  `{code}` filled, never checked, not registered, the threshold from config via the container); `composer qa` green, 198 tests.

- [x] **A3 Order by expiry.** `ExpiryOrder::sort()`, following "Sorting" in `a1-requirements.md`, with a test for each
  rule and for ties.
  Check: `composer qa`.
  Commit: `feat(watchlist): order domains by expiry`
  Done: 5 tests (redemption first, by date, undated then not registered, ties by name in every group, empty);
  `composer qa` green, 203 tests.

- [x] **A4 Look up domains.** `RdapBootstrap` and `RdapClient`, following "Lookup" in `a1-requirements.md`:
    - The bootstrap validates the file's shape and caches it for 24 hours (a failed load isn't cached). It
      takes a URL only if it's `https`, has no user info or port, and its host is in `rdap_hosts`.
    - **T19:** `RdapBootstrap` uses the `RDAP_*` overrides only when `app()->environment(['local', 'testing',
      'e2e'])` is true. Nothing else reads them. With `RDAP_ALLOW_HTTP`, a URL may also be plain `http` and
      carry a port (the fake registry is on `127.0.0.1:8099`); without it, both are still refused.
    - The client: `Accept: application/rdap+json`, a 3 s connect and 5 s total timeout, `withoutRedirecting()`,
      the body capped at 256 KB (check `Content-Length` first, then the actual length), and failures mapped to
      `LookupFailure` exactly as in the table.

  Tests: the URL-selection dataset (`http://`, `https://user@host/`, `https://host:8443/`, an unlisted host,
  `http://169.254.169.254/`); a bad file shape; `Http::fake` for 200, 404, 429, 500, 302, a connection error,
  an oversized body and invalid JSON; **T19:** with the environment set to `production` and every override set,
  the bootstrap still requests `data.iana.org` and refuses a non-allow-listed host.
  Check: `composer qa`.
  Commit: `feat(rdap): look up domains through an allow-listed bootstrap`
  Done: 25 bootstrap tests (real IANA file, cache and no cache on failure, 7 bad shapes, 8 refused URLs, T19 in
  production) and 17 client tests (200, 404, 429, 500, 503, 204, 302 not followed, connection error, invalid JSON,
  wrong name, Content-Length and actual size over 256 KB, exactly 256 KB); removing `withoutRedirecting()` fails the
  302 test; `composer qa` green, 245 tests.

- [x] **A5 The queued job.** Fill in `CheckWatchedDomain`, following "Background checks" in `a1-requirements.md`:
  reload the row (exit quietly if it's gone); look it up; record the outcome with `forceFill()` as the data model
  describes; always clear `check_queued_at`; `middleware()` returns `RateLimited('rdap')`; `retryUntil()` from
  config instead of `$tries`; a 30 s `$timeout`; `failed()` records `CheckDidNotFinish` and clears
  `check_queued_at`.
  Tests: each outcome through `handle()` with `Http::fake`; the last good data kept after a failure; a removed
  row is a no-op; `failed()`; `serialize($job)` contains only the row id (T18); `uniqueId()` is the row id;
  with the limiter at 1 per minute, a second job is released (`withFakeQueueInteractions()` and
  `assertReleased()`).
  Check: `composer qa`.
  Commit: `feat(watchlist): check domains in a queued job`
  Done: 12 tests through `handle()` with `Http::fake` (registered, not registered, failed keeping the last good data,
  `last_http_status` kept only for a registry error, removed row, `failed()`, payload holds only the id, unique per row,
  released at 1 per minute, `retryUntil`/`$timeout` from config with `$maxExceptions = 1` and `$failOnTimeout`, V9);
  `composer qa` green, 257 tests.

- [x] **A6 Keep the logic pure.** `tests/Arch/PurityTest.php`: `App\Watchlist` and
  `App\Rdap\RdapDomainParser` use no facades, nothing from `Illuminate\Http` and nothing from
  `Illuminate\Database`.
  And `App\Http` uses neither `App\Rdap\RdapClient` nor the `Http` facade, so the web app never waits on a
  registry (D1).
  Check: `composer qa`.
  Commit: `test(arch): keep the domain logic pure`
  Done: 3 arch tests (the container helpers banned too; `App\Http` also can't use `RdapBootstrap` or `Illuminate\Http\Client`);
  a `config()` call or a `Cache` facade put into `HealthClassifier` fails the purity test; `composer qa` green, 260 tests.

- [ ] **A7 Gate.** `composer qa` green. Run the **AI review** (see "How the build is checked" in
  `README.md`) and fix what it confirms. Fill in `Finished:`, write the **Review brief** below, and add a
  Handover entry: "ready to merge", plus the test count. Commit: `docs(plan): hand over phase 3A at step A7`

**Optional, only if ahead** (Should 2): `php artisan watchlist:lookup <domain>` prints one lookup and its health,
without the queue. Commit: `feat(watchlist): add a lookup command for manual checks`

## Review brief

Written at the gate, for the human who reviews this track before it's merged.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected:

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

## Open questions

- **A1: `UnexpectedRdapResponse` breaks the Laravel arch preset.** **Answered by the human:** the exception is
  added to the preset's `ignoring` list, on `main` in `88b177e`.
- **A2: where `HealthClassifier` gets the 30-day threshold.** **Answered by the human:**
  `__construct(#[Config('watchlist.expiring_soon_days')] private int $expiringSoonDays)`; 3B resolves it from the
  container, never with `new`.
- **Registrar names with Unicode format characters (e.g. U+202E).** **Answered by the human:** an extension of
  T4/T11, on `main` in `fe449cf`; the parser strips Cf as well as Cc.
- **Blocker: this session can't pull `main`.** `git merge main --no-edit` was refused by the permission settings.
  **Answered by the human:** the merge was allowed, and `main` was merged into this branch.

## Handover

- **2026-11-15 13:06.** Last step: A0 (`composer qa` green, 160 tests). Next: A1, written and **uncommitted** in
  the worktree: `app/Rdap/RdapDomainParser.php`, `app/Rdap/UnexpectedRdapResponse.php`,
  `tests/Unit/Rdap/RdapDomainParserTest.php` (18 tests, passing), 7 fixtures in `tests/fixtures/rdap/edited/`.
  The parser already follows the human's answers: Cf stripped, a missing `eventDate` gives null, statuses
  lowercased with ASCII rules before the filter. Once `main` is merged, run `composer qa`, tick A1 and commit
  it. Surprise: the Laravel arch preset bans exceptions outside `App\Exceptions`. Open question: the merge.
