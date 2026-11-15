# Domain Watchlist

[![CI](https://github.com/patrick91tolentino/domain-watchlist/actions/workflows/ci.yml/badge.svg)](https://github.com/patrick91tolentino/domain-watchlist/actions/workflows/ci.yml)

Paste a list of domains, and a background worker looks each one up at its registry over RDAP, the public,
structured successor to WHOIS. The page fills in each expiry date and status as the answers arrive, most urgent
first, so a lapsing domain is noticed before it's lost.

**[Walkthrough](https://patrick91tolentino.github.io/domain-watchlist/walkthrough/)** ·
[Run it](#run-it) · [How I built it](#how-i-built-it) · [How I checked it works](#how-i-checked-it-works) ·
[The plan](docs/plan/) · [Security model](docs/security.md) · [Notes](docs/notes.md)

![The watchlist, signed in as demo@example.com, with the seeded domains checked](docs/screenshot.png)

> [!TIP]
> **[Watch the walkthrough](https://patrick91tolentino.github.io/domain-watchlist/walkthrough/)**: a recorded run
> of the main flow, a chapter per step, with the flow diagram and the state machine following the video, and the
> code and the tests behind each step. It also works opened as a local file, `docs/walkthrough/index.html`.

```mermaid
flowchart LR
    paste(["Paste a list"]) --> rows["Rows saved:<br/>Checking…"]
    rows --> queue[("Queue")]
    queue --> worker["Worker"]
    worker -.->|"which registry?"| iana["IANA's RDAP<br/>bootstrap file"]
    worker -->|"RDAP lookup"| registry["The .com, .net<br/>and .org registries"]
    worker --> page["Expiry and status,<br/>most urgent first"]
```

## Requirements

| You need                    | Details                                                                                                                                                                                                                                                |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **PHP 8.5**                 | With `pdo_sqlite` and `intl`, plus Laravel's usual extensions (`mbstring`, `openssl`, `fileinfo`, `tokenizer`, `ctype`, `dom` and `xml`), normally bundled.                                                                                            |
| **Composer 2**              |                                                                                                                                                                                                                                                        |
| **Node.js 26** and npm      | As in CI.                                                                                                                                                                                                                                              |
| **git**                     | For the end-to-end suite, **bash** and **curl** too.                                                                                                                                                                                                   |
| **Network access**          | To IANA's RDAP bootstrap file and the .com, .net and .org registries, for the demo's real lookups (and for the installs). The tests and the end-to-end suite reach no registry: the tests fake every request, and the suite has its own fake registry. |
| **Free ports**              | 8000 (the app) and 5173 (Vite's default) for `composer dev`; 8081 and 8099 for the end-to-end suite, which refuses to start while anything answers on them.                                                                                            |
| **Playwright and Chromium** | For the end-to-end suite and the walkthrough only: the locked Playwright (1.65.1) and its Chromium, installed once in `e2e/` ([below](#end-to-end-suite)).                                                                                             |

> [!NOTE]
> **No database server, Redis or Docker:** SQLite, with the queue, the cache and the sessions in the database.

## Run it

```sh
composer setup   # install, .env, app key, migrate and seed, build the assets
composer dev     # the app on http://127.0.0.1:8000, a queue worker, the log tail and Vite
```

Open `http://127.0.0.1:8000` and log in as one of the local demo users, each with their own list:

| Email               | Password         |
| ------------------- | ---------------- |
| `demo@example.com`  | `watchlist-demo` |
| `other@example.com` | `watchlist-demo` |

The worker looks up the seeded domains as soon as `composer dev` starts, within seconds, so by the time you log
in they usually show their results; a domain you add shows "Checking…" until its answer arrives. Stop the demo
with Ctrl+C. Reset with `php artisan migrate:fresh --seed`.

### End-to-end suite

```sh
(cd e2e && npm ci && npx playwright install chromium)   # once
./scripts/e2e.sh                                        # then, from the root
```

Stop `composer dev` first: the script refuses while Vite's dev server runs, since the page would load its assets
instead of the build. It runs a throwaway copy of the app on `127.0.0.1:8081`, with its own database, a queue
worker and a fake registry, so it never reaches a real one. It refuses to start until `npm ci` has run in `e2e/`,
so it only ever runs the locked Playwright.

## How I built it

```mermaid
flowchart LR
    A["Stage A<br/>the plan"] --> P0["0 Pre-flight"] --> P1["1 Setup"] --> P2["2 Contracts"]
    core["3 Core<br/>+ AI review"]
    web["3 Web<br/>+ AI review"]
    e2e["3 End-to-end<br/>+ AI review"]
    walk["3 Walkthrough<br/>+ AI review"]
    P4["4 Integrate, verify,<br/>record, review"]
    P2 --> core & web & e2e & walk --> P4 --> P5["5 Handover"]
```

### The plan first

**Stage A**, before the clock. It's the first commit, so the history shows the design came before the code:

- [the requirements](docs/plan/a1-requirements.md);
- [the UX and UI design](docs/plan/a2-ux-ui-design.md), with every message written out;
- [the flows and state machines](docs/plan/a3-flows-and-states.md);
- [the threat model](docs/security.md): twenty threats, each with a control and a proof.

All of it but the threat model is in [`docs/plan/`](docs/plan/).

### Then the build

**Stage B**, timed: contracts first, every file more than one part needs, with one owner per file; then four parts
in parallel (core, web, end-to-end and walkthrough), each ending with an AI review; then integration and
verification; a gate at every phase.

The plan asks for four Claude sessions in parallel. Here they were four subagents run by one orchestrating Claude
session, each in its own git worktree, plus a fresh reviewer subagent per part.

### Time

Stage A and the practice runs weren't timed, so only the build is counted below: 15 November 2026, from each
phase's `Started` and `Finished`.

| Phase                               | Plan           | Started | Finished | Took                                        | Against the plan   |
| ----------------------------------- | -------------- | ------- | -------- | ------------------------------------------- | ------------------ |
| 0 Pre-flight (before the clock)     |                | 11:42   | 11:49    | 7 min                                       |                    |
| 1 Setup                             | 15 min         | 11:50   | 12:02    | 12 min                                      | 3 min under        |
| 2 Contracts and data validation     | 20 min         | 12:21   | 12:46    | 25 min                                      | 5 min over         |
| 3 Four parts in parallel            | 50 min         | 12:53   | 14:45    | 1 h 52 min                                  | **1 h 2 min over** |
| 4 Integrate, verify, record, review | 45 min         | 14:47   | 16:08    | 1 h 21 min                                  | **36 min over**    |
| 5 Handover                          | 15 min         | 16:10   | TODO     | TODO                                        | TODO               |
| **Total**, from 11:50               | **2 h 25 min** |         |          | **TODO** (4 h 18 min to the end of Phase 4) | TODO               |

```mermaid
gantt
    title The build on 15 November 2026, phases 0 to 4
    dateFormat HH:mm
    axisFormat %H:%M
    todayMarker off
    section Phases 0–2
    0 Pre-flight            : 11:42, 11:49
    1 Setup                 : 11:50, 12:02
    2 Contracts             : 12:21, 12:46
    section Phase 3 parts
    Core (55 min)           : 12:53, 13:48
    End-to-end (1 h 7 min)  : 12:53, 14:00
    Walkthrough (1 h 10 min): 12:53, 14:03
    Web (1 h 52 min)        : 12:53, 14:45
    section Phase 4
    4 Integrate and verify  : 14:47, 16:08
```

It ran well over the plan, for three reasons:

- **A redesign.** After my first look at the page in Phase 3, I asked for a different design: light only, adding
  in a side sheet, a landing page and a logo. The design document was amended and approved first, with the
  mockup in [`docs/design/`](docs/design/); then the web part rebuilt the page and the end-to-end specs followed
  it. Phase 3 waited on it: the web part finished last, at 14:45.
- **Waiting for me.** Every step marked for a human waits for one: the reviews, the demo in Phase 4, and each
  phase gate, which is where the gaps between phases come from.
- **Permission detours.** My settings deny `php artisan migrate:fresh` to Claude, so I ran it, or Claude ran an
  equivalent; the end-to-end script and a merge from `main` were refused until I allowed them.

**Cut for time:** the Should items. The first, refreshing selected domains, was cut, the first cut the plan
names, so the four after it weren't started.

### Where it departs from the plan

Each was my decision, and each is recorded in the phase files.

| What changed                                                                                                                                                        | Why                                                                          |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| The seeders' check ran `migrate --seed`, then `db:seed` again, on a scratch database, instead of `migrate:fresh --seed` twice.                                      | My settings deny `migrate:fresh` to Claude.                                  |
| The test fixtures are real registry responses, edited only in the fields a test needs, except that their email addresses were replaced with `redacted@example.com`. | The repo is public.                                                          |
| The security headers are global middleware.                                                                                                                         | So redirects, 429s, 404s and `/up` carry them too.                           |
| The XSS scenario's payload is `<img/src/onerror=window.__xss=1>.com`, with no spaces.                                                                               | The first one split into several entries, so its "never runs" couldn't fail. |

## How I checked it works

Three layers, then what they caught.

| Layer         | What ran                                                                                                           |
| ------------- | ------------------------------------------------------------------------------------------------------------------ |
| **Automated** | `composer qa` before every commit, the end-to-end suite, sabotage checks, ground truth, drills                     |
| **AI review** | A fresh Claude subagent's `/code-review` at the end of each part, with `/security-review`'s method applied by hand |
| **By hand**   | Two looks at the page, the demo, and the review on the walkthrough page                                            |

### Automated

| Check                                       | Result                                                                                                                                                                                                                    |
| ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **`composer qa`**, before every commit      | 324 PHP tests (133 unit, 182 feature, 9 architecture), PHPStan at its maximum level with no baseline, and the frontend checks.                                                                                            |
| **Walkthrough builder**                     | 57 tests.                                                                                                                                                                                                                 |
| **End-to-end suite**                        | 9 Playwright tests covering scenarios E1–E12, in Chromium, against the real app, a real worker and the fake registry. Passed twice in a row locally; CI runs it on every push, with the checks and the dependency audits. |
| **Sabotage checks**                         | 8 breaks on purpose (below): all eight turned a check red, one only after a new test.                                                                                                                                     |
| **Ground truth**                            | The expiry dates of the seven registered demo domains matched their registries to the second; the random name gets a 404 from its registry and shows Not registered.                                                      |
| **Drill: no worker**                        | New rows wait on "Checking…" and complete once one starts.                                                                                                                                                                |
| **Drill: no network**, simulated at the app | The new domain showed Unknown, "No answer within 5 seconds", and the other rows kept their data.                                                                                                                          |

The network drill was simulated, with the registries behind a closed local port, because turning the network off
would also have cut off the Claude session running it.

| Sabotage: the code broken on purpose | Caught?                  |
| ------------------------------------ | ------------------------ |
| Querying every user's rows           | ✅                       |
| `<=` for `<` at the expiry boundary  | ✅                       |
| Following redirects                  | ✅                       |
| `mb_strtolower`                      | ⚠️ Only after a new test |
| No paste cap                         | ✅                       |
| No registry rate limit               | ✅                       |
| No production guard                  | ✅                       |
| The controller calling a registry    | ✅                       |

### AI review

At the end of each part, a fresh Claude subagent that hadn't written it ran `/code-review` on its changes.
`/security-review` couldn't run on a repo that had never been pushed (it needs `origin/HEAD`), so each reviewer
applied its method to the diff by hand instead. Each confirmed finding was fixed in its own commit, with a test where one could catch it; each rejected
one is listed in the part's review brief with the reason.

### By hand

- I looked at the page twice in Phase 3, before and after the redesign.
- I ran the demo.
- I reviewed the [walkthrough](https://patrick91tolentino.github.io/domain-watchlist/walkthrough/) with "Pause
  before each step": each step's video, states, code and tests; the two states only tests reach; and the 79
  changed files no step shows. `./scripts/walkthrough.sh` records it again.

### What they caught

All 60 findings are in the [Findings table](docs/plan/phase-4-verify.md#findings), with their fix commits and
tests. The main ones:

**The AI reviews**, in Claude's code. 22 findings were rejected, with reasons.

- The 256 KB cap on a registry answer applied only after the whole body was in memory (328 MB on a 300 MB answer).
- The production-guard test couldn't fail, since every URL in it was already refused for another reason.
- Headers were missing on redirects, 429s and 404s.
- The walkthrough builder read untracked and ignored files and accepted a repo URL with a token.
- Shell variables could point the end-to-end reset at another database.
- The XSS scenario couldn't fail.

**Integration**, from the review briefs.

- The narration named a file by the wrong name.
- The build fetched a font from a third party.
- `composer qa` failed while `composer dev` ran.
- The title still said "Laravel".
- The end-to-end script could run whatever Playwright `npx` found, outside the lockfile, so it now refuses without
  `npm ci`.

**The first end-to-end run:** two spec bugs, both fixed in the specs.

**Sabotage:** `mb_strtolower` in place of `strtolower` left every test green; a new architecture test bans
multibyte case functions in the domain code.

**Me:** the Content Security Policy blocked the dev stylesheet; the app was still named "Laravel". The walkthrough
review itself found nothing new.

**The walkthrough page**, opened as a local file, lost its chapter track; it's now built from the page's own data,
so the page works from a local file.

> [!NOTE]
> Some fixes have no automated test, because there's no frontend unit test runner; they were checked by hand in
> Chromium and are marked so in the table.

> [!WARNING]
> **Not fixed, a known limitation:** two open tabs while checks run make 60 reads a minute between them, the read
> limit, so the next poll gets a 429 that Inertia shows in an error dialog. One tab stays well under it.

More detail, on security, the decisions, the limits and what production would need, in
[`docs/notes.md`](docs/notes.md).
