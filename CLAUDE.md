# CLAUDE.md: domain-watchlist

A small Laravel app: a per-user watchlist of domains, added in bulk and checked over RDAP by a queued
worker, with expiry warnings. It is a public repo, and the reviewer reads the code and the commit history.

## Source of truth

- `docs/plan/README.md`: the stages, the phases, the parallel tracks, the gates, and how to run, hand over and
  continue.
- `docs/plan/a1-requirements.md`: what to build (user stories, scope, behaviour, rate limits, data model, the
  end-to-end and walkthrough designs, the UI contract).
- `docs/plan/a2-ux-ui-design.md`: the screens, their states, the badges and the **copy deck** (every message,
  word for word).
- `docs/plan/a3-flows-and-states.md`: the flows and state machines the code must follow, and the walkthrough
  script.
- `docs/plan/phase-*.md`: the steps, checks and file ownership for each phase.
- `docs/security.md`: the threats T1–T20, each with a control and a proof.

Follow them. If something in them is wrong or impossible, stop and say so instead of working around it. The
code follows the state machines in A3; if it needs a state or transition that isn't drawn there, stop and ask.

## Walkthrough

- Record only in the end-to-end run, with the fake registry and `e2e-…@example.com` users.
- An explanation describes what the video shows. If they differ, correct the narration, never the run.
- If a `code` entry names a symbol the merged code calls something else, correct the narration; never rename
  the code to match it.

## Security first

- Security outranks features. Never cut a threat's proof to save time; cut a Should item instead.
- Before starting a step, find it in the "Where each threat is handled" table in `docs/security.md`. A step that
  builds a threat's control isn't done until that threat's proofs pass.
- If you notice a threat that isn't in `docs/security.md`, stop and tell me before writing code for it.

## How to work

- Work on one phase file at a time, from its first unticked step. One step = one commit, using the exact
  message from the plan.
- In that same commit, tick the step's checkbox and add a one-line `Done:` note with the evidence.
- Fill in the phase's `Started:` and `Finished:` lines.
- Before each commit, run the step's check (usually `composer qa`). Never commit with a failing check.
- In Phase 3, edit **only the files your track owns**. If you need another file, stop and ask.
- At a Phase 3 gate, write the **Review brief** honestly: name the places you're least sure about, list every
  AI review finding with its fix or the reason it was rejected, and never list a test as proof of something it
  doesn't assert.
- Stop at every step marked **[you]**, at every phase gate, and tell me exactly what to check.
- If a check fails twice after fixes, stop and explain what you tried. Write blockers under **Open questions**.
- Stop only at a step boundary. Before stopping, add a **Handover** entry to the phase file and commit it.
- When continuing: `git status`, `git log -5`, then read the latest Handover entry before doing anything.
- Stage files by name. Never `git add -A`, never force-push, never rewrite history.

## Code rules

- `declare(strict_types=1)` everywhere; PER coding style; PHPStan at max level with no baseline.
- `App\Watchlist` and `App\Rdap\RdapDomainParser` stay pure: no facades, no HTTP, no database.
- Validate input once, at the Form Request, with sizes capped before parsing. Never `Request::all()`.
- No raw SQL (`DB::raw`, `whereRaw`, `orderByRaw` and the rest). No `dangerouslySetInnerHTML`.
- Explicit `$fillable`; `user_id` and result columns are never mass-assignable.
- Failure reasons come from the `LookupFailure` enum, never from exception messages.
- Every limit's number lives in `config/watchlist.php`, and every limit has a test.
- End-to-end tests never reach a real registry; each scenario logs in as its own seeded user; no fixed
  sleeps: wait for what the page shows.
- The `RDAP_*` override variables are honoured only outside production (T19). Never weaken that guard to
  make a test pass.
- Tests in the same commit as the code. Unit tests for pure logic, feature tests for HTTP.
- Tests never touch the network: `Http::preventStrayRequests()` is on; use `Http::fake` and the fixtures.
- Fixtures are real RDAP responses, edited only in the fields a test needs.
- Jobs: assert dispatching with `Queue::fake`; test outcomes by running the job's `handle()` with `Http::fake`.
- Every query for watched domains starts from the signed-in user's relation, never from `WatchedDomain::query()`.
- Functions under 50 lines; at most 3 levels of nesting; early returns.
- No new packages, interfaces or abstractions beyond the plan.
- Comments explain only a non-obvious why.
- Never log a raw RDAP response body or any user data beyond an id.

## Public-repo hygiene

- No real email addresses except `@example.com`; no local paths (`/Users/...`); no company or client names;
  no secrets or `.env` files.
- Seed only the domains listed in `docs/plan/a1-requirements.md`.
