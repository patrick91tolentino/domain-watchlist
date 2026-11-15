# Phase 3C: End-to-end track

CI, the fake registry, and the end-to-end harness and specs, including the tour that the walkthrough records.
Everything runs on the host, with no containers. The specs can't pass until Phase 4 merges the other tracks;
this track proves the harness works and that the specs type-check.

Owner: the **end-to-end** session, in worktree `../dw-e2e`, branch `phase3/e2e`. Time box: **50 minutes**, the
last 8 for the AI review.
Started: 2026-11-15 12:53
Finished: 2026-11-15 14:00

**Exit gate:** `./scripts/e2e.sh` runs the smoke test green and leaves nothing running; the specs type-check;
the CI file has been checked; steps C1–C5 committed; the AI review done; the Review brief written.

## Files this track owns

Create or edit only these, plus this phase file (its checkboxes, `Done:` notes, times, Review brief, Open
questions and Handover). For anything else, stop and ask.

- `.github/**`, `scripts/e2e.sh`
- `e2e/**` **except** `e2e/walkthrough/**` (track 3D, and the frozen narration and diagram files)

## Steps

- [x] **C0 Read** "End-to-end suite" and "Walkthrough" in `a1-requirements.md`; D3 and the walkthrough script
  in A3; V9 and V15 in `validation.md`. Prepare the worktree as in A0 of the core track. No commit.
  Done: read; worktree prepared; `composer qa` green (160 tests).

- [x] **C1 CI.** `.github/workflows/ci.yml` with three jobs:
    - **php:** PHP 8.5 with `pdo_sqlite` and `intl`; `composer install`; `.env` and key; Pint `--test`;
      PHPStan; `pest --parallel`; `composer audit`.
    - **frontend:** PHP (the build generates route helpers); Node 26; `npm ci`; build; lint; type check;
      `npm audit --audit-level=high`.
    - **e2e:** PHP 8.5 and Node 26 as above; `composer install`; `npm ci`; `npm run build`; `npm ci` in `e2e/`;
      `npx playwright install --with-deps chromium`; `./scripts/e2e.sh`; on failure, upload `e2e/report/` as
      an artifact.

  Pin every action to a commit SHA, with the version in a comment (resolve them with
  `gh api repos/<owner>/<action>/git/ref/tags/<tag>`). `permissions: contents: read`;
  `persist-credentials: false`; cancel superseded runs.
  Check: `actionlint` if installed, otherwise a careful read. The real run happens after the push in Phase 5.
  Commit: `ci: run the checks, the audits and the end-to-end suite`
  Done: three jobs, four actions pinned to SHAs resolved with `gh api` today; no `actionlint`, so a careful read
  plus a YAML parse (jobs and steps as listed); `composer audit` and `npm audit --audit-level=high` clean locally.
  The php job also runs `npm ci` and `npm run build` before Pest (the feature tests need the Vite manifest).

- [x] **C2 The fake registry.** `e2e/rdap-mock/`:
    - `server.mjs`, Node's built-in modules only, listening on `127.0.0.1:8099`: `/dns.json`; `/domain/<name>`
      from `domain/<name>.json` with `Content-Type: application/rdap+json`; 429 for `ratelimited-e2e-test.com`,
      500 for `error-e2e-test.net`, a 302 to `http://169.254.169.254/` for `redirect-e2e-test.com`; 404 for
      any other name. A name is looked up in the list of files in `domain/`, never used as a path.
    - `dns.json`: com, net and org → `http://127.0.0.1:8099/`.
    - One file per fake name in `domain/`, each copied from the real Verisign fixture with only the name, dates
      and statuses changed (the table in `a1-requirements.md`).

  Check: start it (`node e2e/rdap-mock/server.mjs &`) and `curl` every fake name: the expected status code for
  each, and for the 200s an `ldhName` matching the name, except for `wrongname-e2e-test.org`. A name containing
  `../` gets 404. Stop it.
  Commit: `test(e2e): add the fake registry`
  Done: `curl` on all eight names: 200 ×3 with matching `ldhName` (upper case, as Verisign), wrongname 200 with
  `OTHERNAME-E2E-TEST.ORG`, missing 404 (empty body, `application/rdap+json`), 429, 500, 302 to 169.254.169.254;
  `../` raw and encoded 404; stopped, nothing on 8099.

