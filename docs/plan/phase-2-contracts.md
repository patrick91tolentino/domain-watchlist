# Phase 2: Contracts and data validation

The design is already settled in Stage A (A1–A3). This phase turns it into the shared code the parallel
tracks build on. Three things, in this order:
1. **Data validation:** check the plan's assumptions against real registry data and the real tools, before
   any code depends on them.
2. **Contracts:** write every file that more than one Phase 3 track needs, so the tracks can work in parallel
   without touching each other's files.
3. **Input validation:** implement and test the rules for domain names and pasted lists, the boundary everything
   else relies on.

Owner: the main session, in the main checkout. Time box: **20 minutes**.
Started: 2026-11-15 12:21
Finished: 2026-11-15 12:46

**Exit gate:** `composer qa` green; every fact in `validation.md` filled in; real fixtures saved and checked by
a test; the contracts pass PHPStan at max; the input-validation tests pass, attack datasets included.

## Steps

- [x] **2.1 Data validation: real fixtures and facts.** Save the real responses:

  ```sh
  mkdir -p tests/fixtures/rdap
  curl -s https://data.iana.org/rdap/dns.json -o tests/fixtures/rdap/iana-dns.json
  for tld in com net org; do
    jq -r --arg t "$tld" '.services[] | select(.[0] | index($t)) | .[1][]' tests/fixtures/rdap/iana-dns.json
  done
  curl -s -H 'Accept: application/rdap+json' <com base>domain/google.com    -o tests/fixtures/rdap/verisign-com-registered.json
  curl -s -H 'Accept: application/rdap+json' <org base>domain/wikipedia.org -o tests/fixtures/rdap/pir-org-registered.json
  curl -s -D - -H 'Accept: application/rdap+json' <com base>domain/<UNREGISTERED_NAME> -o tests/fixtures/rdap/verisign-com-not-found.json
  ```

  Then fill in every row of [validation.md](validation.md). If a fact contradicts `a1-requirements.md`, **stop
  and ask** before going on.

  Add `tests/Unit/FixturesTest.php`. It checks that each registered fixture has `objectClassName` `domain`, an
  `ldhName`, an `expiration` event with a date that parses, and a `status` list of strings, and that
  `iana-dns.json` lists `https` URLs for com, net and org. This test protects every fixture-based test in
  Phase 3.

  Check: `php artisan test --filter=FixturesTest` passes.
  Commit: `test: save real RDAP fixtures and record the data validation`

  Done: `FixturesTest` 11 passed (32 assertions); `composer qa` green (58 tests). V1–V17 filled in. The 404 body
  is empty (0 bytes); PIR dates carry fractional seconds; `composer dev` runs `queue:listen --tries=1`, under
  which `retryUntil` still applies. Per the human's decision, the 3 email addresses (1 in google.com, 2 in
  wikipedia.org) are now `redacted@example.com`, nothing else changed (noted in `validation.md`), and the test
  rejects any other address. `tests/fixtures/**` is kept out of the formatter, so the responses stay as received.

