# A1: Requirements

Stage A, step 1: understand the task, then pin down what to build and the rules it follows. The design is in
[A2](a2-ux-ui-design.md), the flows and state machines in [A3](a3-flows-and-states.md), and how and when to
build it in the phase files; start at [README.md](README.md).

**Security comes first.** The threat model in [`docs/security.md`](../security.md) was written before any
code. Every threat in it has a control and a proof (a test or a CI tool), and a step isn't done until its
threats' proofs pass.

## Understanding the task

**The problem.** Domains lapse because nobody notices the renewal date. Registrars send reminders, but to
whoever registered the name, often years ago, and not to the person who depends on the domain now. Checking a
list by hand, one WHOIS page at a time, is slow, and the dates on those pages are easy to misread: a .com in
redemption can show an expiry date a year away.

**The product.** A signed-in user pastes a list of domains. A background worker looks each one up in the
registry over RDAP, the public, structured successor to WHOIS, and the page fills in expiry dates and statuses
as the results arrive, most urgent first. It runs locally with two commands: `composer setup`, then
`composer dev`.

**Who uses it.**
- **The owner of a domain list:** a small business, an agency or an IT admin with anywhere from a handful to a
  few hundred domains. They want to know which domains need attention, soonest first, without reading registry
  data.
- **The reviewer:** runs it once from a fresh clone and needs to understand the flow within a minute. The
  walkthrough page exists for them, and it doubles as the developer's review tool (see "Walkthrough").

### User stories and acceptance criteria

| # | As a list owner, I want to… | Acceptance criteria (each one is tested) |
|---|---|---|
| US1 | paste my domains in one go | Spaces, commas, semicolons and new lines all separate entries. Valid names are added, duplicates are collapsed, and names already on my list are counted as "already on your list". |
| US2 | know exactly what was wrong with my paste | Each invalid entry is listed with a plain reason and put back in the paste box. A paste over the limits adds nothing and says which limit was hit. |
| US3 | see results without reloading | New rows show "Checking…", then fill in by themselves within seconds. Polling stops when nothing is pending. |
| US4 | see the most urgent domains first | Expired (including in redemption) first, then by expiry date, then rows with no date. |
| US5 | trust what a status says | A failed lookup shows Unknown with the reason and keeps the last good data. "Not registered" is never shown unless the registry said 404. |
| US6 | clean up my list | Select rows or all of them, confirm, and they're gone. The page says how many were removed. |
| US7 | keep my list private | Nobody else can see, refresh or remove my domains, even with a hand-made request. |
| US8 *(reviewer)* | run and understand it quickly | `composer setup` and `composer dev` work on a fresh clone; `./scripts/e2e.sh` passes locally and in CI; the walkthrough page shows the run with a synced diagram and state machine, an explanation per step, and the code and tests behind each step. |

### Glossary

| Term | Meaning here |
|---|---|
| **Registry** | The organisation that runs an extension: Verisign for .com and .net, PIR for .org. |
| **Registrar** | The company a domain was bought through. Not contacted by this app. |
| **RDAP** | Registration Data Access Protocol: the registry's public JSON lookup service, the successor to WHOIS. |
| **Bootstrap file** | IANA's `dns.json`: which RDAP server answers for which extension. |
| **Redemption period** | A grace period after a domain is deleted, when it can still be restored at a cost. Its expiry date can be misleading. |
| **Not registered** | The registry has no record (HTTP 404). Not a promise that the name can be bought. |
| **Health** | The status shown for a row, derived from the last lookup and today's date; never stored. |
| **Check** | One queued lookup of one domain. |

## What the reviewer sees

```
Watchlist
┌ Add domains ─────────────────────────────────────────────────────────┐
│ newidea.com, acme-widgets.com                                        │
│ mybakery.net oldsite.net                                             │
│                                                       [ Add domains ]│
└──────────────────────────────────────────────────────────────────────┘
Added 4. 1 already on your list. 1 not valid: shop..com: has an empty part (two dots in a row).

[ ] Select all                         [ Refresh selected (2) ] [ Remove selected (2) ]

[ ] Domain            Expires       Status                          Last confirmed
[x] oldsite.net       2027-10-01    ● Expired (in redemption)       5 min ago
[ ] mybakery.net      2026-11-30    ● Expiring soon (17 days)       5 min ago
[x] slowsite.org      2027-01-10    ● Unknown: no answer in 5 s     2 h ago
[ ] acme-widgets.com  2028-03-01    ● OK (474 days)                 5 min ago
[ ] brandnew.com      —             ◌ Checking…                     —
[ ] newidea.com       —             ● Not registered                5 min ago
```

The data in this mock is illustrative. Sorted by expiry date, soonest first. A domain whose registry status
says it has expired comes first, because its date can be misleading (see Health, rule 3).

## Scope

**Must**

1. Login (from the starter kit) and two seeded demo users, so isolation can be tried by hand.
2. **Bulk add:** paste domains separated by spaces, commas, semicolons or new lines. Valid names are added;
   invalid names and duplicates are reported with a reason.