- [x] **C3 The harness.**
    - `e2e/package.json` with `@playwright/test` pinned to V15, plus `typescript`; `e2e/package-lock.json`;
      `e2e/.gitignore` (`node_modules/`, `report/`).
    - `e2e/playwright.config.ts`: `baseURL` from `E2E_BASE_URL`; Chromium only; no retries; `list` and `html`
      reporters, the HTML report in `e2e/report/`; trace and screenshot `retain-on-failure`. When `RECORD=1`:
      video on, a 1280×800 viewport, `slowMo` 250 ms, and only the `@tour` test.
    - `scripts/e2e.sh`:
        1. `set -euo pipefail`. Refuse to run while `public/hot` exists (Vite's dev server is running, so the
           page would load its assets instead of the build), or while `public/build/manifest.json` is missing
           (run `npm run build` first). Say which.
        2. Write a throwaway, git-ignored `.env.e2e`: `APP_ENV=e2e`, `APP_DEBUG=false`, a fresh `APP_KEY`,
           `DB_DATABASE` = the absolute path of `database/e2e.sqlite`, the **database** queue and cache, a
           lookup limit high enough for the suite, and the three `RDAP_*` variables for the fake registry.
           Export only `APP_ENV=e2e`: Laravel then loads `.env.e2e` for every command, and `artisan serve`
           passes `APP_ENV` through (V9).
        3. Recreate `database/e2e.sqlite`; `php artisan migrate:fresh --force --seed --seeder=E2eSeeder`.
        4. Start, in the background, all on `127.0.0.1`: the fake registry (port 8099),
           `php artisan serve --port=8081` and `php artisan queue:work --sleep=1 --timeout=30`. Print their
           PIDs. A `trap` stops all three on any exit.
        5. Wait until `/up` and the fake registry answer, for at most 30 s; otherwise fail, naming which one
           didn't.
        6. Run `npx playwright test` in `e2e/` with `E2E_BASE_URL=http://127.0.0.1:8081`, passing `RECORD`
           through. Pass its exit code through, and print the report's path.
    - `e2e/tests/smoke.spec.ts`: `/up` answers and the login page renders.

  Check: `./scripts/e2e.sh` passes the smoke test. Afterwards, `lsof -iTCP:8081 -iTCP:8099 -sTCP:LISTEN`
  prints nothing, and none of the PIDs it printed is still running.
  Commit: `test(e2e): add the end-to-end harness`
  Done: `./scripts/e2e.sh` seeded 12 users and passed the smoke test (2 passed, exit 0); afterwards `lsof` on 8081
  and 8099 printed nothing and its three PIDs were gone (no `php -S` left). Also refuses when `php artisan env`
  isn't `e2e`, the config is cached, or something already answers on 8081 or 8099. Report in `e2e/report/html/`.

- [x] **C4 Helpers and the recording contract.** `e2e/tests/helpers.ts`:
    - `login(page, n)` as `e2e-n@example.com`; `paste(page, text)`; `xsrfRequest(page, method, url, body)`
      for E10's forged request.
    - A fixture that fails any test whose console shows a CSP violation (E12).
    - Recording helpers, active only when `RECORD=1`: `pace(ms)`; `spotlight(testId, ms)` (an amber ring drawn
      with an injected style, removed afterwards); `chapter(id, fn)`, which wraps `test.step`, records
      `startMs` and `endMs` relative to the page's creation, and saves `screens/<id>.png`; and, after the page
      closes, `chapters.json` and `video.webm` written to `e2e/report/walkthrough/` exactly as "Walkthrough" in
      `a1-requirements.md` describes. Without `RECORD`, `chapter` is a plain `test.step`, and `pace` and
      `spotlight` do nothing.

  Check: `npx tsc --noEmit` in `e2e/`; the smoke test still passes.
  Commit: `test(e2e): add the helpers and the recording contract`
  Done: `tsc --noEmit` in `e2e/` clean; `./scripts/e2e.sh` smoke 2 passed through the helpers' fixture (CSP
  watcher on). `chapters.json` is an array of `{ id, startMs, endMs }`; step titles come from `narration.json`,
  so an unknown id throws. Recording mode itself first runs in Phase 4 (the tour needs the merged app).

