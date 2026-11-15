# Phase 4: Integrate, verify, record, review

Merge the four tracks, then check the whole: automated first (the end-to-end suite, the sabotage checks, the
failure drills and the ground truth), then a review by hand on the walkthrough page. The results recorded here
become the README's "How I checked it works".

Owner: the main session, in the main checkout, which is also the integrator: it alone changes frozen files.
Time box: **45 minutes**, 20 of them for the review.
Started: 2026-11-15 14:47
Finished: 2026-11-15 16:08

**Exit gate:** merged `main` passes `composer qa` and `node --test e2e/walkthrough/`; the end-to-end suite is
green **twice in a row**; every sabotage check is caught; the drills and the ground truth are recorded below;
the walkthrough is recorded; **the review is done**: every step, every dashed state and every file under Review
directly has been checked, and every finding is fixed and recorded below.

## Steps

- [x] **4.1 Merge**, in this order, running `composer qa` after each:

  ```sh
  git merge --no-ff phase3/core        -m "merge: phase 3A, core"
  git merge --no-ff phase3/web         -m "merge: phase 3B, web"
  git merge --no-ff phase3/e2e         -m "merge: phase 3C, end-to-end"
  git merge --no-ff phase3/walkthrough -m "merge: phase 3D, walkthrough"
  ```

  **[you]** Before each merge, read that track's Review brief (about 2 minutes): its AI review findings, then
  each place it's least sure about. Write anything wrong under **Findings** below, and fix it after the merge in
  its own commit, with a test that would have caught it.

  There should be no conflicts. A conflict means a track edited a file it didn't own: resolve it, and note it in
  the Handover.
  Check: `composer qa` green on `main`. Record the test counts below.
  Done: no conflicts; `composer qa` green after each merge: 3A `8802289` 267 tests, 3B `efa8c0a` 322, 3C
  `f4ae462` 322, 3D `40f485a` 322; `node --test e2e/walkthrough/` 56/56. The human read each brief at its
  track's gate and approved the merges. Integration fixes after them, each in its own commit with `composer qa`
  green (Findings 47–52): `ce363ee`, `dfd0147`, `7ad40c0`, `f49c7b3`, `22f829c`; now 323 tests. Ticked in the
  handover commit, since the merge commits carry the plan's exact messages.

- [x] **4.2 The demo.** `php artisan migrate:fresh --seed`, then `composer dev`. **[you]** Log in as
  `demo@example.com`: the seeded domains go from "Checking…" to real results. Paste 10 entries, some invalid.
  Remove two. Log in as `other@example.com`: a separate list. Stop `composer dev`.
  Done: the human ran `php artisan migrate:fresh --seed --force` at 15:00 (2 users, 10 queued rows, 10 jobs);
  the demo ran from 15:01; "4.2 ok" at about 15:39. All 10 seeded domains got real results within a minute
  (e.g. sourceforge.net expires 2027-08-08, wikipedia.org 2027-01-13, mozilla.org 2027-01-23; the random name
  Not registered). `composer dev` stopped afterwards, `public/hot` removed.

- [x] **4.3 The end-to-end suite.** `./scripts/e2e.sh` (`composer qa` in 4.1 built the assets). Fix each failure
  in its own commit (`fix(<area>): …`) and re-run. Once it's green, run it **once more**, to catch flaky tests.
  Record the result below.
  Done: the first run failed 2 of 9 (E10 and the tour at s9), both spec bugs, each fixed in its own commit
  (Findings 54, 55: `01347a3`, `81c64cc`); then the full suite green **twice in a row**, 9/9 each (23.8 s and
  21.6 s); s5's "Checking…" held both times; nothing left on 8081 or 8099.

- [x] **4.4 Sabotage checks.** For each row: break it, run the named checks, confirm they go **red**, then
  revert with `git checkout -- .`. Never commit a break. If nothing goes red, the check is too weak: strengthen
  it (commit `test(<area>): …`) and record that.
  Done: all eight breaks caught (table below). Row 4 stayed green at first: the ASCII check before lowercasing
  already refuses the Kelvin sign, so nothing tested the `strtolower` half of T8's control; strengthened in
  `e7eaeed` (Finding 56), then red. Each break was undone with `git restore` and the tree checked clean before
  the next; nothing committed.

