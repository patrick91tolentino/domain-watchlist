# Build plan: Domain Watchlist

The map and the runbook. Read this first, then the file you're working on.

## Two stages

**Stage A, understand and design**, is done before the clock starts and reviewed by a human. It's the first
commit, so the history shows design came before code.

| Step | File | Decides |
|---|---|---|
| A1 | [a1-requirements.md](a1-requirements.md) | The problem, users, user stories with acceptance criteria, glossary, scope, behaviour rules, rate limits, data model, the end-to-end and walkthrough designs, the UI contract |
| A2 | [a2-ux-ui-design.md](a2-ux-ui-design.md) | Journeys, layout, every screen state, status badges, the copy deck, interaction and accessibility |
| A3 | [a3-flows-and-states.md](a3-flows-and-states.md) | The flows and the state machines (a watched domain, a check job, the page), and the walkthrough's script and diagram |
| | [../security.md](../security.md) | Threats T1–T20, each with a control and a proof |

**Stage B, build**, is timed. It builds the system part by part, with unit tests at every step, then
end-to-end tests over the whole, then the recorded walkthrough, then a review by hand on the walkthrough page.

```
Phase 0  Pre-flight ................................ before the clock   tools, Chromium, repo
Phase 1  Setup ..................................... 0:00–0:15          starter kit and quality gates
Phase 2  Contracts and data validation ............. 0:15–0:35          real data checked, shared files, input rules
Phase 3  Build, part by part, in parallel .......... 0:35–1:25          4 sessions, one git worktree each
           3A Core          lookups, health rules, the queued job           unit + job tests
           3B Web           headers, limits, endpoints, the page, seeders   feature tests
           3C End-to-end    CI, the fake registry, the end-to-end specs     harness smoke test
           3D Walkthrough   the walkthrough builder and review page         builder unit tests
           each track ends with an AI review and a review brief
Phase 4  Integrate, verify, record, review ......... 1:25–2:10          merge; end-to-end twice; sabotage; walkthrough; review
Phase 5  Handover .................................. 2:10–2:25          README, Pages, push, fresh clone
```

| Phase | File | Exit gate: all must pass before the next phase starts |
|---|---|---|
| A | A1–A3 and the security model | **[you]** reviewed: each file's Review gate |
| 0 | [phase-0-preflight.md](phase-0-preflight.md) | Tools present, Chromium for Playwright installed, the Claude account chosen, repo created, plan files in place |
| 1 | [phase-1-setup.md](phase-1-setup.md) | `composer qa` green on the starter kit with every quality gate |
| 2 | [phase-2-contracts.md](phase-2-contracts.md) | `composer qa` green with the contracts; input validation tested with the attack datasets; real fixtures checked by a test; `validation.md` complete |
| 3A | [phase-3a-core.md](phase-3a-core.md) | `composer qa` green in its worktree |
| 3B | [phase-3b-web.md](phase-3b-web.md) | `composer qa` green in its worktree; the page reviewed by a human against A2 |
| 3C | [phase-3c-e2e.md](phase-3c-e2e.md) | The end-to-end harness runs its smoke test; the specs type-check; the CI file checked |
| 3D | [phase-3d-walkthrough.md](phase-3d-walkthrough.md) | The builder's unit tests pass; the page builds from the sample data and its review panels work |
| 4 | [phase-4-verify.md](phase-4-verify.md) | Merged `main` green; **end-to-end suite green twice**; every sabotage check caught; the walkthrough recorded; **the review done**: every step, state and changed file checked, every finding fixed |
| 5 | [phase-5-handover.md](phase-5-handover.md) | Pushed; CI green; the walkthrough live on GitHub Pages; a fresh clone runs the demo and the end-to-end suite |

Every Phase 3 gate also needs the track's AI review and its review brief (see "How the build is checked").

## How the build is checked

Three layers. Passing tests aren't enough on their own: the code is also reviewed, first by a fresh Claude
session, then by a human.

**1. Automated, on every commit.**
- Every step has a check: unit tests for pure logic, feature tests for HTTP and jobs, builder tests for the
  walkthrough. `composer qa` runs the coding style, PHPStan at max, the tests (the architecture tests included)
  and the frontend checks, and nothing is committed while it's red.
- Every phase has a gate.
- Once the parts are merged, the end-to-end suite runs twice, to catch flaky tests, and the sabotage checks break
  the code on purpose to prove the checks notice. CI runs the checks, the audits and the end-to-end suite on every
  push.

**2. AI review, at each Phase 3 gate.** A **new** Claude session in the track's worktree, so the reviewer
doesn't share the author's context, runs `/code-review` (correctness, plus reuse, simplification and
efficiency) and `/security-review` on the track's changes against `main`. The track's own session fixes each
confirmed finding in its own commit, with a test that would have caught it, and lists every finding in its
review brief, with its fix or the reason it was rejected.

**3. By hand, visually, in Phase 4.** The walkthrough page doubles as the review tool:
- the video, a chapter per step, with "Pause before each step", so the reviewer predicts each step before
  seeing it;
- beside it, the flow diagram and the watched-domain state machine (D3), highlighting where the video is now;
  a click on a box or a state jumps the video there;
- for each step, a short explanation, the code that does it and the tests that prove it;
- the states the video can't show (Looking up, Expiring soon), each with the test that proves it;
- **Review directly**: every file changed since the starter kit that no step shows.

The builder refuses to build when this map is incomplete or stale (see "The review map" in A1), so the review
can't silently skip a state or a file.