3. **Background checks:** each added domain is queued, and a worker looks it up. Until it's done the row shows
   "Checking…", and the page refreshes itself every 2 seconds while any check is pending.
4. **Bulk remove:** a checkbox per row, select all, and **Remove selected** (with a confirmation).
5. **Sorted by expiry date**, soonest first.
6. **Security:** every threat T1–T20 in `docs/security.md` has its control and its proof, including the
   security headers.
7. **Rate limits:** every limit in the table below.
8. **Fail closed:** a failed lookup shows **Unknown** with the reason and keeps the last good data. It never
   shows a wrong OK or "not registered".
9. `composer setup`, then `composer dev`, starts the web app and the queue worker on `http://127.0.0.1:8000`,
   with the demo users seeded. It needs PHP 8.5 (with `pdo_sqlite` and `intl`), Composer and Node 26, nothing
   else. See "Running it locally".
10. Tests, static analysis, coding style and dependency audits enforced by `composer qa` and by CI.
11. A README covering what it does, how it was built, and how it was checked.
12. **An end-to-end suite anyone can run with one command** (`./scripts/e2e.sh`): a real browser against the
    real app, a real queue worker and a fake registry, covering validation, the queue, isolation, XSS, limits
    and headers. CI runs it on every push. See "End-to-end suite".
13. **A walkthrough page** generated from a recorded run (`./scripts/walkthrough.sh`): the video with a chapter
    per step; the flow diagram and the watched-domain state machine from A3, highlighting where the video is
    now; an explanation per step; and, for each step, the code that does it and the tests that prove it. It's
    also the developer's review tool in Phase 4. Published with GitHub Pages. See "Walkthrough".

**Should** (only after every Must is done, in this order)

1. **Refresh selected**, with the per-domain cooldown.
2. `php artisan watchlist:lookup <domain>`: prints one lookup without the queue, used for the real-world check.
3. A secret scan in CI (gitleaks).
4. The registrar's name as a column.
5. Click a column header to sort by it.

**Won't** (listed in the README under "Next")

Email alerts, scheduled refresh, websockets (polling is enough here), other extensions, internationalised
names, teams, PostgreSQL, Redis, containers and production hosting, TLS (see `docs/security.md`, "Out of scope").

## Stack, and why

| Choice | Why |
|---|---|
| Laravel 13, PHP 8.5, React starter kit (Inertia, React 19, TypeScript, Tailwind, shadcn/ui) | My main stack. The kit provides login, two-factor authentication, layout and components, so the time goes into the app |
| SQLite, in WAL mode with a busy timeout | No database server. WAL lets the web app and the worker write to the same file without "database is locked" errors |
| Laravel's **database** queue | A real queue with rate limiting and unique jobs, and no Redis to run |
| Worker = `php artisan queue:work`, a second process | The same code as the web app; `composer dev` starts both |
| Inertia polling for live updates | Simple and enough for a list this size; no websocket server to secure |
| No containers | The reviewer reads the code, and CI and the walkthrough show it running. Containers would add an image build to every end-to-end run in a two-hour build. Production hosting is under "Next" |
| Pest, Larastan, Pint, `composer audit`, `npm audit` | Tests, static analysis, coding style and dependency checks, all enforced in CI |

## Architecture

```
app/
  Watchlist/                       pure domain logic: no HTTP, no database, no facades
    DomainName.php                 value object: validated, lowercase name + extension
    DomainListParser.php           pasted text -> valid names, rejected entries with reasons
    DomainSnapshot.php             what we last learned: outcome, expiry date, statuses
    DomainHealth.php               enum: Expired, ExpiringSoon, Unknown, Pending, Ok, NotRegistered
    HealthReport.php               health + days left + reason
    HealthClassifier.php           (snapshot, today) -> HealthReport
    ExpiryOrder.php                sorts the rows (rules below)
    WatchlistEntry.php             one row for the page: id, name, snapshot, report, checking, last confirmed
  Rdap/                            the only code that talks to registries
    RdapBootstrap.php              extension -> RDAP base URL: IANA's dns.json (cached 24 h), https + host allow-list
    RdapClient.php                 GET {base}domain/{name} -> LookupResult
    RdapDomainParser.php           pure: decoded JSON -> DomainRecord (sanitised), or UnexpectedRdapResponse
    DomainRecord.php               value object: name, registeredAt, expiresAt, statuses, registrar
    LookupResult.php               outcome (registered | not_registered | failed) + record or LookupFailure
    LookupFailure.php              enum of fixed failure reasons; never exception text
    LookupOutcome.php              enum: Registered, NotRegistered, Failed
  Actions/AddDomainsToWatchlist.php  parse -> skip existing -> insert -> queue checks -> summary
  Jobs/CheckWatchedDomain.php      queued with the row id only: lookup -> save; keeps the last good data on failure
  Models/WatchedDomain.php         explicit $fillable (no user_id, no result columns)
  Http/Middleware/SecurityHeaders.php
  Http/Presenters/WatchlistPresenter.php     models -> WatchlistEntry rows (classified, ordered) -> page props
  Http/Requests/AddDomainsRequest.php
  Http/Requests/SelectedDomainsRequest.php   ids[] for the bulk actions
  Http/Controllers/WatchlistController.php   index, store, destroy (+ refresh, Should 1); thin
  Providers/AppServiceProvider.php           named rate limiters, strict defaults, CSP nonce
config/watchlist.php               extensions, RDAP host allow-list, every limit, thresholds
resources/js/pages/watchlist/index.tsx
resources/js/types/watchlist.ts    the page's props type (part of the UI contract)
database/seeders/DemoSeeder.php
docs/security.md                   the threat model
tests/
  Unit/      DomainName, DomainListParser, RdapBootstrap, RdapDomainParser, HealthClassifier, ExpiryOrder
  Feature/   bulk add, the job, bulk actions, isolation, rate limits, headers, failure handling
  Arch/      presets, strict types, the purity rule below
  fixtures/rdap/   saved real responses + edited copies
e2e/                               the end-to-end suite (see "End-to-end suite")
e2e/walkthrough/                   the walkthrough builder, templates and narration (see "Walkthrough")
scripts/e2e.sh
scripts/walkthrough.sh
.github/workflows/ci.yml           php, frontend and end-to-end jobs
database/seeders/E2eSeeder.php
docs/walkthrough/                  the generated page, video and screenshots
```

