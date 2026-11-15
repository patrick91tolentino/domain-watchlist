# Phase 3A: Core track

Registry lookups, the health and ordering rules, and the queued job. Pure logic first, then the I/O around it.

Owner: the **core** session, in worktree `../dw-core`, branch `phase3/core`. Time box: **50 minutes**, the last 8 for the AI
review.
Started: 2026-11-15 12:53
Finished: 2026-11-15 13:48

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

- [x] **A7 Gate.** `composer qa` green. Run the **AI review** (see "How the build is checked" in
  `README.md`) and fix what it confirms. Fill in `Finished:`, write the **Review brief** below, and add a
  Handover entry: "ready to merge", plus the test count. Commit: `docs(plan): hand over phase 3A at step A7`
  Done: `composer qa` green, 267 tests; AI review done in a fresh session, 4 findings fixed with tests (`44224ed`,
  `83ebbf0`, `3fbb46b` + `30dc30d`, `ef20096`), 8 rejected with reasons; Review brief below.

**Optional, only if ahead** (Should 2): `php artisan watchlist:lookup <domain>` prints one lookup and its health,
without the queue. Commit: `feat(watchlist): add a lookup command for manual checks`

## Review brief

Written at the gate, for the human who reviews this track before it's merged.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|
| `app/Rdap/RdapDomainParser.php` | Decoded RDAP JSON → sanitised `DomainRecord`, or `UnexpectedRdapResponse` | A1 "Parsing"; D6 "Domain object, same name, valid dates?"; T4, T11 | `RdapDomainParserTest`: the two real-fixture tests; "refuses an answer it must not trust (T11)"; "refuses a date that is present but not strict RFC 3339 (T11)"; both "keeps a missing expiry date as null" tests; "lowercases statuses with ASCII rules before filtering them (T8, T11)"; "keeps only lower-case statuses of letters and spaces, at most 20 (T11)"; "strips control and format characters, U+202E included … (T4, T11)"; "caps the registrar name at 120 characters (T11)" |
| `app/Rdap/UnexpectedRdapResponse.php` | The parser's refusal; its message is for developers and is never shown or stored | A1 "Parsing"; D6 "Unknown: unexpected answer" | "refuses an answer it must not trust (T11)" (thrown); `RdapClientTest` "maps each failure to a fixed LookupFailure (T13)", case "an answer for another name" (mapped to `UnexpectedResponse`) |
| `app/Rdap/RdapBootstrap.php` | Extension → RDAP base URL from IANA's file: shape check, cached (not after a failed load), first URL that is `https`, without user info or port, on an allow-listed host; the `RDAP_*` overrides only in `local`, `testing`, `e2e` | A1 "Lookup" 1–2; D6 "Bootstrap file loaded and well formed?", "URL is https, no user or port, host on the allow-list?"; T6, T19 | `RdapBootstrapTest`: "finds the RDAP base URL for each extension in the real IANA file"; "caches the file, so a second lookup makes no request" (asserts the cache hit, **not** the 24-hour lifetime); "does not cache a failed load"; "treats a file of the wrong shape as unavailable, and does not cache it" (7 shapes); "refuses a URL that is not https on an allow-listed host with no user or port (T6)" (8 URLs); "takes the first URL that passes …"; "uses the end-to-end overrides outside production"; "still refuses plain http and a port outside production without RDAP_ALLOW_HTTP"; "ignores every override in production … (T19)"; "refuses plain http and a port in production even on an allow-listed host … (T19)" |
| `app/Rdap/RdapClient.php` | `GET {base}domain/{name}` with the RDAP `Accept` header and a User-Agent, no redirects, the body streamed and read to one byte past 256 KB, each answer mapped to a `LookupResult` | A1 "Lookup" 3–4 and its table; D6 every outcome; D3 "Looking up" → Registered / Not registered / Unknown; T6, T11, T13 | `RdapClientTest`: "returns the parsed record for a 200 the parser accepts"; "asks for RDAP JSON with a User-Agent naming the app and its repo"; "reads a 404 with an empty body as not registered (V6)"; "maps each failure to a fixed LookupFailure (T13)" (429, 500, 503, 204, connection error, invalid JSON, not an object, wrong name); "records an error answer cut off mid-body as no answer, without throwing (T13)" (500, 404); "records a 200 cut off mid-body as no answer (T13)"; "does not follow a redirect, and records it as a registry error (T6)"; the three size tests and "stops reading a body with no Content-Length one byte past the cap (T11)"; "takes the cap from config"; "reports no RDAP server when the bootstrap is unavailable …". **No test asserts the 3 s connect and 5 s total timeouts.** |
| `app/Watchlist/HealthClassifier.php` | (snapshot, today) → `HealthReport`, the rules in A1's order; the 30-day threshold from config through `#[Config]` | A1 "Health" 1–5; D7; D3 Registered: OK / Expiring soon / Expired / In redemption, "Registered, no expiry date", Not registered, Unknown, Queued (never checked) → Pending | `HealthClassifierTest`: "classifies by whole UTC days left" (31, 30, 0 twice, −1, −12); "counts days in UTC whatever the timezone of today"; "marks a domain in redemption or pending delete as expired, whatever its date"; "is unknown when the registry publishes no expiry date"; "is pending when the domain was never checked"; "is not registered after a 404"; "is unknown with the failure as the reason, even with earlier good data kept"; "puts the status code into a registry error reason"; "takes the expiring-soon threshold from config when resolved from the container" |
| `app/Watchlist/ExpiryOrder.php` | Sorts the rows: in redemption, by UTC expiry date, then undated (Pending, Unknown), then Not registered; ties by name | A1 "Sorting" 1–4 | `ExpiryOrderTest`: one test per rule; "breaks ties by name" (in redemption, dated, not registered; the undated rows' name order is asserted in "puts undated rows after dated ones, and not registered last"); "treats expiries on the same UTC date as a tie, broken by name"; "returns an empty list unchanged" |
| `app/Jobs/CheckWatchedDomain.php` | Reloads the row by id, looks it up, records the outcome with `forceFill`, always clears `check_queued_at`; `RateLimited('rdap')`, `retryUntil` and `$timeout` from config, `$maxExceptions = 1`, `$failOnTimeout`; `failed()` records `CheckDidNotFinish` | A1 "Background checks" and the data model; D4 Running → Skipped / Recorded, Waiting → Rate limited, Failed → Recorded; D3 Looking up → Registered / Not registered / Unknown, Queued → Unknown, "Queued → removed, the job finds no row"; T10, T18 | `CheckWatchedDomainTest`: "records a registered domain …"; "clears the record when the domain is no longer registered"; "keeps the last good data after a failed lookup, and the status code of a registry error"; "clears an earlier status code on any outcome but a registry error"; "exits quietly when the row was removed"; "records that the check did not finish when the job fails …"; "carries only the row id in its payload (T18)"; "is unique per row … (T10)"; "waits in the queue once the registry lookup limit is reached (T10)"; "retries until a deadline from config … (V9)". That last test asserts the **property values** only (`retryUntil`, no `$tries`, `$timeout`, `$maxExceptions`, `$failOnTimeout`), **not** that a worker fails the job on a crash or timeout: that is for Phase 4's end-to-end run |
| `tests/Arch/PurityTest.php` | `App\Watchlist` and `RdapDomainParser` use no facades, `Illuminate\Http`, `Illuminate\Database` or container helpers; `App\Http` uses neither `RdapClient`, `RdapBootstrap`, the `Http` facade nor `Illuminate\Http\Client` | A1 "Architecture" rules; D1 | Itself. Putting a `config()` call or a `Cache` facade into `HealthClassifier` fails it (checked by hand at A6) |
| `tests/fixtures/rdap/edited/*.json` (7) | Copies of the real answers, each changed only in the field under test (made with `jq`) | A1 "Testing" | Used by `RdapDomainParserTest` and `RdapClientTest` |
| The seven test files above | The tests listed in this table | — | `composer qa`: 267 tests |
| `docs/plan/phase-3a-core.md` | This track's progress, brief, questions and handover | — | — |

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected:

The review ran in a fresh session on `main...phase3/core`. The `security-review` skill couldn't run: it needs
`origin/HEAD`, which this unpushed repo lacks, so the reviewer applied its method by hand. The reviewer also
confirmed by mutation testing that removing each of these fails a test: `withoutRedirecting()`, both size checks,
the user-info and port checks, the `setting()` and `hosts()` production guards, the Cf stripping, the 120 cap, the
status pattern's `D`, the 20-status slice, the `ldhName` and `objectClassName` checks, the date `getLastErrors`
check, ASCII lowercasing, clearing `check_queued_at`, keeping the last good data, and `ShouldBeUnique`/`uniqueId`.

Confirmed and fixed, each with a test that failed before the fix:

1. **Medium, T11: the 256 KB cap applied only after the whole body was in memory** (`RdapClient`). The reviewer
   measured a 328 MB peak on a 300 MB answer with no Content-Length; under `memory_limit=128M` the worker dies and
   the job retries until `retryUntil`. Fixed in `ef20096`: the body is streamed and read to one byte past the cap;
   Content-Length stays as a fast path. Test: "stops reading a body with no Content-Length one byte past the cap
   (T11)" (it pulled all 10,485,760 bytes before the fix), plus "records a 200 cut off mid-body as no answer (T13)"
   for the new read path. Checked by hand against a local server: the real fixture still parses, a 300 MB answer is
   refused at a 28 MB peak under `memory_limit=128M`, and a 302 is still not followed.
2. **Medium, T19: the production test didn't prove "https and no port"**: every URL in it was already refused by
   the allow-list, so removing `$this->overridesAllowed() &&` from `allowsHttp()` left it green. Fixed in
   `44224ed` (test only): "refuses plain http and a port in production even on an allow-listed host, with
   RDAP_ALLOW_HTTP set (T19)" fails with that guard removed and passes with it.
3. **Low–Medium, T13/T18/D4: a cut-off 4xx/5xx answer escaped `lookup()`** as a `RequestException`: the job
   failed as `CheckDidNotFinish`, and the exception message carried part of the RDAP body into the log and
   `failed_jobs`. Fixed in `3fbb46b`: it records `NoAnswer`, as a dropped connection does; the message is never
   used. Test: "records an error answer cut off mid-body as no answer, without throwing (T13)" (500 and 404); before
   the fix it threw. **Process slip:** `3fbb46b` was committed while Pint failed on that line (my command chain
   didn't stop on the failed check); `30dc30d` fixes the formatting, and every later commit was gated on the
   check's exit code.
4. **Low, A1 Sorting rule 4: same-day expiries were ordered by time of day, not by name.** Fixed in `83ebbf0`: the
   key is the UTC calendar date, the basis of days left. Test: "treats expiries on the same UTC date as a tie,
   broken by name" (failed before the fix).

Rejected, with the reasons (I agree with each):

- `WatchedDomain::find()` in the job: A1 exempts the worker from the "start from the user's relation" rule, and
  PHPStan allows it only in `app/Jobs/*`.
- No `$uniqueFor`: under the plan's worker, a killed job is re-reserved and ends in `failed()`, which releases the
  unique lock.
- `allowsHttp()` reading the frozen `watchlist.allow_http`: it is hard-coded `false`; T19 is about the environment
  overrides, which are guarded.
- No negative cache for a failed bootstrap load: the plan says a failed load isn't cached, and the global lookup
  limit bounds the requests to IANA.
- U+2028, U+2029 and no-break space kept in the registrar name: they are outside Cc and Cf, and React renders them
  as whitespace.
- "(HTTP )" when a `RegistryError` has no status: unreachable, since the client always keeps the code.
- Lower-case `t` and `z` in dates rejected: strict parsing, failing closed (T11).
- The parser's limits (20, 64, 120) as class constants, not config: a plan conflict (config is frozen, the parser
  must stay pure), not a defect.

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

1. `app/Rdap/RdapClient.php:40` and `:79`: `['stream' => true]` sends lookups through Guzzle's stream handler
   instead of curl. The tests use `Http::fake`, which never runs that handler; I checked it by hand (fixture
   parsed, 300 MB refused at 28 MB, 302 not followed), but no test covers the 3 s connect and 5 s total timeouts
   or TLS verification under it. The job's 30 s `$timeout` is the backstop.
2. `app/Jobs/CheckWatchedDomain.php:33–35`: D4's "crash or 30 s timeout → Failed" rests on `$maxExceptions = 1`
   and `$failOnTimeout = true` under `queue:listen --tries=1` with `retryUntil` (V9). The test checks the values,
   not a worker run. Also `failed()` (line 122) sets `last_checked_at` even when the queue gave up without a lookup.
3. `app/Watchlist/ExpiryOrder.php:50` and `app/Watchlist/HealthClassifier.php:40`: a failed row that kept an
   earlier expiry date sorts with the undated rows, and `daysLeft` is null for In redemption and Unknown. That is
   my reading of A1 ("Then rows with no date: Pending and Unknown"); 3B's page relies on it.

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

- **2026-11-15 13:48.** Last step: A7, the gate. **Ready to merge.** `composer qa` green, 267 tests (107 added by this
  track). The AI review's four confirmed findings are fixed, each with a test; the rest are rejected with reasons
  in the Review brief. Surprise: `3fbb46b` went in with Pint failing, fixed in `30dc30d`. No open questions.
