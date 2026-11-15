# Phase 4: Integrate, verify, record, review

Merge the four tracks, then check the whole: automated first (the end-to-end suite, the sabotage checks, the
failure drills and the ground truth), then a review by hand on the walkthrough page. The results recorded here
become the README's "How I checked it works".

Owner: the main session, in the main checkout, which is also the integrator: it alone changes frozen files.
Time box: **45 minutes**, 20 of them for the review.
Started:
Finished:

**Exit gate:** merged `main` passes `composer qa` and `node --test e2e/walkthrough/`; the end-to-end suite is
green **twice in a row**; every sabotage check is caught; the drills and the ground truth are recorded below;
the walkthrough is recorded; **the review is done**: every step, every dashed state and every file under Review
directly has been checked, and every finding is fixed and recorded below.

## Steps

- [ ] **4.1 Merge**, in this order, running `composer qa` after each:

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

- [ ] **4.2 The demo.** `php artisan migrate:fresh --seed`, then `composer dev`. **[you]** Log in as
  `demo@example.com`: the seeded domains go from "Checking…" to real results. Paste 10 entries, some invalid.
  Remove two. Log in as `other@example.com`: a separate list. Stop `composer dev`.

- [ ] **4.3 The end-to-end suite.** `./scripts/e2e.sh` (`composer qa` in 4.1 built the assets). Fix each failure
  in its own commit (`fix(<area>): …`) and re-run. Once it's green, run it **once more**, to catch flaky tests.
  Record the result below.

- [ ] **4.4 Sabotage checks.** For each row: break it, run the named checks, confirm they go **red**, then
  revert with `git checkout -- .`. Never commit a break. If nothing goes red, the check is too weak: strengthen
  it (commit `test(<area>): …`) and record that.

- [ ] **4.5 Failure drills** on the demo:
    - Turn the network off and add a domain → "Unknown", with "no answer" as the reason (or "no lookup server"
      if the bootstrap file wasn't cached yet), while the other rows keep their data. Turn the network on, and a
      newly added domain is checked normally.
    - Run `php artisan serve` without a worker and add 3 domains → they wait on "Checking…". Start
      `php artisan queue:work` in a second terminal → they complete.

- [ ] **4.6 Ground truth.** For each seeded registered domain, compare the app's expiry date with the
  registry's, e.g. `curl -s <base>domain/google.com | jq -r '.events[] | select(.eventAction=="expiration") |
  .eventDate'`.

- [ ] **4.7 Record the walkthrough.**
    1. In `e2e/walkthrough/narration.json`, fill in each step's `tests` and every `stateProofs` entry from the
       review briefs. Where a `code` symbol has a different name in the merged code, correct the narration;
       never rename the code to match it. Commit: `docs(walkthrough): point the narration at the tests`
    2. `./scripts/walkthrough.sh`. If the builder refuses, fix what it names (usually the narration), commit,
       and run `./scripts/walkthrough.sh --build-only`.

  Commit: `docs(walkthrough): record the walkthrough`

- [ ] **4.8 The review.** **[you]** Open `docs/walkthrough/index.html` and turn on "Pause before each step".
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

- [ ] **4.9 Record and clean up.** Fill in the Results. Remove the worktrees (`git worktree remove ../dw-core`,
  and the same for the other three) and delete the merged branches (`git branch -d phase3/core` and so on).
  Commit: `docs(plan): record the verification results`

**Optional, only if ahead:** Should 1, Refresh selected with the 5-minute cooldown (a new route on `main`, then
the button). Commit: `feat(watchlist): refresh selected domains`

## Results

### Tests

| Suite | Count | Result |
|---|---|---|
| Unit | | |
| Feature | | |
| Arch | | |
| End-to-end, run 1 | | |
| End-to-end, run 2 | | |

### Sabotage checks

| Break | Expected to fail | Went red? | Notes |
|---|---|---|---|
| Query all domains instead of the user's own (`destroy` and the presenter) | PHPStan (direct `WatchedDomain` query); B4 and B5 isolation tests; E10 | | |
| `<` becomes `<=` in `HealthClassifier` | the 0-days boundary test | | |
| `withoutRedirecting()` removed from `RdapClient` | the 302 test, E4 | | |
| `mb_strtolower` instead of `strtolower` in `DomainName` | the Kelvin-sign test | | |
| The 5,000-character cap removed from `AddDomainsRequest` | the oversized-paste test, E7 | | |
| `RateLimited` removed from the job's middleware | the registry-limit test | | |
| The T19 environment check removed from `RdapBootstrap` | the production-guard test | | |
| The controller calls `RdapClient` directly | the arch test: the web app never calls a registry | | |

### Failure drills

| Drill | Expected | Observed |
|---|---|---|
| Network off | Unknown, with the reason; other rows keep their data | |
| No worker, then a worker started | Rows wait on "Checking…", then complete | |

### Ground truth

| Domain | App: expires | Registry: expiration | Match |
|---|---|---|---|
| | | | |

### Walkthrough

| Item | Value |
|---|---|
| Video length | |
| Steps whose explanation was corrected to match the video | |
| Code links the builder resolved | |
| D3 states shown in the video / reached only by tests | |
| Files under Review directly | |
| Only fake data visible (T20) | |

### Findings

Everything the gates, the AI reviews, the review briefs, the sabotage checks and the review caught. The README's
"How I checked it works" takes its "what this caught" from here.

| # | Found by | What was wrong | Fix commit | Test added |
|---|---|---|---|---|

### Review

| Item | Checked | OK? | Finding # |
|---|---|---|---|
| s1 … s11, one row each | video, states, code, tests | | |
| State: Looking up (tests only) | its tests | | |
| State: Expiring soon (tests only) | its tests | | |
| File: each one under Review directly | read | | |

## Open questions

## Handover