**Routes** (all behind `auth` and `verified`):

| Method | Path | Does | Rate limiter |
|---|---|---|---|
| GET | `/watchlist` | the page (and its polling) | `watchlist-reads` |
| POST | `/watchlist` | add the pasted domains | `watchlist-writes` |
| DELETE | `/watchlist` | remove `ids[]` | `watchlist-writes` |
| POST | `/watchlist/refresh` | queue checks for `ids[]` (Should 1) | `watchlist-writes` |

**Rules, each enforced by a check:**

- `App\Watchlist` and `RdapDomainParser` never use facades, `Illuminate\Http` or the database. (Arch test)
- The web app never calls a registry: `App\Http` uses neither `RdapClient` nor the `Http` facade. (Arch test)
- Health is **derived, never stored**: computed from the snapshot and today's date when the page is built,
  so it can't go stale. (No `health` column)
- **Every query for watched domains starts from `$request->user()->watchedDomains()`.** Only the worker and
  the seeder query the table directly. (Isolation tests, and a PHPStan rule that bans direct `WatchedDomain`
  queries anywhere else, T1)
- **No raw SQL** in `app/`. (PHPStan disallowed calls, T3)
- Tests never reach the network: `Http::preventStrayRequests()` in the base `TestCase`.
- No interfaces for the RDAP client: Laravel's `Http::fake()` is the test seam.

## Rate limits

Every number lives in `config/watchlist.php`, and every limit has a test.

| What | Limit | Keyed by | Where | When exceeded |
|---|---|---|---|---|
| Login | 5 per minute | email + IP | the starter kit's Fortify limiter (kept) | 429, "Too many login attempts" |
| Two-factor challenge | 5 per minute | session | Fortify (kept) | 429 |
| Registration | 3 per hour | IP | the `registration` limiter, applied in `CreateNewUser` if Fortify has none | a validation error |
| Password-reset email | 1 per 60 s | email | Laravel's password broker (kept) | a message, no email sent |
| Watchlist writes (add, remove, refresh) | 10 per minute | user id | `watchlist-writes` | a redirect back with a `rateLimitedFor` flash (Inertia would show a raw 429 in a modal); the page shows "Too many requests, try again in N s" |
| Watchlist page and polling | 60 per minute | user id | `watchlist-reads` | 429; polling (30 per minute) stays well under it |
| Lookups sent to the registries | 20 per minute in total | one global key | `RateLimited('rdap')` job middleware | the job waits in the queue |
| One domain refreshed again | once per 5 minutes | row | the refresh action (Should 1) | skipped; reported as "checked in the last 5 minutes" |
| Domains per paste / per user | 50 / 200 | — | validation | 422 with the reason; nothing added |
| Paste size | 5,000 characters | — | validation, before parsing | 422 |
| Queued checks | one per row at a time | row id | unique jobs | a duplicate isn't queued |

Together these bound the queue: a user can never have more than 200 checks waiting (one per row), and the
registries never see more than 20 lookups a minute from this app, however many users there are. The end-to-end
run raises the lookup limit (its registry is fake), so the suite isn't slowed down by it.

## Data model

`watched_domains`

| Column | Type | Notes |
|---|---|---|
| id | bigint | |
| user_id | FK users, cascade on delete | index with `expires_at`; never mass-assignable |
| name | string(253) | lowercase ASCII; unique with `user_id` |
| registrar | string(120), nullable | sanitised |
| registered_at, expires_at | timestamp, nullable | UTC |
| statuses | json | at most 20 strings matching `^[a-z ]{1,64}$` |
| last_outcome | string, nullable | `registered`, `not_registered`, `failed`; null = never checked |
| last_failure | string, nullable | a `LookupFailure` value; never free text |
| last_http_status | unsigned small integer, nullable | the registry's status code with a `RegistryError`, for its message; null otherwise |
| check_queued_at | timestamp, nullable | set when a check is queued, cleared when it ends |
| last_checked_at | timestamp, nullable | the last attempt |
| last_confirmed_at | timestamp, nullable | the last **successful** lookup |
| timestamps | | |