- [x] **C5 The specs.**
    - `e2e/tests/tour.spec.ts`, tagged `@tour`, one serial test as `e2e-1`: the chapters `s1`–`s11` from the
      A3 walkthrough script, **using the ids from `e2e/walkthrough/narration.json`**, with an assertion in every
      chapter (the scenarios it covers are listed in "End-to-end suite"). In s2, `spotlight` each control the
      tour cards name, in their order.
    - `e2e/tests/edges.spec.ts`: E1, E7, E10's forged request and E12, each its own test with its own user.
    - Only the UI contract's test ids and A2's labels. No fixed sleeps: assertions wait up to 20 s for queue
      results.

  Check: `npx tsc --noEmit` in `e2e/`, and the smoke test still passes. The specs run in Phase 4.
  Commit: `test(e2e): add the tour and edge-case specs`
  Done: `tsc --noEmit` in `e2e/` clean; `./scripts/e2e.sh tests/smoke.spec.ts` 2 passed (the script now passes its
  arguments to Playwright). A full run, as expected before the merge: smoke passed; the tour logged in and stopped
  at s1 on the stub page; E1 reached `/watchlist`; E7 and E10 found no paste box; E12 found no CSP.

- [x] **C6 Gate.** Run the **AI review** (see "How the build is checked" in `README.md`) and fix what it
  confirms. Fill in `Finished:`, write the **Review brief** below, and add a Handover entry: "ready to merge".
  Commit: `docs(plan): hand over phase 3C at step C6`
  Done: AI review done in a fresh session; every confirmed finding fixed in its own commit (Review brief); specs
  updated for the add sheet; smoke 2 passed and nothing left running; `tsc --noEmit` in `e2e/` clean; `composer qa`
  green (162 tests). The scenarios themselves first run in Phase 4.

**Optional, only if ahead:** Should 3 (gitleaks in CI). Commit: `ci: scan for secrets`

## Review brief

Written at the gate, for the human who reviews this track before it's merged. The scenarios can't pass before
Phase 4 merges the other tracks, so **no spec except the smoke test has run green yet**; "runs in Phase 4" below
means that.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|
| `.github/workflows/ci.yml` | php, frontend and e2e jobs; actions pinned to SHAs; read-only token; superseded runs cancelled | A1 "Testing" (CI, audits), "End-to-end suite"; T15 | YAML parsed and read (no `actionlint`); both audits, and `e2e/`'s type check and audit, clean locally; first real run after the push in Phase 5 |
| `.github/workflows/tests.yml` (removed) | The kit's duplicate of the checks, on Node 22 | — | — |
| `e2e/rdap-mock/server.mjs` | The fake registry on `127.0.0.1:8099`: files by name lookup, 429, 500, 302, else an empty 404 | A1 "End-to-end suite", the fake-name table; V6 | C2's `curl` of all eight names and of `../`, raw and encoded |
| `e2e/rdap-mock/dns.json`, `domain/*.json` | The bootstrap pointing com, net, org at it; the Verisign fixture with only name, dates and statuses changed | A1 fake-name table; V3 (upper-case `ldhName`) | C2's `curl` (`ldhName` per name) |
| `scripts/e2e.sh` | Throwaway `.env.e2e`, fresh `e2e.sqlite`, the three processes, readiness wait, Playwright, stop all | A1 "End-to-end suite"; T13 (`APP_DEBUG=false`), T19 (own database and port, `127.0.0.1`) | Smoke run green, `lsof` empty after; run with `DB_DATABASE=/nonexistent/other.sqlite APP_DEBUG=true` exported still seeded `e2e.sqlite` (12 users); the guard refuses unless environment, connection, database file and debug are the run's |
| `e2e/package.json`, `package-lock.json`, `tsconfig.json`, `.gitignore` | Playwright 1.65.1 and TypeScript, pinned; type check | V15 | `npx tsc --noEmit` in `e2e/` |
| `e2e/playwright.config.ts` | Chromium only, no retries, list + HTML; recording mode: video, 1280×800, `slowMo` 250, `@tour` only | A1 "End-to-end suite", "Walkthrough" (recording mode) | Smoke run; recording mode runs in Phase 4 |
| `e2e/tests/helpers.ts` | `login`; `openAddSheet`, `closeAddSheet`, `paste`, `pasteAndReadProps` (waits for the sheet to close or stay open, from the answer); `xsrfRequest`; the CSP watcher (auto fixture); `pace`, `spotlight`, `chapter`, `chapters.json` and `video.webm` | A1 "Walkthrough" (the recording contract), "UI contract"; A3 D8 `AddSheet`; E12 | Smoke run (the CSP fixture is on); the rest runs in Phase 4 |
| `e2e/tests/smoke.spec.ts` | `/up` answers 200; the login page renders | C3 | `./scripts/e2e.sh tests/smoke.spec.ts`: 2 passed |
| `e2e/tests/tour.spec.ts` | s1–s11 with the narration's ids, through the add sheet; E2–E6, E8, E9, E10 (switching user), E11 | A3 walkthrough script; D3 `Queued`, `Ok`, `Expired`, `InRedemption`, `NotRegistered`, `Unknown`; D8 `AddSheet` (stays open with entries to fix, Esc closes, focus back on the trigger); A1 sorting; T4, T6, T9–T11 | Runs in Phase 4 (before the sheet update it logged in and stopped at s1 on the stub page) |
| `e2e/tests/edges.spec.ts` | E1, E7, E10's forged DELETE, E12, and the add sheet (a clean add closes it, summary on the page; Esc returns focus), each as its own user | A1 E1, E7, E10, E12; A3 D8 `AddSheet`; A2 "The add sheet"; T1, T9, T13, T17 | Runs in Phase 4 (before the sheet update E1 reached `/watchlist`, then stopped on the stub page) |

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected. `/security-review` couldn't run (it needs `origin/HEAD`, and nothing is pushed), so the reviewer
applied its method by hand.

