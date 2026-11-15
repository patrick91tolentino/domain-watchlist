# Phase 3C: End-to-end track

CI, the fake registry, and the end-to-end harness and specs, including the tour that the walkthrough records.
Everything runs on the host, with no containers. The specs can't pass until Phase 4 merges the other tracks;
this track proves the harness works and that the specs type-check.

Owner: the **end-to-end** session, in worktree `../dw-e2e`, branch `phase3/e2e`. Time box: **50 minutes**, the
last 8 for the AI review.
Started: 2026-11-15 12:53
Finished:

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

- [ ] **C6 Gate.** Run the **AI review** (see "How the build is checked" in `README.md`) and fix what it
  confirms. Fill in `Finished:`, write the **Review brief** below, and add a Handover entry: "ready to merge".
  Commit: `docs(plan): hand over phase 3C at step C6`

**Optional, only if ahead:** Should 3 (gitleaks in CI). Commit: `ci: scan for secrets`

## Review brief

Written at the gate, for the human who reviews this track before it's merged.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected:

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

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