What each lookup outcome changes (`check_queued_at` is cleared in every case, and `last_http_status` in every
case but a `RegistryError`):

- **registered:** record fields replaced; `last_outcome` set; `last_confirmed_at` = now.
- **not_registered:** record fields cleared; `last_confirmed_at` = now.
- **failed:** only `last_outcome`, `last_failure`, `last_http_status` and `last_checked_at` change. The last
  good data stays.

## Behaviour

### One domain name (`DomainName::fromInput`), T7 and T8

- Trim. **Reject any non-ASCII byte first**, then lowercase with `strtolower` (ASCII only, never
  `mb_strtolower`, which turns the Kelvin sign into `k`).
- Exactly two labels: the name and the extension. `www.example.com` is rejected: "Enter the registered
  domain (example.com), not a subdomain."
- Each label matches `^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$`; total length ≤ 253. Nothing else (`/`, `?`, `#`,
  `%`, `@`, `.`, spaces) can reach the lookup URL.
- Extension in `config('watchlist.extensions')` = `com, net, org`.
- Non-ASCII → "Internationalised names aren't supported yet." URLs → a message naming the expected format.
  The app doesn't guess.

### Pasted lists (`DomainListParser`, `AddDomainsToWatchlist`), T9

- The Form Request rejects a paste over 5,000 characters **before** it's parsed.
- Split on whitespace (including new lines and tabs), commas and semicolons: `/[\s,;]+/`. Empty entries are
  ignored.
- Each entry goes through `DomainName::fromInput`. Duplicates within the paste are collapsed.
- **Whole-submission limits, checked before any work:** more than 50 entries → "Paste up to 50 domains at a
  time." More than 200 on the list afterwards → "This would take your list over 200 domains." Nothing is added
  in either case.
- Otherwise, valid new names are added even if other entries are invalid. The response reports: **added**
  *n*; **already on your list** *n*; **not valid**: each entry with its reason (up to 10 listed, each shown
  as plain text). The invalid entries are put back in the text box so they can be fixed.
- Rows are created through the user's relation (T2). Inserts and job dispatches happen in one transaction,
  with `afterCommit`, so a worker never picks up a row that doesn't exist yet.

### Background checks (`CheckWatchedDomain` job), T10 and T18

- The job's only constructor argument is the row id (an `int`). The worker reloads the row; if it was removed
  meanwhile, the job exits quietly.
- Adding (or refreshing) sets `check_queued_at` = now and queues one job per domain.
- **Unique per row** (`ShouldBeUnique`, `uniqueId` = the row id).
- **Registry protection:** `RateLimited('rdap')` middleware, 20 lookups per minute in total. Over the
  limit, the job waits in the queue. One global key keeps the payload to the row id alone (T18).
- **`RateLimited` releases count as attempts,** so the job uses `retryUntil()` (10 minutes) instead of
  `$tries`.
- A lookup failure is **recorded, not retried**: the row shows Unknown with the reason. That keeps the
  behaviour predictable and fail-closed.
- `failed()` (the queue gave up, or the job crashed) records `LookupFailure::CheckDidNotFinish` and clears
  `check_queued_at`, so no row is stuck on "Checking…".
- Job timeout: 30 seconds.

### Lookup (`RdapBootstrap`, `RdapClient`), T6 and T11

1. Load `https://data.iana.org/rdap/dns.json`, cached 24 h. A failed load is not cached. The file's shape is
   validated (a `services` list of `[tlds[], urls[]]`); anything else is treated as unavailable.
2. Find the service whose TLD list contains the extension. Take its first URL that is **`https`, has no user
   info or port, and whose host is in `config('watchlist.rdap_hosts')`**. The allow-list is filled in
   Phase 2 from the live file and recorded in `validation.md`. Any other URL is refused, so a poisoned file
   can't send lookups to an internal address. In the end-to-end run only, three variables point the lookups
   at the fake registry on `127.0.0.1`, over plain HTTP and on a port; production ignores them (T19).
3. `GET {base}domain/{name}`, `Accept: application/rdap+json`, 3 s to connect, 5 s in total, redirects
   **off**, and a generic User-Agent naming the app and the repo URL.
4. A body over 256 KB is refused.

| Answer | Result |
|---|---|
| 200 and the parser accepts it | registered + record |
| 404 | not_registered |
| 200 but the parser rejects it | failed: `UnexpectedResponse` |
| Body over 256 KB | failed: `ResponseTooLarge` |
| 429 | failed: `RateLimitedByRegistry` |
| Any other status, including 3xx | failed: `RegistryError` (the status code is kept for the message) |
| Timeout or connection error | failed: `NoAnswer` |
| Bootstrap unavailable, extension missing, or URL refused | failed: `NoRdapServer` |

### Parsing (`RdapDomainParser`), T4 and T11

- Requires `objectClassName === "domain"` and an `ldhName` equal (case-insensitive) to the requested name.
  Otherwise: `UnexpectedRdapResponse`.