- [x] **2.2 Contracts.** Create these files. After this step, each one is either **frozen** (changed only on
  `main`, by the integrator) or handed to the track named.

  | File | What it holds | After Phase 2 |
  |---|---|---|
  | `config/watchlist.php` | Every value from `a1-requirements.md`: extensions, `rdap_hosts` (from `validation.md`), the bootstrap URL, `allow_http` (false), timeouts, the 256 KB cap, every rate limit, `expiring_soon_days`, `retry_until_minutes`, the job timeout. The `RDAP_*` variables are stored under `overrides`; only `RdapBootstrap` uses them, and only outside production (T19, step A4) | frozen |
  | `app/Watchlist/DomainHealth.php` | Enum: `Expired`, `ExpiringSoon`, `Unknown`, `Pending`, `Ok`, `NotRegistered`, each with `label()`, word for word from the A2 copy deck | frozen |
  | `app/Rdap/LookupOutcome.php` | Enum: `Registered`, `NotRegistered`, `Failed` | frozen |
  | `app/Rdap/LookupFailure.php` | Enum: `UnexpectedResponse`, `ResponseTooLarge`, `RateLimitedByRegistry`, `RegistryError`, `NoAnswer`, `NoRdapServer`, `CheckDidNotFinish`, each with `label()`, word for word from the A2 copy deck | frozen |
  | `app/Rdap/DomainRecord.php` | `final readonly`: `name`, `?registeredAt`, `?expiresAt`, `statuses` (list of strings), `?registrar` | frozen |
  | `app/Rdap/LookupResult.php` | `final readonly`: `outcome`, `?record`, `?failure`, `?httpStatus`; named constructors `registered()`, `notRegistered()`, `failed()` | frozen |
  | `app/Watchlist/DomainSnapshot.php` | `final readonly`: `?outcome`, `?failure`, `?expiresAt`, `statuses` | frozen |
  | `app/Watchlist/HealthReport.php` | `final readonly`: `health`, `?daysLeft`, `?reason`, `inRedemption` | frozen |
  | `app/Watchlist/WatchlistEntry.php` | `final readonly`: `id`, `name`, `snapshot`, `report`, `checking`, `?lastConfirmedAt` | frozen |
  | `app/Watchlist/HealthClassifier.php` | `classify(DomainSnapshot $snapshot, CarbonImmutable $today): HealthReport`. **Stub:** returns Pending | **3A** |
  | `app/Watchlist/ExpiryOrder.php` | `sort(list<WatchlistEntry>): list<WatchlistEntry>`. **Stub:** returns its input | **3A** |
  | `app/Jobs/CheckWatchedDomain.php` | `ShouldQueue` + `ShouldBeUnique`; constructor `(int $watchedDomainId)`; `uniqueId()`. **Stub:** empty `handle()` | **3A** |
  | `database/migrations/…_create_watched_domains_table.php` | The table from `a1-requirements.md` | frozen |
  | `app/Models/WatchedDomain.php` | `$fillable = ['name']` only; casts (immutable dates, `statuses` array, the two enums); `user()` | frozen |
  | `app/Models/User.php` | Adds `watchedDomains()` | frozen |
  | `database/factories/WatchedDomainFactory.php` | States: `registered(?CarbonImmutable $expiresAt)`, `notRegistered()`, `failed(LookupFailure)`, `queued()` | frozen |
  | `app/Providers/AppServiceProvider.php` | Named limiters from config: `watchlist-reads`, `watchlist-writes` (by user id), `registration` (by IP), `rdap` (one global key) | **3B** |
  | `routes/web.php` | `GET`, `POST` and `DELETE /watchlist` behind `auth` and `verified`, each with its `throttle:` limiter, named `watchlist.index`, `watchlist.store`, `watchlist.destroy`; `/dashboard` redirects to `/watchlist` (A2) | frozen |
  | `app/Http/Controllers/WatchlistController.php` | **Stub:** `index` renders `watchlist/index` with empty props; `store` and `destroy` redirect back | **3B** |
  | `resources/js/types/watchlist.ts` | The props type from the UI contract in `a1-requirements.md` | frozen |
  | `resources/js/pages/watchlist/index.tsx` | **Stub:** a heading and the props type | **3B** |
  | `e2e/walkthrough/narration.json` | The walkthrough script from A3 (s1–s11, the s2 tour cards, each step's `states` and `code`, the checks) in A3's narration format, without timings.
`tests` and `stateProofs` stay empty until Phase 4 fills them from the review briefs. 3C's tour spec uses its step ids; 3D's builder merges timings into it | frozen |
  | `e2e/walkthrough/flow.mmd` | Diagram D9 from A3, unchanged | frozen |
| `e2e/walkthrough/state-machine.mmd` | Diagram D3 from A3, unchanged | frozen |
  | `tests/Unit/CopyDeckTest.php` | Asserts that every `label()` of `DomainHealth`, `LookupFailure` and `NameRejection` matches the A2 copy deck | frozen |

  Add to `phpstan.neon`: static calls on `App\Models\WatchedDomain` (`App\Models\WatchedDomain::*()`) are
disallowed except in `app/Jobs/` and `database/seeders/`, so every other query has to start from the user's
relation (T1).

The job writes its results with `forceFill()`: it's internal, and `$fillable` stays limited to `name` for
  requests (T2).

  Check: `composer qa` green (PHPStan at max covers the stubs); `php artisan migrate:fresh` works.
  Commit: `feat(contracts): add the shared config, types, schema and stubs`

  Done: `composer qa` green (88 tests, 302 assertions; PHPStan 0 errors). `php artisan migrate:fresh` was refused
  by this session's permission settings, so the migrations ran on a new, empty database instead (all 6 `DONE`).
  T1: the extension matches the class that declares a method, so `WatchedDomain::*()` would catch nothing; the ban
  names `Eloquent\Model::*()` and `Eloquent\Builder::*()` as static calls (allowed in `app/Jobs`,
  `database/seeders` and the kit's `CreateNewUser`); a probe file had all 8 forms reported in `app/Http`, none in
  `app/Jobs` or a seeder. The Laravel arch preset wants enums in `App\Enums`, so it ignores the plan's enums. Added:
  `rateLimitedFor` in the props type (V17), `WATCHLIST_LOOKUPS_PER_MINUTE` for the end-to-end run,
  `HealthReport::NO_EXPIRY_DATE`; model, route and limiter tests; `CopyDeckTest` reads A2 itself, and 2.3 adds
  `NameRejection` to it.

- [x] **2.3 Input validation**, implemented and tested here because every track depends on it. Both files are
  **frozen** afterwards.
    - `app/Watchlist/NameRejection.php`: enum `Empty`, `NotAscii`, `LooksLikeUrl`, `Subdomain`, `EmptyLabel`,
      `BadLabel`, `TooLong`, `NoExtension`, `UnsupportedExtension`, each with `label()` from the A2 copy deck.
      Follow D5 in A3 for the order of the checks.
    - `app/Watchlist/DomainName.php`: `tryFromInput(string $input, list<string> $extensions):
      DomainName|NameRejection`, following the rules in `a1-requirements.md`. No exceptions in the normal flow.
    - `app/Watchlist/DomainListParser.php`: `parse(string $paste, list<string> $extensions):
      ParsedDomainList`, holding the de-duplicated `names`, the `rejected` entries (each an entry and a
      `NameRejection`), and `entryCount` (used for the 50 limit).
    - Unit tests with datasets: every rule; **T7** (`../`, `?`, `#`, `%2f`, `@`, spaces, a trailing dot); **T8**
      (the Kelvin sign `K`, Cyrillic look-alikes, a zero-width space, full-width letters); every separator and
      mixes of them; empty input; duplicates.

  Check: `composer qa` green.
  Commit: `feat(watchlist): validate domain names and pasted lists`

  Done: `composer qa` green (158 tests, 422 assertions). `DomainNameTest` and `DomainListParserTest`: 68 tests,
  covering every rule, T7 (12 payloads), T8 (10 tricks, plus 3 look-alike spaces that mustn't split a paste), every
  separator and mixes, empty input and duplicates; `CopyDeckTest` now checks `NameRejection` too. Lowercasing with
  `mb_strtolower` before the ASCII check turns 3 tests red. The subdomain check counts only non-empty parts, so
  `shop..com` reports its empty part as A1 and A2 show; `Empty` has no copy in A2, so its label is `''`. No
  regex can backtrack: the labels are checked with `strspn`, and the split is A1's single character class (T9).

- [x] **2.4 Gate and hand-off to Phase 3.** Run `composer qa`. Fill in `Finished:`. Create the worktrees
  (commands in `README.md`). **[you]** Open the four Phase 3 sessions.

  Done: `composer qa` green: Pint, PHPStan (0 errors), build, Pest (158 passed, 422 assertions), `vp check`, `tsc`.
  25 minutes against a 20-minute box. The worktrees weren't created in this session: the orchestrating session
  creates them from this commit, after the open question below is settled.

## Open questions

- **`RegistryError` can't show its status code.** The copy deck says "The registry answered with an error (HTTP
  {code})", but the data model had nowhere to keep the code. **Answered by the human: option (a), a column.**
  Done in `fix(contracts): keep the registry's HTTP status for the error message`: a nullable
  `last_http_status` (unsigned small integer) in the migration, A1's data model and `WatchedDomain` (cast to int,
  not mass-assignable, T2); `?int $httpStatus` on `DomainSnapshot`, after `failure`; `failed(LookupFailure, ?int
  $httpStatus = null)` in the factory. In Phase 3, each file stays with its owner:
    - **3A, `CheckWatchedDomain`:** with `forceFill`, writes the status code to `last_http_status` with a
      `RegistryError` (A1 keeps a code for every one of them), and sets it to null on every other outcome,
      `failed()`'s `CheckDidNotFinish` included.
    - **3A, `HealthClassifier`:** for a `RegistryError`, the reason is the label with `{code}` replaced by
      `DomainSnapshot::$httpStatus`. `LookupFailure::label()` stays as the copy deck words it; no new enum method.
    - **3B, `WatchlistPresenter`:** passes `last_http_status` into `DomainSnapshot` (a required argument).
- **The fixtures' registrar names and phone numbers.** **Answered by the human: keep them as they are.** Only the
  email addresses were replaced.
- **`E2eSeeder` is needed by 3C before Phase 4.** 3C's harness seeds with it, but B7 gave it to 3B. **Answered by
  the human: move it to `main` as a contract**, frozen like the others: `database/seeders/E2eSeeder.php` and
  `tests/Feature/E2eSeederTest.php`. It is no longer 3B's; B7 builds `DemoSeeder` only. 3C pulls it with `git merge main`.
- **The end-to-end users' password** wasn't in the plan. **Answered by the human: the demo password,
  `watchlist-demo`**, now in A1's "Demo data" and in `E2eSeeder::PASSWORD`.

## Handover

- **2026-11-15 12:46.** Last step: 2.4, the gate (`composer qa` green). Next: settle the open question on `main`,
  run `php artisan migrate:fresh` once (this session wasn't allowed to), then create the worktrees and start
  Phase 3. Surprises: the 404 body is empty; PIR dates carry fractional seconds; `composer dev` runs
  `queue:listen --tries=1 --timeout=0`, under which `retryUntil` still applies, but a crash or timeout then retries
  until the deadline unless the job sets `$maxExceptions = 1` and `$failOnTimeout = true` (V9, for 3A); the
  disallowed-calls extension matches the declaring class, so the T1 ban names Eloquent's `Model` and `Builder`;
  the Laravel arch preset wants enums in `App\Enums`; the formatter would rewrite the real fixtures, so
  `tests/fixtures/**` is excluded. Open question: `RegistryError`'s `{code}` has no column to come from.
- **2026-11-15 12:50.** The human answered both open questions; the contract fix for the registry's status code is
  committed on `main` (see Open questions). Next: run `php artisan migrate:fresh` once, then create the worktrees
  and start Phase 3. No open questions.