**Review briefs.** Each Phase 3 track ends by writing one in its phase file: a line per file it changed (what it
does, the A1 rule or A3 state it implements, the test that proves it), its AI review findings, and up to three
places it's least sure about. The integrator reads it before merging that track and opens those places first.

### What's checked, and how

| Concern | Automated | AI review | By hand |
|---|---|---|---|
| Security | The proofs for T1–T20 in `docs/security.md`, as tests; PHPStan bans raw SQL, `Request::all()` and direct `WatchedDomain` queries outside the job and seeders; `react/no-danger`; dependency audits; the sabotage checks; E7, E8 and E10–E12 | `/security-review` | The review page; the CSRF check in 5.2 |
| Architecture | Pest arch tests: the presets, strict types, the pure domain logic, and the web app never calling a registry; PHPStan at max; one owner per file in Phase 3 | `/code-review` | The code behind each step, against A1's rules and A3's state machines |
| Efficiency | Strict models, so lazy loading (N+1) throws in tests; the page runs the same number of queries with 1 row as with 200; polling runs only while a check is pending and fetches only `domains` | `/code-review` | — |
| Duplication and simplicity | — | `/code-review` | The code behind each step; Review directly |
| Design | The copy-deck test; the end-to-end specs use A2's labels and test ids | — | A2's review gate; the 3B page review with A2's accessibility checklist; the review page |

Every finding, from a gate, an AI review, a sabotage check or the review, is fixed in its own commit with a test
that would have caught it, and recorded in Phase 4's Findings table. The README's "How I checked it works" is
written from that table.

## Why four tracks can run in parallel

**Contracts first, one owner per file.** Phase 2 writes every file that more than one track needs: config,
enums, value objects, the schema and model, routes, rate limiters, stubs for the job and the health rules, the
UI contract (the page's props type and test ids), and the walkthrough's narration. In Phase 3, each track
creates or edits **only the files it owns**, listed at the top of its phase file. No two tracks touch the same
file, so the merges in Phase 4 have no conflicts.

If a track needs a change to a file it doesn't own, it **stops and asks**. The change is made once, on `main`,
and the tracks pull it (`git merge main`).

Until Phase 4, the tracks see each other's work only through the contracts. 3B's page shows "Checking…" because
3A's job is still a stub; 3C's scenarios can't pass yet; 3D builds its page from sample data. That's expected.

## Running a session

**Phases 1, 2, 4 and 5** run in the main checkout. Paste:

> Read `CLAUDE.md` and `docs/plan/README.md`. Then execute `docs/plan/phase-N-….md` from its first unticked
> step. Stop at every **[you]** step and at the phase gate.

**Phase 3** starts once the Phase 2 gate passes. In the main checkout:

```sh
git worktree add ../dw-core        -b phase3/core
git worktree add ../dw-web         -b phase3/web
git worktree add ../dw-e2e         -b phase3/e2e
git worktree add ../dw-walkthrough -b phase3/walkthrough
```

Then open four terminals, one per worktree, run `claude` in each, and paste, with that track's file:

> Read `CLAUDE.md`, `docs/plan/README.md` and `docs/plan/phase-3a-core.md`. You are the **core** track. Edit
> only the files this track owns. Execute from the first unticked step. Stop at every **[you]** step, at the
> gate, and whenever you need a file you don't own.

The human watches five things in Phase 3: the 3B page review, the 3C smoke test, the 3D sample page, each
track's review brief, and any "I need a file I don't own" message.

## Progress, handover and continuing

- **Progress lives in the repo.** Every step is a checkbox. A session ticks it **in the same commit** that
  completes the step and adds a one-line `Done:` note with the evidence (test counts, a measured value). Git
  history is the progress record; nothing depends on a session's memory.
- **Phase times:** each phase file has `Started:` and `Finished:` lines at the top. The session fills them in.
  The README's time section is built from them.
- **Stopping:** a session stops only at a step boundary; steps are 10 minutes or less. Before stopping, it adds
  an entry under **Handover** at the bottom of its phase file (time, last step done, next step, anything
  surprising, open questions) and commits it: `docs(plan): hand over phase N at step N.M`.
- **Continuing:** any new session, in the same checkout or worktree:

  > Read `CLAUDE.md` and `docs/plan/README.md`. Continue `docs/plan/<phase file>` at its first unticked step.
  > First run `git status` and `git log -5`. If there are uncommitted changes, finish or revert the step they
  > belong to before starting the next one. Read the latest Handover entry.

- **Blocked:** write the question under **Open questions** in the phase file, stop, and tell the human. Never
  work around the plan.
- **Long sessions:** when a session's context gets long, hand over and start a fresh session with the
  continue prompt. That's cheaper and safer than pushing on.

## Timekeeping and cutting

The clock starts with Phase 1's first commit. Stage A and Phase 0 aren't on the build clock: they write no
code. They're still reported: the README gives the hours spent on Stage A and on any practice run, then
Stage B's real times, and says plainly that Phase 3 ran four Claude sessions in parallel.

The plan is about 2 hours 25 minutes with no slack. If a phase runs over, cut in this order: the Should items →
the failure drills (keep the sabotage checks) → the screenshot → the arch purity rule (keep the presets).
**Never cut a threat's proof, an AI review or the Phase 4 review**; if one can't be finished, the README says
which one and why.

## Files

| File | Owns |
|---|---|
| `a1`–`a3` | What, how it looks, how it moves |
| [../security.md](../security.md) | Threats, controls, proofs |
| `phase-*.md` | Steps, checks, file ownership, gates, review briefs (Phase 3), Handover and Open questions |
| [validation.md](validation.md) | Facts checked against real data in Phase 2 |