- `events[]`: `expiration` → `expiresAt`, `registration` → `registeredAt`. An unparsable date is rejected
  (fail closed). A missing date is null.
- `status[]`: lowercased, kept only if it matches `^[a-z ]{1,64}$`, at most 20; anything else is dropped.
- Registrar (Should 5): the entity whose `roles` contains `registrar`; its vCard `fn`, control and format characters (Unicode Cf)
  stripped, at most 120 characters.

### Health (`HealthClassifier`), in this order

1. Never checked → **Pending**. The last lookup failed → **Unknown** (with the reason).
2. Not registered → **NotRegistered**.
3. Status contains `redemption period` or `pending delete` → **Expired**. *The status overrides the date:
   at expiry, .com and .net names are renewed automatically by the registry, so the date moves a year ahead
   even when the registrar is about to delete the name.*
4. No expiry date published → **Unknown** ("the registry publishes no expiry date").
5. Days left (whole UTC days) < 0 → **Expired**; ≤ `config('watchlist.expiring_soon_days')` = 30 →
   **ExpiringSoon**; otherwise **Ok**.

A row with `check_queued_at` set also shows a "Checking…" indicator, next to its last known data if it has
any. Carbon 3's `diffInDays` returns a signed float: compare both dates at UTC midnight and cast.

### Sorting (`ExpiryOrder`)

1. Expired by status (rule 3 above) first, because their date is misleading.
2. Then by expiry date, oldest first: already expired, then expiring soonest.
3. Then rows with no date: Pending and Unknown, then Not registered.
4. Ties are broken by name.

Sorting is done in PHP on the user's rows (at most 200), so the rule stays in one tested place and no raw SQL
is needed.

### Live updates

- The page polls with `only: ['domains']` every 2 seconds **while any row has `check_queued_at`**, and stops
  when none has (Inertia `usePoll`, started and stopped by the page).

### Bulk actions, T1

- A checkbox per row and select all in the header. Buttons show the count and are disabled with nothing
  selected. The selection is cleared after an action.
- **Remove selected** asks first: "Remove 3 domains from your watchlist?"
- Requests carry `ids[]`: 1–200 distinct integers. The query starts from the user's own domains, so ids that
  belong to someone else are ignored. The response says how many were removed or refreshed. The log records
  the user id, the action and the count.

## Security

The full model is [`docs/security.md`](../security.md): assets, trust boundaries, threats T1–T20 with their
controls and proofs, the response headers, and what is out of scope. In short:

- **Input:** validated once, at the Form Request, with sizes capped before parsing; ASCII-only domain names.
- **Access:** every query starts from the signed-in user; explicit `$fillable`; CSRF on every write.
- **Output:** React escaping, no `dangerouslySetInnerHTML`, a nonce-based CSP, and sanitised registry data.
- **Outbound:** registry hosts on an allow-list, `https` only, no redirects, timeouts and a size cap.
- **Abuse:** the rate limits above.
- **Platform:** no secrets in the repo, and dependency audits in CI. Production hosting is out of scope.

## Testing

| Layer | What | How |
|---|---|---|
| Unit | `DomainName`: every rule above, plus the T7 and T8 attack datasets | Pest datasets |
| Unit | `DomainListParser`: each separator and mixes of them, empty input, duplicates, valid and invalid mixed | datasets |
| Unit | `RdapBootstrap`: picks the right URL; refuses `http`, user info, ports, unlisted hosts, `169.254.169.254`; bad file shape | a saved `dns.json` + edited copies |
| Unit | `RdapDomainParser`: real .com and .org responses, wrong name, not a domain object, bad date, missing expiry, junk statuses, `<script>`, control and format characters in the registrar | `tests/fixtures/rdap/*.json` |
| Unit | `HealthClassifier`: 31, 30, 0 and −1 days; redemption with a future date; pending delete; no expiry; failed; never checked | a fixed "today" |
| Unit | `ExpiryOrder`: each rule above, ties | plain arrays |
| Unit | The serialised job contains only the row id | `serialize()` |
| Feature | Add: a mixed paste creates the right rows, queues one job each, and reports the summary; over 5,000 characters, 50 entries or 200 domains adds nothing; extra fields such as `user_id` change nothing; guests are redirected | `Queue::fake` |
| Feature | Job: 200 / 404 / 429 / timeout / oversized / redirect outcomes; `check_queued_at` cleared every time; the last good data kept after a failure; a removed row is a no-op; `failed()` records a reason; unique per row | run `handle()` with `Http::fake` |
| Feature | Isolation: user B's `ids[]` can't remove or refresh user A's rows, and B's page never lists them; `ids[]` validation | two users |
| Feature | Every row of the rate-limit table: the request after the limit gets 429 (or, for lookups, the job is released) | `RateLimiter` + repeated requests |
| Feature | Security headers on a page response, including a CSP with a nonce | one request |
| Feature | The page runs the same number of queries with 1 row as with 200 (no N+1) | `DB::listen` |
| Arch | php, security and laravel presets; strict types; the purity rule; the web app never calls a registry | Pest `arch()` |
| Static | Larastan at max; banned calls (`Request::all`, raw SQL, `dd`, `dump`, direct `WatchedDomain` queries outside the job and seeders); `react/no-danger` in the linter | CI |
| Audit | `composer audit`; `npm audit --audit-level=high` | CI |
| End-to-end | Scenarios E1–E12, in a real browser | `./scripts/e2e.sh`, locally and in CI (see "End-to-end suite") |
| Sabotage | Each deliberate break turns a test red | Phase 4 |
| AI review | `/code-review` and `/security-review` of each track's changes, by a fresh Claude session | the Phase 3 gates |
| Review | Every walkthrough step's video, states, code and tests; every state only tests reach; every changed file no step shows | Phase 4, by hand, on the walkthrough page; recorded in the Review table |
| Real world | Seeded real domains match what the registries show; the unregistered name shows Not registered; a 10-domain paste fills in through the worker; demo user 2 can't see user 1's domains | the page and the worker's output in `composer dev`, recorded in the README |