- Medium (T19, T13): variables exported in the shell beat `.env.e2e`, so `migrate:fresh` could drop another
  database. Fixed in `ebd4ffb`: the script unsets every key it writes, plus `DB_URL`, and checks the effective
  environment, connection, database file and debug flag before touching anything. Shown by the run above;
  without the fix, `tinker` reported `/nonexistent/other.sqlite` and debug `true`.
- Medium-low: s10 read the rate-limit alert on the 302, before the followed GET rendered. Fixed in `3b39e23`:
  it waits for the followed GET and reads `rateLimitedFor` from its props. Runs in Phase 4.
- Low-medium: E11 accepted any limit up to 24. Fixed in `68d1bba`: outside recording, the tour counts its writes
  and asserts the refusal at exactly writes-per-minute + 1; recording keeps the tolerant loop. Runs in Phase 4.
- Low: the recording was saved before the CSP check. Fixed in `ba0ce61`: violations are a shared auto fixture and
  the recorder saves only a CSP-clean passing run. Checked by the smoke run; the ordering itself is reasoned from
  Playwright's teardown order, not tested.
- Low: s5 checked only one row. Fixed in `6f9ec19`: all eight rows must be checking in the props the add returned
  to; the on-screen check of one badge stays for the video. Runs in Phase 4.
- Low (T15, the gate): CI didn't type-check or audit `e2e/`. Fixed in `1823097`; both run clean locally.
- E8's payload split on its spaces, so "never runs" couldn't fail. The human chose
  `<img/src/onerror=window.__xss=1>.com`; fixed in `d6a9e9a`. Checked in Chromium that it is a working
  `<img onerror>` when set as HTML (without a CSP, `img[onerror]` exists and `window.__xss` is 1; with the app's
  `script-src`, `img[onerror]` exists and one CSP violation is logged), so each of s8's checks can fail.
- Also asked: s2 asserts each toured control visible before ringing it (`527328b`); the kit's duplicate
  `tests.yml` removed (`9b5a044`).
- After the review, the approved redesign moved the paste box into a side sheet: the specs follow it in
  `01d07ae` (type-checked; runs in Phase 4).
- Rejected: lower-casing the expected reasons (the copy deck is capitalised, and the page must match it word for
  word); the s2 spotlight list repeating the narration (the narration is frozen, and the list follows its order).
- Found by this session, not the review: the first guard piped `artisan env` into `grep -q`, which can fail under
  `pipefail` (`4a36769`, since replaced by the guard in `ebd4ffb`).

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

- `e2e/tests/tour.spec.ts:170` and `:174`: "Checking…" lasts only until the first poll, about 2 s after the add,
  and the fake registry answers at once. s4 now also closes the sheet before s5, so a recording has even less time
  to show the badge. The every-row check reads the props of the page the add returned to; it would fail if the
  worker finished a job in the few milliseconds between the add's commit and that page's query, which is unlikely
  but possible. If Phase 4 sees either, the fix is a fixed answer delay in the fake registry, which the plan
  doesn't have: the human's call.