- [x] **4.5 Failure drills** on the demo:
    - Turn the network off and add a domain → "Unknown", with "no answer" as the reason (or "no lookup server"
      if the bootstrap file wasn't cached yet), while the other rows keep their data. Turn the network on, and a
      newly added domain is checked normally.
    - Run `php artisan serve` without a worker and add 3 domains → they wait on "Checking…". Start
      `php artisan queue:work` in a second terminal → they complete.

  Done: the network drill was **simulated at the app** (the human's decision: turning the network off would also
  cut off the session running the check): the demo (`local`) with the worker's `RDAP_*` overrides pointing at a
  bootstrap file whose com, net and org servers are a closed port on `127.0.0.1`, so a lookup fails as with no
  network but with the bootstrap available, as when it's cached. Then a worker with normal settings. The second
  drill ran as written. Both on `php artisan serve` on port 8000, as `demo@example.com`, driven in Chromium; the
  five drill domains were removed afterwards, the demo rows compared equal to before, and nothing was left
  running.

- [x] **4.6 Ground truth.** For each seeded registered domain, compare the app's expiry date with the
  registry's, e.g. `curl -s <base>domain/google.com | jq -r '.events[] | select(.eventAction=="expiration") |
  .eventDate'`.
  Done: all 7 registered seeded domains match their registry to the second (the app's UTC `expires_at` from the
  demo database, filled by the worker at 15:01; the registries asked at 15:53, only the expiration date
  extracted); the random name is a 404 at Verisign and Not registered in the app. `other@example.com`'s two rows
  are the same domains with the same dates.

- [x] **4.7 Record the walkthrough.**
    1. In `e2e/walkthrough/narration.json`, fill in each step's `tests` and every `stateProofs` entry from the
       review briefs. Where a `code` symbol has a different name in the merged code, correct the narration;
       never rename the code to match it. Commit: `docs(walkthrough): point the narration at the tests`
    2. `./scripts/walkthrough.sh`. If the builder refuses, fix what it names (usually the narration), commit,
       and run `./scripts/walkthrough.sh --build-only`.

  Commit: `docs(walkthrough): record the walkthrough`
  Done: the narration points at 34 tests and 3 state proofs (`8c2b709`); explanations and tour cards follow the
  run (`4e0b735`), then the recording (`cbac9dc`, `9ed7b80`); `./scripts/walkthrough.sh` recorded the tour
  (passed, 43.1 s) and the builder built all 11 steps with no refusal, rebuilt with `--build-only` at `9ed7b80`.
  Checked in Chromium from the local file: 11 chapters, both diagrams drawn, a chapter click seeks, "Pause before
  each step" stops 1 ms before s7, and only `cdn.jsdelivr.net` is requested (Finding 57: the chapter track can't
  load from a local file).