**Fixtures** are real responses saved once with `curl` (google.com from Verisign, wikipedia.org from PIR, a
404, and IANA's `dns.json`), then copied and edited **only in the fields under test**. The README says so.

## Demo data

- Users `demo@example.com` and `other@example.com`, both with the password `watchlist-demo` and already
  verified (local demo only; shown in the README). Each has different domains, so isolation can be tried by
  logging in as both.
- `demo@example.com`'s domains, inserted and **queued** on the first seed only (the seeder is idempotent):
  `google.com`, `github.com`, `laravel.com`, `php.net`, `sourceforge.net`, `wikipedia.org`, `mozilla.org`, and
  one long random name confirmed unregistered (HTTP 404) before the build: `ifviges9e95zj7moubsjnqp782r5.com`.
  `other@example.com` gets `wikipedia.org` and `mozilla.org`. On the first login, the reviewer sees the worker
  filling them in.
- No invented data on real names. Expired, expiring-soon and redemption states are proven by tests, not seeded.
- The end-to-end run seeds `E2eSeeder` instead: users `e2e-1@example.com` … `e2e-12@example.com`, verified, with
  the same password `watchlist-demo`, no domains.

## Running it locally

No containers: the reviewer reads the code, and CI and the walkthrough show it running. It needs PHP 8.5 (with
`pdo_sqlite` and `intl`), Composer and Node 26.

- `composer setup` (Phase 1): `composer install`, `.env` from `.env.example`, `key:generate`, `migrate --seed`
  (the idempotent `DemoSeeder`), `npm ci`, `npm run build`.
- `composer dev` (the starter kit's): the web server on `http://127.0.0.1:8000`, a queue worker, the log tail and
  Vite, in one terminal (V9).
- `.env.example`: SQLite; the **database** queue, cache and sessions (unique-job locks and rate limits live in
  the cache); `SESSION_ENCRYPT=true`; mail to the log.
- SQLite settings in `config/database.php`: `journal_mode` `wal`, `busy_timeout` `5000`, so the web server and
  the worker can write to the same file.
- Reset: `php artisan migrate:fresh --seed`.
- The demo is plain HTTP on `127.0.0.1`. Production hosting (a hardened container, a production web server,
  TLS) is out of scope; see `docs/security.md`.

## End-to-end suite

One command, on the host:

```sh
./scripts/e2e.sh
```

It runs a separate, throwaway copy of the app, so the demo data is untouched: its own SQLite file
(`database/e2e.sqlite`, recreated each run), its own port (`127.0.0.1:8081`), `APP_ENV=e2e` with
`APP_DEBUG=false` and a throwaway key (in a generated, git-ignored `.env.e2e`, which Laravel loads when
`APP_ENV=e2e`), the `E2eSeeder` users and the built assets. It starts the web server, a queue worker and a
**fake registry**, waits until each answers, runs every scenario in Chromium, prints a pass or fail line for each
one, writes an HTML report to `e2e/report/`, stops the three processes, and exits non-zero if anything failed.
CI runs the same script on every push. Locally, Playwright's Chromium is installed once
(`npx playwright install chromium` in `e2e/`, about 150 MB).

**Why a fake registry.** Against real registries, results depend on the day, the network and their rate
limits. The fake registry (a small Node server, built-in modules only, serving fixture files) answers the same way every time, including the failure
cases. Its names end in `-e2e-test`, so they can't be mistaken for real domains. Its dates are 2001 or 2099, so
results don't change over time. "Expiring soon" depends on today's date, so the unit tests cover it.

| Fake name | The fake registry answers | Expected status |
|---|---|---|
| `ok-e2e-test.com` | 200, expires 2099 | OK |
| `expired-e2e-test.net` | 200, expired 2001 | Expired |
| `redemption-e2e-test.com` | 200, expires 2099, status `redemption period` | Expired (in redemption) |
| `missing-e2e-test.org` | 404 | Not registered |
| `ratelimited-e2e-test.com` | 429 | Unknown: rate limited by the registry |
| `error-e2e-test.net` | 500 | Unknown: registry error |
| `redirect-e2e-test.com` | 302 to `http://169.254.169.254/` | Unknown: registry error (the redirect isn't followed) |
| `wrongname-e2e-test.org` | 200, but for a different name | Unknown: unexpected response |

**How the app reaches it.** In the end-to-end run only, `RDAP_BOOTSTRAP_URL`, `RDAP_HOSTS` and
`RDAP_ALLOW_HTTP` point the lookups at the fake registry on `http://127.0.0.1:8099/`; `RDAP_ALLOW_HTTP` allows
plain HTTP and a port there. With `APP_ENV=production` they're ignored, and IANA's URL, the built-in allow-list,
the `https` rule and the no-port rule always apply (T19, with a test). So the end-to-end run uses
`APP_ENV=e2e`; the code, headers, limits and queue are otherwise the same as the demo's. Everything listens on
`127.0.0.1` only.

**Each scenario logs in as its own seeded user** (`e2e-1@example.com` and on), so per-user lists and rate
limits never interfere between scenarios.

| # | Scenario | Proves |
|---|---|---|
| E1 | A guest opening `/watchlist` is sent to the login page; logging in lands on the watchlist | authentication |
| E2 | A paste mixing valid names, a duplicate and invalid entries (`www.foo.com`, `shop..com`, `https://x.com`, `bücher.com`) | the summary counts; each invalid entry listed with its reason; invalid entries put back in the box (T7, T8) |
| E3 | The new rows show "Checking…", then the results arrive without a reload | the queue and polling |
| E4 | Every fake-registry name above ends with its expected status | the lookup rules, fail closed (T6, T11) |
| E5 | The rows are in the documented order | sorting |
| E6 | Pasting an existing domain again reports "already on your list" | duplicates |
| E7 | 51 entries, and 5,001 characters, are rejected and add nothing | input limits (T9) |
| E8 | `<img/src/onerror=window.__xss=1>.com` is shown as text and never runs | XSS (T4) |
| E9 | Remove selected (with the confirmation), then select all and remove | bulk remove |
| E10 | User B doesn't see user A's list, and a hand-made remove request with A's ids changes nothing | isolation (T1) |
| E11 | The 11th write in a minute shows "Too many requests" | rate limits (T10) |
| E12 | The security headers are present, there's no `X-Powered-By`, and no CSP violation appears in the console during any scenario | headers and CSP (T4, T13, T17) |

**Two spec files cover the twelve scenarios:**
- **`tour.spec.ts` (tagged `@tour`)**: one user's run through the main flow, in order, with an assertion at
  every step. It covers E2–E6, E8, E9, E10 (switching to another user) and E11. It's also the script the
  walkthrough records: each `test.step` is one walkthrough chapter, `s1`–`s11` in A3.
- **`edges.spec.ts`**: E1, E7, the hand-made request in E10, and E12, each as its own test with its own user.

**Rules:** never reach a real registry; no fixed sleeps (wait for what the page shows, up to 20 seconds for
queue results); traces and screenshots are kept only for failures. Pauses happen **only in recording mode**
(below).

**Files:**

```
e2e/
  package.json, package-lock.json   @playwright/test pinned (V15), and typescript
  playwright.config.ts       baseURL from E2E_BASE_URL; Chromium only; list + HTML reporters
  tests/tour.spec.ts         the main flow, one chapter per step (also the walkthrough's script)
  tests/edges.spec.ts        E1, E7, E10's forged request, E12
  tests/helpers.ts           log in, paste, XSRF request, CSP watcher, and recording helpers
  walkthrough/               the walkthrough builder (see "Walkthrough"); owned by track 3D
  rdap-mock/
    server.mjs               Node built-ins only: the 429, 500 and 302 cases; everything else from files;
                             unknown names 404
    dns.json                 com, net, org -> http://127.0.0.1:8099/
    domain/*                 one JSON file per fake name, built from the real fixtures
scripts/e2e.sh               a fresh e2e database and seed; the app, a worker and the fake registry on
                             127.0.0.1; wait until each answers; Playwright; stop them all; pass the exit code
                             through. With RECORD=1, only the tour, recorded
.github/workflows/ci.yml     php, frontend and e2e jobs; the e2e job runs scripts/e2e.sh
```

## Walkthrough

A recorded, explained run of the main flow, modelled on a QA explainer: **the video with a chapter per step,
the flow diagram beside it highlighting the step playing now, and an explanation for every timestamp.** It's
for a reviewer who wants to understand the app without running it, and it's how the developer reviews the
build in Phase 4 (see "The review map" below).

**How it's made:** `./scripts/walkthrough.sh` runs the end-to-end tour in **recording mode**
(`RECORD=1 ./scripts/e2e.sh`), then runs the builder on the host, which writes `docs/walkthrough/`. The fake registry makes every recording the
same, so the explanations written in A3 can be checked against the video, not guessed.

**Recording mode** (`RECORD=1`; the contract between tracks 3C and 3D):
- Video on, a 1280×800 viewport, `slowMo` 250 ms. A `pace(ms)` helper pauses only in this mode, so the viewer
  can read the screen.
- `spotlight(testId, ms)` draws an amber ring round a control while its tour card explains it.
- At the start of each `test.step`, the spec records `{ id, startMs }` (milliseconds since the page was
  created, when the video starts), and at the end `{ endMs }` plus a screenshot `screens/<id>.png`.
- It writes `chapters.json` and the screenshots to `e2e/report/walkthrough/`, and saves the video there as
  `video.webm` once the page closes.
- Without `RECORD`, the same spec runs at full speed as an ordinary end-to-end test.

**Outputs** (`docs/walkthrough/`, committed):

| File | What it is |
|---|---|
| `index.html` | The page: the video on the left with "Now playing", its explanation, its tour cards, **its code and tests**, and "Up next"; on the right, two tabs: the **flow** diagram (the current step highlighted, finished steps tinted, dashed paths not taken) and the **state machine** (D3: the states the current step shows highlighted, states seen so far tinted, states only tests reach dashed, with their tests); a click on a box or a state jumps the video there; a chapter list with timestamps; "Pause before each step"; and **Review directly**, the changed files no step shows. Everything is inlined, so it also works when opened as a local file |
| `walkthrough.webm` | The full recording |
| `chapters.vtt` | WebVTT chapters, so any player shows them |
| `narration.json` | The narration from A3 merged with the recorded timings and the review map |
| `flow.mmd`, `state-machine.mmd` | The flow diagram (D9) and the watched-domain state machine (D3) from A3 |
| `screens/s1.png` … | One screenshot per step |

The page loads Mermaid from jsDelivr at a pinned version with a Subresource Integrity hash (T20). It uses only
fake-registry data and end-to-end users.

**The review map.** Each step in the narration names the code that does what it shows (`path#symbol`), the tests
that prove it, and the D3 states it shows. The builder turns that into the review panels, and refuses to build
when the map is incomplete or stale:
- a step with no code or no tests;
- a code entry whose file doesn't exist, or whose symbol isn't defined in it (`function`, `class`, `enum` or
  `const` followed by the name). The builder finds the line itself, so the links can't drift;
- a test file that doesn't exist;
- a D3 state that no step shows and no test is named for (`stateProofs`). Two states can't be shown on video:
  Looking up is invisible to the browser, and Expiring soon depends on today's date. Each needs a named test.

It also lists every file changed since the starter kit (`git diff kit`) that no step or `%% source` line names,
under **Review directly**, so nothing the build changed escapes review. Code excerpts are shown as text.

## UI contract

Written as code in Phase 2. The web track (3B) builds the page to it, and the end-to-end track (3C) writes the
end-to-end scenarios against it, in parallel. Neither changes it without the integrator.

**Page props** (`resources/js/types/watchlist.ts`):

```ts
type Health = 'expired' | 'expiring_soon' | 'unknown' | 'pending' | 'ok' | 'not_registered';

interface WatchlistRow {
    id: number;
    name: string;
    expiresAt: string | null;       // ISO 8601, UTC
    daysLeft: number | null;
    health: Health;
    reason: string | null;          // a LookupFailure label, or why the date is missing
    inRedemption: boolean;          // shown as "Expired (in redemption)"
    checking: boolean;              // a check is queued
    lastConfirmedAt: string | null; // ISO 8601, UTC
}

interface AddSummary {
    added: number;
    alreadyListed: number;
    invalid: { entry: string; reason: string }[]; // at most 10
    rejectedInput: string;                        // put back in the paste box
}

interface WatchlistPageProps {
    domains: WatchlistRow[];        // already sorted by ExpiryOrder
    summary: AddSummary | null;     // flashed after an add
    removed: number | null;         // flashed after a remove
    rateLimitedFor: number | null;  // seconds; flashed when a write hits its limit (validation.md V17)
    limits: { perPaste: number; perUser: number; pasteCharacters: number };
}
```

**Test ids** (`data-testid`), used by the end-to-end scenarios:

| Element | `data-testid` |
|---|---|
| The header's Add domains button (opens the add sheet) | `open-add-sheet` |
| The empty state's Add domains button (opens the add sheet) | `empty-state-add` |
| The add sheet | `add-sheet` |
| Paste box (in the sheet) | `paste-input` |
| Add button (in the sheet) | `add-button` |
| Summary after an add | `add-summary` (`add-summary-invalid` for the invalid list) |
| Validation error for the whole paste (in the sheet) | `paste-error` |
| Rate-limit message | `rate-limit-message` |
| A row | `row-{name}` |
| A row's status badge | `status-{name}` (its text is the visible label) |
| A row's checkbox | `select-{name}` |
| Select all | `select-all` |
| Remove selected | `remove-selected` |
| Confirm in the dialog | `confirm-remove` |
| Empty state | `empty-state` |

The paste box, the add button and the paste error exist only while the add sheet is open, so a scenario opens
it with `open-add-sheet` first; the sheet closes itself when an add leaves nothing to fix (A2, "The add
sheet"). `add-summary` and `rate-limit-message` are rendered once, where the user is: inside `add-sheet` while
it's open, otherwise on the page.

**Status labels** (the badge text the scenarios assert): `OK`, `Expiring soon`, `Expired`,
`Expired (in redemption)`, `Not registered`, `Unknown`, `Checking…`.