- `e2e/tests/tour.spec.ts:47` and `:246`: the redirect row expects "(HTTP 302)", which assumes 3A keeps a 3xx
  status for the message; the dialog text follows A2's "Remove {n} domains?", while A1 words it "Remove 3 domains
  from your watchlist?".
- `e2e/tests/helpers.ts:156`–`:230`: recording mode has never run (it records only the tour, which needs the
  merged app). The video, `chapters.json` (an array of `{ id, startMs, endMs }`), the screenshots and the order in
  which the fixtures tear down are type-checked and reasoned, not proved. The add-sheet helpers above them are
  written from A1 and A2 only: the rebuilt page hasn't been seen.

## Open questions

- **Running the harness was refused.** **Answered by the human:** `./scripts/e2e.sh` and `RECORD=1 ./scripts/e2e.sh`
  are allowed by a rule in the local settings, with a guard before `migrate:fresh` that refuses unless
  `php artisan env` reports `e2e` (added in C3).
- **`E2eSeeder` didn't exist on this branch.** **Answered by the human:** it's a contract on `main`
  (`feat(contracts): seed the end-to-end users on main`), merged into `phase3/e2e` with `git merge main`.
- **The end-to-end users' password.** **Answered by the human:** `watchlist-demo` (`E2eSeeder::PASSWORD`), now in
  A1's "Demo data".

## Handover

- **2026-11-15 13:01.** Last step: C2. Next: C3; its files are written but **not committed**: `e2e/package.json`
  and `package-lock.json` (Playwright 1.65.1, TypeScript 5.9.3, the root's version), `e2e/.gitignore`,
  `e2e/tsconfig.json` (needed for `npx tsc --noEmit`; its `node` types come from the root install),
  `e2e/playwright.config.ts`, `e2e/tests/smoke.spec.ts` and `scripts/e2e.sh`. Static checks pass (`bash -n`,
  `tsc --noEmit` in `e2e/`, `vp check`); the script itself hasn't run (Open questions). Surprises: Playwright's
  HTML reporter clears its folder when it writes, so the report goes to `e2e/report/html/` and test results to
  `e2e/report/test-results/`, which keeps `e2e/report/walkthrough/` safe; Playwright's screenshot option has no
  `retain-on-failure`, so `only-on-failure`; `artisan serve` moves to the next port when 8081 is taken, so the
  script refuses while anything answers on 8081 or 8099; the server, worker and registry logs go to
  `e2e/report/logs/`, which CI uploads on failure. Nothing left running (`lsof` on 8081 and 8099 empty).
- **2026-11-15 13:30.** Last step: C5. Next: C6, the AI review in a fresh session, then the Review brief and
  `Finished:`. Gate conditions met: `./scripts/e2e.sh tests/smoke.spec.ts` 2 passed and nothing listening on 8081
  or 8099 afterwards; `tsc --noEmit` in `e2e/` clean; CI file read and parsed; `composer qa` green (162 tests).
  Surprises: the guard before `migrate:fresh` first piped `artisan env` into `grep -q`, which can fail under
  `pipefail`, fixed in its own commit; in recording mode "Checking…" is visible only until the first poll, about
  2 s after the add, so s4 pauses briefly and s5 asserts at least one row checking (see Least sure about).
- **2026-11-15 13:58.** AI review findings fixed, each in its own commit, and the E8 payload updated after
  merging `main`; Review brief written. C6 stays unticked and `Finished:` empty: the add-form sheet redesign
  (A1 and A2 on `main`, new test ids) still needs the tour updated in one more commit. Checks: smoke 2 passed,
  nothing on 8081 or 8099 after; `tsc --noEmit` in `e2e/` clean; `composer qa` green (162 tests).
- **2026-11-15 14:00.** Last step: C6. **Ready to merge.** Merged `main` with the add-sheet redesign and updated
  the specs for it (`01d07ae`); C6 ticked, `Finished:` filled. Checks: smoke 2 passed, nothing on 8081 or 8099
  after; `tsc --noEmit` in `e2e/` clean; `composer qa` green (162 tests). For Phase 4: the scenarios have never run
  against a real page; open the Review brief's least-sure places first, and correct the narration for s2–s5 and
  s10 to match the recording.