- [x] **4.8 The review.** **[you]** Open `docs/walkthrough/index.html` and turn on "Pause before each step".
  Time box: **20 minutes**.
    1. **Each step:** before it plays, say what it should show. Then check that (a) the explanation describes
       what the video shows; (b) the highlighted states match the rows on screen; (c) the code excerpt does what
       the video shows, the way A1 says it should; (d) the listed tests assert it (open them).
    2. **Each dashed state** (reached only by tests): open its test and check that it asserts that state.
    3. **Review directly:** read each file.
    4. Check that only fake names and `e2e-…@example.com` users appear in the video, the screenshots and the
       excerpts (T20).
    5. Record a row per step, per dashed state and per file in the Review table below.
    6. Each finding gets its own fix commit (`fix(<area>): …`), with a test that would have caught it. A wrong
       explanation is fixed in the narration, never in the run. If a fix changes what the app does, run
       `./scripts/e2e.sh` and record again; otherwise `./scripts/walkthrough.sh --build-only`.

  Commit: `docs(plan): record the review`
  Done: the human reviewed the walkthrough page with "Pause before each step": **"review ok"**, no findings of
  their own. The places pointed at first (s4 and s5's short chapters, s9's title, s10's refused write) are in
  the table below. Finding 57 (the chapter track from a local file), raised before the review, was fixed as the
  human chose, in the template (`e362f72`, a builder test that failed on the old template) and rebuilt with
  `--build-only` (`31f8a56`): from the local file the track loads its 11 cues with no console error, and
  jsDelivr is still the only host requested. Nothing changed what the app does, so no new recording.

- [x] **4.9 Record and clean up.** Fill in the Results. Remove the worktrees (`git worktree remove ../dw-core`,
  and the same for the other three) and delete the merged branches (`git branch -d phase3/core` and so on).
  Commit: `docs(plan): record the verification results`
  Done: Results filled in. The four worktrees removed with `git worktree remove` (each was clean; the human
  accepted losing each folder's ignored `.claude/settings.local.json`; main's stays); `git worktree list` shows
  only the main checkout and no `dw-*` folder is left. **The `phase3/*` branches are kept** (the human's
  decision), so `git branch -d` wasn't run. Exit gate below.

**Optional, only if ahead:** Should 1, Refresh selected with the 5-minute cooldown (a new route on `main`, then
the button). Commit: `feat(watchlist): refresh selected domains`
**Cut for time** (the human's decision, following the README's cut order: the Should items first). The README
says so.

## Results

### Tests

| Suite | Count | Result |
|---|---|---|
| Unit | 133 | green (at the end of Phase 4) |
| Feature | 182 | green (at the end of Phase 4) |
| Arch | 9 | green (8 after 4.1's fixes; 9 with `AsciiCaseTest` from 4.4) |
| Walkthrough builder (`node --test e2e/walkthrough/`) | 57 | green (56 merged; 57 with Finding 57's test) |
| End-to-end, run 1 | 9 (smoke 2, edges 6, tour 1 with s1–s11) | green, 23.8 s |
| End-to-end, run 2 | 9 | green, 21.6 s |
| End-to-end, at the end of Phase 4 | 9 | green, 21.3 s (no app code changed since run 2; run again for the gate) |

### Sabotage checks

| Break | Expected to fail | Went red? | Notes |
|---|---|---|---|
| Query all domains instead of the user's own (`destroy` and the presenter) | PHPStan (direct `WatchedDomain` query); B4 and B5 isolation tests; E10 | **Yes**, all three | `WatchedDomain::query()` in `index` (the presenter's input) and `destroy`: PHPStan 2 errors (the T1 rule); "removes nothing when user B sends user A's ids (T1)" and "shows a user only their own rows (T1)" failed; E10 failed (A's rows gone) |
| `<` becomes `<=` in `HealthClassifier` | the 0-days boundary test | **Yes** | "classifies by whole UTC days left": both 0-days cases (later today, earlier today) failed, Expired instead of Expiring soon |
| `withoutRedirecting()` removed from `RdapClient` | the 302 test, E4 | **Yes**, both | "does not follow a redirect …(T6)" errored: it tried to follow to `169.254.169.254`, which `preventStrayRequests` blocked; the tour failed at s6 (E4): the redirect row read "No answer within 5 seconds" instead of "(HTTP 302)" |
| `mb_strtolower` instead of `strtolower` in `DomainName` | the Kelvin-sign test | **No at first; yes after `e7eaeed`** | The Kelvin tests stayed green (all 141 unit and arch tests): the ASCII check runs first. The new arch test (`AsciiCaseTest`: no multibyte case functions in `App\Watchlist` or `App\Rdap`) fails on this break, and on `mb_strtolower` in the parser's `ldhName` check |
| The 5,000-character cap removed from `AddDomainsRequest` | the oversized-paste test, E7 | **Yes**, both | "adds nothing from a paste over 5,000 characters (T9)" failed; E7 failed: no "That's more than 5,000 characters" error |
| `RateLimited` removed from the job's middleware | the registry-limit test | **Yes** | "waits in the queue once the registry lookup limit is reached (T10)" failed (PHPStan stayed green, as expected) |
| The T19 environment check removed from `RdapBootstrap` | the production-guard test | **Yes** | `overridesAllowed()` returning `true`: "ignores every override in production …(T19)" and both cases of "refuses plain http and a port in production …(T19)" failed |
| The controller calls `RdapClient` directly | the arch test: the web app never calls a registry | **Yes** | `store` looking up each name: "the web app never calls a registry" failed ("Expecting 'App\Http' not to use 'App\Rdap\RdapClient'") |

### Failure drills

| Drill | Expected | Observed |
|---|---|---|
| Network off (**simulated**: every registry behind a closed port on `127.0.0.1`) | Unknown, with the reason; other rows keep their data | `example.com` → **Unknown, "No answer within 5 seconds"** (stored `failed`, `no_answer`); the 8 other rows unchanged in the database and on the page. With the normal worker back, `example.net` → OK, expires 2027-08-30 |
| No worker, then a worker started | Rows wait on "Checking…", then complete | `example.org`, `iana.org`, `icann.org` added: all three still "Checking…" after 15 s, 3 jobs waiting. `queue:work` started: all three OK within 8 s (2027-08-30, 2027-12-08, 2028-12-07), 0 jobs left |

### Ground truth

| Domain | App: expires | Registry: expiration | Match |
|---|---|---|---|
| google.com | 2028-09-14 04:00:00 | 2028-09-14T04:00:00Z | yes |
| github.com | 2028-10-09 18:20:50 | 2028-10-09T18:20:50Z | yes |
| laravel.com | 2031-03-16 18:43:18 | 2031-03-16T18:43:18Z | yes |
| php.net | 2029-11-17 05:00:00 | 2029-11-17T05:00:00Z | yes |
| sourceforge.net | 2027-08-08 04:47:54 | 2027-08-08T04:47:54Z | yes |
| wikipedia.org | 2027-01-13 00:12:14 | 2027-01-13T00:12:14Z | yes |
| mozilla.org | 2027-01-23 05:00:00 | 2027-01-23T05:00:00Z | yes |
| ifviges9e95zj7moubsjnqp782r5.com | Not registered | HTTP 404 | yes |

### Walkthrough

| Item | Value |
|---|---|
| Video length | 42.9 s, 11 chapters (s4 0.9 s and s5 1.6 s are the shortest) |
| Steps whose explanation was corrected to match the video | 7 corrected: s2 and s3 (the paste box and the sheet's Add button are rung in s3, inside the sheet), s4, s8 and s10 (in the sheet), s5 (the first poll fills the rows in before the step ends), s9 (Select all then empties the list); 3 made precise: s1 and s11 (the users), s6 (the HTTP codes) |
| Code links the builder resolved | 32 (28 `code` entries and 4 `%% source` lines), plus 34 test links and 3 state-proof links |
| D3 states shown in the video / reached only by tests | 6 shown (Queued, Ok, Expired, InRedemption, NotRegistered, Unknown) / 2 by tests only (LookingUp, ExpiringSoon) |
| Files under Review directly | 79, 4 of them deleted since the kit (the Appearance files) |
| Only fake data visible (T20) | The builder's privacy check passed; the page holds no local path and no address but `e2e-1@` and `e2e-2@example.com`; the 11 screenshots show only fake names and "E2E user 1/2". The video itself is for the human's look in 4.8 |

### Findings

Everything the gates, the AI reviews, the review briefs, the sabotage checks and the review caught. The README's
"How I checked it works" takes its "what this caught" from here.

| # | Found by | What was wrong | Fix commit | Test added |
|---|---|---|---|---|
| 1 | Phase 2, contract gap | `RegistryError`'s message needs the HTTP status, but the data model had nowhere to keep it | `2175b0c` | `WatchedDomainTest` (the column: cast, not mass-assignable); 3A's job and classifier tests use it |
| 2 | 3A, open question | The parser's `UnexpectedRdapResponse` broke the Laravel arch preset (exceptions only in `App\Exceptions`) | `88b177e` | `PresetsTest`, with the exception on its `ignoring` list |
| 3 | 3A, open question | Unicode format characters (U+202E) in registrar names could reorder text; T4 and T11 named only control characters | `fe449cf` (threat model), built in 3A's parser | "strips control and format characters, U+202E included … (T4, T11)" |
| 4 | 3C, open question | `E2eSeeder` belonged to 3B, but 3C's harness needed it first | `3eb9802` (a contract on `main`) | `E2eSeederTest` |
| 5 | Human, B6 page review | The dev stylesheet was blocked by the CSP: Vite announced `[::1]`, which a CSP source can't express | `ff0a6db` | **None can catch it**: it depends on the address the dev server announces. `SecurityHeadersTest` checks the dev-origin policy, not the host |
| 6 | Human | The app was still named "Laravel" | `601349e`; the title fallback in `22f829c` (row 52) | None: a config value. Checked by hand |
| 7 | 3D's AI review, then the threat model | T14 didn't cover tokens in the walkthrough's repo links | `de4b31f` (threat model), built in `9ade658` (row 39) | "refuses a repo URL with user info or a token (T14)" and three more |
| 8 | 3C's AI review | E8's payload split on its spaces, so "never runs" couldn't fail | `3c44cc7` (contract), `d6a9e9a` (spec) | Tour s8 (runs in 4.3) |
| 9 | 3A's AI review, Medium (T11) | The 256 KB cap applied only after the whole body was in memory (328 MB peak on a 300 MB answer) | `ef20096` | "stops reading a body with no Content-Length one byte past the cap (T11)"; "records a 200 cut off mid-body as no answer (T13)" |
| 10 | 3A's AI review, Medium (T19) | The production test didn't prove "https and no port": every URL in it was already off the allow-list | `44224ed` | "refuses plain http and a port in production even on an allow-listed host, with RDAP_ALLOW_HTTP set (T19)" |
| 11 | 3A's AI review, Low–Medium (T13, T18) | A cut-off 4xx/5xx answer escaped `lookup()`; its exception message carried part of the RDAP body into the log | `3fbb46b` | "records an error answer cut off mid-body as no answer, without throwing (T13)" |
| 12 | 3A's AI review, Low | Same-day expiries were ordered by time of day, not by name (A1 Sorting rule 4) | `83ebbf0` | "treats expiries on the same UTC date as a tie, broken by name" |
| 13 | 3A, process | `3fbb46b` was committed with Pint failing | `30dc30d` | Pint itself; later commits gated on the check's exit code |
| 14 | 3A's AI review, rejected (8) | `find()` in the job; no `$uniqueFor`; `allowsHttp()` reading the frozen `allow_http`; no negative bootstrap cache; U+2028/U+2029/no-break space kept; "(HTTP )" unreachable; lower-case `t`/`z` refused; the parser's limits as constants | Rejected, reasons in the 3A brief | — |
| 15 | 3B's AI review, Medium (T13, T17) | Headers missing on auth and throttle redirects, 429s, 404s and `/up`; `X-Powered-By` on 404s and `/up` | `cbc82aa` | `SecurityHeadersTest` "…auth and throttle middleware answer, and on a 404"; E12 extended in `dfd0147` (row 48) |
| 16 | 3B's AI review, Medium | The `[data-slot]` overrides sat in `@layer components` and lost to the kit's utilities | `7115f00` | None (no CSS test runner); Chromium measurements by hand |
| 17 | 3B's AI review, Medium–low | Focus not back in the box when an add keeps the sheet open | `51f8c23` | Tour s4: `paste-input` focused (runs in 4.3) |
| 18 | 3B's AI review, Low–medium | A poll between a write and its redirect used up the flash | `6792d24` | `WatchlistPageTest` dataset (summary, removed) |
| 19 | 3B's AI review, Low | A rate-limited remove cleared the ticks | `15bb672` (D8's new transition) | None automated; Chromium by hand |
| 20 | 3B's AI review, Low | The sheet showed a remove's stale rate limit | `efe353b` | None automated; Chromium by hand |
| 21 | 3B's AI review, Low | The live regions were mounted with their text inside | `48938e7` | None automated; Chromium by hand |
| 22 | 3B's AI review, Low (T9, T10) | The cap and the duplicate check could race | `3ced6c9` | `AddDomainsTest` cap re-check; the race itself can't be staged on in-memory SQLite |
| 23 | 3B's AI review, Low | The remove dialog's ✕ 16 px, buttons 36 px on phones | `d08b094` | None automated; Chromium by hand |
| 24 | 3B's AI review, Low | Functions over 50 lines | `1b7d117` | `composer qa` (no behaviour change) |
| 25 | 3B's AI review, Low | "Try again in 1 minutes." | `3aba4cb` | `RateLimitTest` 1 and 2 minutes |
| 26 | 3B's AI review, process | B1 not ticked | 3B's gate commit | — |
| 27 | 3B's AI review, rejected (7) | The sheet's summary after reopening; `rateLimitedFor === null`; frozen seconds; `dark:` classes in kit files; a throttled DELETE looping; three queries per paste; the invalid count from `rejectedInput` | Rejected, reasons in the 3B brief | — |
| 28 | 3C's AI review, Medium (T19, T13) | Variables exported in the shell beat `.env.e2e`, so `migrate:fresh` could drop another database | `ebd4ffb` | None automated (shell); run by hand with `DB_DATABASE` and `APP_DEBUG=true` exported |
| 29 | 3C's AI review, Medium–low | s10 read the rate-limit alert on the 302, before the followed GET rendered | `3b39e23` | Tour s10 (runs in 4.3) |
| 30 | 3C's AI review, Low–medium | E11 accepted any limit up to 24 | `68d1bba` | Tour: refused at exactly writes-per-minute + 1 (runs in 4.3) |
| 31 | 3C's AI review, Low | The recording was saved before the CSP check | `ba0ce61` | None: reasoned from Playwright's teardown order |
| 32 | 3C's AI review, Low | s5 checked only one row | `6f9ec19` | Tour s5: all eight rows checking (runs in 4.3) |
| 33 | 3C's AI review, Low (T15) | CI didn't type-check or audit `e2e/` | `1823097` | CI (first run in Phase 5) |
| 34 | 3C's AI review | s2 rang controls without asserting them visible | `527328b` | Tour s2 |
| 35 | 3C's AI review | The kit's duplicate `tests.yml`, on Node 22 | `9b5a044` | — |
| 36 | 3C, its own session | The first guard piped `artisan env` into `grep -q`, which can fail under `pipefail` | `4a36769`, replaced by `ebd4ffb` | None (shell) |
| 37 | 3C's AI review, rejected (2) | Lower-casing the expected reasons; the s2 spotlight list repeating the narration | Rejected, reasons in the 3C brief | — |
| 38 | 3D's AI review, Medium (T14, T20) | The builder read sources from the working tree: symlinks, untracked and ignored files | `1045037` | "refuses a symlinked, an ignored and an untracked file, and reads a committed one" |
| 39 | 3D's AI review, Medium (T14) | A credentialed repo URL was accepted | `9ade658` | "refuses a repo URL with user info or a token (T14)", "… odd-case host", "… a port", "… another host" |
| 40 | 3D's AI review, Low–Medium | A step without `states` or a title, or no `checks`, blanked the page | `60e5087` | Three refusal tests |
| 41 | 3D's AI review, Low–Medium | The symbol lookup took comments and strings for definitions | `cf83564` | "ignores a mention in a comment or a string", "refuses a symbol mentioned only in a comment" |
| 42 | 3D's AI review, Low | `--commit` reached `git diff` before it was validated | `1af306c` | "refuses a bad commit before any git command can run" |
| 43 | 3D's AI review, Low | A file deleted since the kit got a dead link under Review directly | `c332c2f` | "lists a file deleted since the kit as deleted, without a link" |
| 44 | 3D's AI review | Test gaps (Mermaid's level, a non-hex commit, a state proof outside D3) and the 50-line nit | `3ad00b6` | Three tests |
| 45 | 3D's AI review | The video could come from another commit than the excerpts | `c78aeac` | None (shell): `npm run build` before recording |
| 46 | 3D's AI review, rejected (5) | The `.mmd` files not privacy-scanned; `--build-only` reusing a recording; the pause skipping a scrubbed boundary; a newline in a VTT title; no catch on `mermaid.run` | Rejected, reasons in the 3D brief | — |
| 47 | Integrator (3B's note) | The narration, D9 and `flow.mmd` named `RemoveDialog.tsx`; the file is `remove-dialog.tsx` | `ce363ee` | The builder refuses a missing file (runs in 4.7); all 17 `code` and `%% source` references now resolve |
| 48 | Integrator (3B's note) | E12 checked only the watchlist page; the only real-server proof of T13 missed a 404 and `/up` | `dfd0147` | E12 itself: red with the middleware moved back to the `web` group and the boot-time `header_remove` dropped |
| 49 | Integrator (3B's note) | `vite.config.ts` fetched Instrument Sans from a third party at every build, into `public/build`; nothing used it | `7ad40c0` | `SecurityHeadersTest` "loads no external font, and the build fetches none" (failed before) |
| 50 | Integrator (3B's note) | `composer qa` failed while `composer dev` ran: `public/hot` sent page rendering to the Vite dev server, a stray request | `f49c7b3` | `TestSetupTest` (failed before); with `public/hot` present all 323 tests pass (9 failed before) |
| 51 | Integrator (3B's note) | **Known limitation, not fixed** (limits unchanged, the human's decision): two open tabs polling make 60 reads a minute, the read limit per user; the next read gets 429, and the page has no handler for a failed poll, so Inertia shows the 429 response in its error modal. A1 sizes polling at 30 a minute "well under" 60, which holds for one tab; it doesn't require more. For the README | — | — |
| 52 | Integrator | The page title still fell back to "Laravel" when the build has no `VITE_APP_NAME` (left over from row 6) | `22f829c` | None (no frontend runner); checked by building with the variable empty |
| 53 | Integrator | `scripts/e2e.sh` ran `npx playwright test`; without `e2e/node_modules`, npx runs whatever Playwright it finds or installs (without asking when not on a terminal), outside the lockfile and the audit. Approved by the human as a T15 addition | `90fb073` | None automated (shell). Checked on a scratch copy of the script: without the bin it refuses (exit 1) before writing anything; with it, it goes on to the next guard. `npx --no-install` in a folder without Playwright refuses to install it |
| 54 | 4.3, first end-to-end run | E10 failed: Playwright follows a 302 with the same method and body, so the forged DELETE, redirected to its own URL, repeated ten times until the write limit answered 429 (ten `count: 0` log lines) | `01347a3` | E10 now sends it without following redirects and asserts the 302 back to the watchlist |
| 55 | 4.3, first end-to-end run | The tour failed at s9: the polite live region (3B finding 7, row 21) carries the same words as the visible "Removed 2 domains.", so the text locator matched two elements | `81c64cc` | Tour s9 checks the visible message, not the live region |
| 56 | 4.4, sabotage row 4 | `mb_strtolower` in `DomainName` left every test green: the ASCII check before lowercasing already refuses the Kelvin sign, so the `strtolower` half of T8's control had no test (the same break in the parser's `ldhName` check was also uncaught) | `e7eaeed` | `tests/Arch/AsciiCaseTest.php`: no `mb_strtolower`, `mb_strtoupper` or `mb_convert_case` in `App\Watchlist` or `App\Rdap`; red on both breaks |
| 57 | 4.7, the page from a local file | Opened as a local file, the page's `<track kind="chapters" src="chapters.vtt">` is refused by Chromium (a `file:` URL is its own origin) and logs a console error; the chapter list, highlights and pause work from the inlined data, and over HTTP (GitHub Pages) the track loads. A1 says the page "also works when opened as a local file" | `e362f72` (rebuilt in `31f8a56`) | "builds the chapter track from the inlined chapters, so a local file fetches nothing" (failed on the old template) |
| 58 | 5.5, the push (process) | Phase 0.3 recorded pushes as logging in as the repo owner ("unproven until 5.x's push"). They didn't: the keychain's stale credential got a 403; the human's fine-grained token was refused for lack of write access; in VS Code's terminal, its askpass supplied VS Code's own GitHub token. The human pushed with a classic token from a terminal outside VS Code | None in the repo (credentials are outside it) | None: a machine setup. Proven by the push itself and CI's run 43696840455 |
| 59 | 5.7, the fresh clone | The README said the seeded domains "go from 'Checking…' to their results" after logging in; on the fresh clone the worker had finished all ten within seconds of `composer dev` starting, before the first login, so no "Checking…" was visible | `docs: correct the run steps from the fresh clone` | None: README text. Checked against the clone's run |
| 60 | 5.7, the fresh clone | The README didn't say to stop `composer dev` before `./scripts/e2e.sh`, which refuses while Vite's dev server runs (`public/hot`); the ports don't clash, so a reader could expect both to run at once | `docs: correct the run steps from the fresh clone` | None: README text. The script's refusal is its existing guard |

### Review

The human's verdict was given for the page as a whole ("review ok", no findings); the rows below record what
was in front of them, not a separate verdict per row.

| Item | Checked | OK? | Finding # |
|---|---|---|---|
| s1 Log in | video, states, code, tests | ok | — |
| s2 Tour: the empty watchlist | video, states, code, tests | ok | — |
| s3 Paste a mixed list | video, states, code, tests | ok | — |
| s4 Summary and reasons (0.9 s; "Checking…" shows at its end) | video, states, code, tests | ok | — |
| s5 Rows: Checking… (1.6 s; the first poll fills the rows in before it ends) | video, states, code, tests | ok | — |
| s6 Statuses filled in | video, states, code, tests | ok | — |
| s7 Most urgent first | video, states, code, tests | ok | — |
| s8 Script pasted as text | video, states, code, tests | ok | — |
| s9 Remove two, confirmed (title kept to match D9; it also empties the list with Select all) | video, states, code, tests | ok | — |
| s10 Too many requests (refused at the 11th write in the minute: "Try again in 40 seconds") | video, states, code, tests | ok | — |
| s11 Another user: empty list | video, states, code, tests | ok | — |
| State: Looking up (tests only): `CheckWatchedDomainTest`, `RdapClientTest` | its tests | ok | — |
| State: Expiring soon (tests only): `HealthClassifierTest` (30 and 0 days) | its tests | ok | — |
| Files under Review directly: 79, 4 of them deleted since the kit (listed on the page) | read | ok | — |
| The page from a local file: the video's chapter track | Chromium, before the review | fixed | 57 |
| Only fake names and `e2e-…@example.com` in the video, screenshots and excerpts (T20) | video, screenshots, excerpts | ok | — |

## Open questions

- **`scripts/e2e.sh` without `e2e/node_modules` (Finding 53).** The main checkout had no `e2e/node_modules`, so
  the first E12 run went through `npx`, which ran a cached `playwright@1.65.1` from Phase 0 instead of the
  locked `@playwright/test` (it failed on a missing browser). On a fresh clone, off a terminal, npx would
  install whatever `playwright` is current, outside the lockfile and `npm audit` (T15 covered audits, not this).
  Proposed: the script refuses when `e2e/node_modules/.bin/playwright` is missing ("run `npm ci` in `e2e/`
  first"), like the missing manifest, and calls `npx --no-install`. **Answered by the human: yes, and it's a
  T15 addition.** Done in `fix(e2e): run only the locked Playwright`, with T15's control and proof in
  `docs/security.md`.

- **The chapter track from a local file (Finding 57).** Opened as a local file, Chromium refused
  `chapters.vtt` for the video's `<track>`. Options: (a) accept it and say so in the README; (b) build the track
  from the inlined chapters with a Blob URL. **Answered by the human: (b).** Done in `e362f72`, rebuilt in
  `31f8a56`.

## Handover

- **2026-11-15 14:56.** Last step: 4.1, with the integration fixes. Next: **4.2, the human's step**: run
  `php artisan migrate:fresh --seed --force` in the main checkout; the orchestrator then starts `composer dev`,
  and the human checks 4.2's list (seeded domains go from "Checking…" to real results as `demo@example.com`;
  paste 10 entries, some invalid; remove two; `other@example.com` sees a separate list), then stops
  `composer dev`. This session doesn't start it. After 4.2: 4.3 with `./scripts/e2e.sh`, only while
  `composer dev` is stopped. Surprises: the main checkout had no `e2e/node_modules` (`npm ci` run; Open
  questions); Laravel's own `/up` page links a third-party font and script, which the CSP blocks, so a browser
  opening `/up` logs violations (E12 reads `/up` through the request API, so the CSP watcher isn't involved);
  `resources/js/app.tsx` still fell back to "Laravel" (fixed, Finding 52). `e2e.sh` ran three times for E12
  only (green; red twice under the sabotage in Finding 48, each put back with `git restore`).

- **2026-11-15 16:00.** Last step: 4.7 (`469f6e9`). Next: **4.8, the human's review**, then 4.9. Done since the
  last entry: 4.2 recorded; 4.3 green twice after two spec fixes; 4.4 all eight sabotage checks caught, one after
  strengthening (`e7eaeed`); 4.5 drills (the network one simulated, as the human decided); 4.6 ground truth all
  match; 4.7 recorded and built. Nothing is running; the demo database holds the seeded rows as the human left
  them. Surprises: Playwright's request API repeats a DELETE on a 302 (Finding 54); the multibyte sabotage was
  invisible to the tests (Finding 56); the chapter track fails from a local file (Finding 57, Open questions).
  For 4.8, open `docs/walkthrough/index.html` and turn on "Pause before each step". Places to look at first:
  s4 (0.9 s) and s5 (1.6 s) are short, and "Checking…" shows only at s4's end and s5's start; s9 keeps its title
  "Remove two, confirmed" (the D9 box's label) though it also empties the list; in recording mode the limiter's
  window can restart, so s10's refused write may come later than the 11th; Review directly lists 79 files.

- **2026-11-15 16:08. Phase 4 done.** Last step: 4.9. Exit gate: `composer qa` green (324 tests: Unit 133,
  Feature 182, Arch 9) and `node --test e2e/walkthrough/` 57/57 on `main`; the end-to-end suite green twice in a
  row in 4.3 and once more at the end (9/9); all eight sabotage checks caught (row 4 after `e7eaeed`); drills
  and ground truth recorded (the network drill simulated, as the human decided); the walkthrough recorded and
  rebuilt; the review done ("review ok"). Every finding is fixed except row 51, a known limitation the human
  chose not to fix (limits unchanged), and the AI review findings rejected with reasons (rows 14, 27, 37, 46).
  Worktrees removed; the `phase3/*` branches kept. Next: Phase 5 (`phase-5-handover.md`). For the README: the
  "refresh selected" cut, Finding 51 as a known limitation, the network drill as a simulation, and `npm ci` in
  `e2e/` before `./scripts/e2e.sh`. No open questions.
