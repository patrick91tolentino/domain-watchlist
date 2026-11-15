# Phase 5: Handover

Write it up, publish it, and prove that a stranger can run it from a fresh clone.

Owner: the main session, in the main checkout. Time box: **15 minutes**. The README is written from the Phase 4
Results, Findings and Review tables and the Handover entries; nothing new is measured here.
Started: 2026-11-15 16:10
Finished: 2026-11-15 17:10

**Exit gate:** pushed; CI green, the end-to-end job included; the walkthrough is live on GitHub Pages; a fresh
clone runs the demo and the end-to-end suite; the README and the security model are final.

## Steps

- [x] **5.1 README.md**, short, in this order:
    1. **What it does:** two sentences, the screenshot (5.3), and a link to **the walkthrough page** (GitHub
       Pages, 5.6).
    2. **Run it:** needs PHP 8.5 (with `pdo_sqlite` and `intl`), Composer and Node 26. `composer setup`, then
       `composer dev`; open `http://127.0.0.1:8000` and log in as `demo@example.com` or `other@example.com`
       (password `watchlist-demo`). Reset with `php artisan migrate:fresh --seed`. **End-to-end suite:** once,
       `npm ci` and `npx playwright install chromium` in `e2e/`; then `./scripts/e2e.sh`.
    3. **How I built it:** the plan first (Stage A: requirements, UX and UI design, flows and state machines,
       the threat model), then the build: four Claude sessions in parallel, contracts first with one owner per
       file, and a gate at every phase. **Time:** Stage A and any practice run in hours, then each build phase's
       `Started` and `Finished`, and the total. Link `docs/plan/`.
    4. **How I checked it works:** the three layers. *Automated:* the test counts, PHPStan at max, the end-to-end
       runs (locally and in CI), the sabotage checks, the ground truth and the audits. *AI review:* a fresh
       Claude session's `/code-review` and `/security-review` of each track. *By hand:* the review on the
       walkthrough page (each step's video, states, code and tests; the states only tests reach; the files no
       step shows). Then **what they caught**, from the Findings table: where Claude's output needed correcting,
       and how each was fixed. Only what actually happened. `./scripts/walkthrough.sh` re-records the
       walkthrough.
    5. One line linking `docs/notes.md`.

  `docs/notes.md`, for anyone who wants more:
    - **Security:** one paragraph and a link to `docs/security.md`.
    - **Decisions:** the stack table from `a1-requirements.md`; status overrides date; health is derived, never
      stored; failures are recorded, not retried; `retryUntil`, because rate-limited releases count as
      attempts; an allow-list on top of IANA's bootstrap; a fake registry for deterministic end-to-end tests; no
      containers, and why.
    - **Limits:** "not registered" doesn't mean you can buy it; only .com, .net and .org; SQLite and one worker
      suit a demo, not production; PHP's built-in server and plain HTTP on localhost.
    - **Next, for production:** a hardened container and a production web server; TLS with HSTS and secure
      cookies; email alerts; a scheduled refresh; PostgreSQL and Redis; websockets; a separate migrate step; an
      audit log; plus any Should items not built.

  Commit: `docs: write the README and notes`
  Done: `README.md` and `docs/notes.md`, written from the Phase 4 Results, Findings and Review tables, the
  Handover entries and each phase's `Started`/`Finished`; the walkthrough link is the Pages URL it will have
  (5.6). Stage A's and the practice runs' hours aren't recorded in the repo, so they read `TODO` (Open
  questions); Phase 5's end and the total are filled in at 5.8. `composer qa` green (324 tests).

- [x] **5.2 The security model.** In `docs/security.md`, replace each Proof with the actual test file or tool,
  and mark anything that isn't proven. Confirm there are no CSRF exceptions (T5).
  Commit: `docs(security): link each proof to its test`
  Done: each of T1–T20's Proof names its test file and test (every quoted name checked against `tests/` and
  `e2e/`), or its tool; marked **manual**: T5, T14's pre-push checks, the shell guards in T13, T15 and T19, T20's
  review; **not proven**: T9's regex rule, T16 (out of scope); **not built**: the refresh parts of T1 and T10;
  **not tested here**: T12's kit and framework limits. T5: `git grep` finds no `preventRequestForgery`,
  `validateCsrfTokens`, `PreventRequestForgery` or `withoutMiddleware` in `app/`, `bootstrap/`, `config/`,
  `routes/`, `resources/` or `database/`: no CSRF exceptions. `composer qa` green (324 tests).

- [x] **5.3 The screenshot.** The demo (`composer dev`), logged in as `demo@example.com`, results filled in,
  saved as `docs/screenshot.png`. Commit it with 5.1 or on its own: `docs: add a screenshot`
  Done: taken at 16:21 with the locked Playwright's Chromium (1280×800, 2× scale) on the `composer dev` the human
  had started at 16:19, so it wasn't started or stopped here, and port 8000 is still theirs. It shows the 8
  seeded rows, 7 OK and the random name Not registered, all filled in from 4.2, and "Demo user": no email, no
  other data; no console error; the PNG holds no metadata chunks. `composer qa` green (324 tests).

- [x] **5.4 Before pushing:**
    - `git ls-files | grep -E '(^|/)\.env|\.sqlite' | grep -v '\.env\.example$'` → nothing
    - `git grep -n '/Users/'` → nothing
    - `git grep -nE '[[:alnum:]._%+-]+@[[:alnum:].-]+\.[a-z]{2,}' -- ':!*.lock'` → only `@example.com` and
      `noreply` addresses
    - `git log --format='%an <%ae>' | sort -u` → only the repo-local identity (and the Claude co-author)
    - **[you]** the private checks in your own checklist, outside the repo

  Done: run again at 16:37 on `032d9af`. `.env`/SQLite files: nothing. Local paths: 3 lines, each quoting the
  pattern in rule text (`CLAUDE.md:78`, `phase-3d-walkthrough.md:52`, this step's command), no real path.
  Emails: 78 lines, all at example.com except fake credentials in the URLs of the credential-stripping tests and
  3D's note quoting them (T6: user info `user` and `user:secret` on `rdap.verisign.com`; T14: `x:tok` on
  `github.com`) and one input each at the reserved `example.org` and `example.net` in T20's refusal tests; the
  human accepted both groups and the 3 path lines as not real (Open questions). Identities: one, the repo-local
  no-reply address. Audits, earlier this session (no dependency changed since): `npm audit --audit-level=high`
  0 vulnerabilities at the root and in `e2e/`; `composer audit` no advisories. The **[you]** checklist is the human's own, outside the repo; **the human
  approved the push**, with the `kit` tag pushed alongside `main`.

- [x] **5.5 Push.** `git push -u origin main` (the remote was added in Phase 0). **[you]** CI is green on
  GitHub, the end-to-end job included. If it isn't, fix it in a commit and push again.
  Done: the human pushed at about 16:56, from their own terminal: `main` at `d146c24` and the `kit` tag at
  `2e778c6` are on GitHub (`git ls-remote origin`), tracking `origin/main`. CI's first run, 43696840455, on
  `d146c24`: **success**, `php`, `frontend` and `e2e` all green, 1 min 28 s. Phase 0.3's "pushes log in as the
  owner" was wrong (Finding 58 in `phase-4-verify.md`): the keychain's stale credential got a 403, the human's
  fine-grained token was refused for lack of write access, and VS Code's terminal supplied VS Code's own GitHub
  token through its askpass; a classic token, from a terminal outside VS Code, worked.

- [x] **5.6 GitHub Pages.** **[you]** In the repo's Settings → Pages: deploy from the `main` branch, folder
  `/docs`. Open `https://<account>.github.io/domain-watchlist/walkthrough/`: the video plays; the chapters, the
  diagram and the state machine stay in sync; the code and test links open the right lines on GitHub; the
  browser console is clean. Put the link in the README if it isn't there yet.
  Done: **the human opened the live walkthrough in their browser and saw the page and the video.** The human set
  Pages to deploy from `main`, `/docs`; `pages-build-deployment` 43697198316 succeeded (17:01). The orchestrator
  checked that the page, its `walkthrough.webm` and `chapters.vtt` answer 200, a sample code link
  (`blob/e362f72…/routes/web.php`) resolves on GitHub, and the only external script is jsDelivr. Checked here in Chromium (17:04): 200, no console error, the
  video 42.88 s with 11 chapter cues, both diagrams drawn, requests only to the Pages host and jsDelivr. The link
  is in the README. **Known gap, not fixed:** the site root `/domain-watchlist/` is a 404 (there's no
  `docs/index.html`); the README links straight to `/walkthrough/`.

- [x] **5.7 Fresh clone.** In an empty temporary folder: `git clone <repo URL> .`, `composer setup`,
  `composer dev`, and log in. Stop it; then `npm ci` in `e2e/` and `./scripts/e2e.sh`. Both must work exactly as
  the README says.
  Done: at 17:04, in an empty scratch folder, `git clone` of the GitHub repo (`d146c24`, with the `kit` tag).
  `composer setup`: exit 0 in 10 s (migrations, `DemoSeeder`, `npm ci` 0 vulnerabilities, build). `composer dev`
  on 8000: the worker checked all 10 seeded domains at 17:05, no error; logged in with Playwright as
  `demo@example.com`: 8 rows, 7 OK with the ground-truth dates and the random name Not registered; as
  `other@example.com`: its own 2 rows; no console error. Stopped with an interrupt: no process left, nothing on
  8000 or 5173, `public/hot` gone. Then `(cd e2e && npm ci && npx playwright install chromium)` (0
  vulnerabilities) and `./scripts/e2e.sh`: **9 passed (21.4 s)**, exit 0, nothing left on 8081 or 8099. The clone
  was deleted. The README was wrong or silent in two places (Findings 59 and 60), fixed in `a2d2772`: the seeded
  rows are already filled in by the first login, and `composer dev` must be stopped before the end-to-end suite.

- [x] **5.8 Close.** Fill in `Finished:`, check the README's time section, and add a final Handover entry:
  "Done", with the repo link.
  Commit: `docs(plan): close the build`
  Done: `Finished:` 17:10. The README's time section now has Phase 5 (16:10–17:10, 1 h, 45 min over) and the
  total (5 h 20 min from 11:50, against 2 h 25 min: 2 h 55 min over), and Phase 5 in its chart. `composer qa`
  green (324 tests).

## Open questions

- **Stage A's and the practice runs' hours.** The README's time section needs them in hours, but no phase file
  records them. **Answered by the human:** they weren't timed; the README says so (`032d9af`).

- **The `kit` tag isn't on GitHub.** The walkthrough builder diffs against the local tag `kit` (`2e778c6`, Phase 1),
  and `git push -u origin main` pushes no tags (`git ls-remote --tags origin` lists none). On a fresh clone,
  `./scripts/walkthrough.sh`, which the README says re-records the walkthrough, would fail at `git diff kit`; 5.7
  doesn't run it, so it wouldn't show. Options: (a) at 5.5 also run `git push origin kit`, a ref to a commit
  already in `main`; (b) say in the README that re-recording needs the tag. Proposed: (a). **Answered by the
  human:** (a), the tag is pushed with `main`.

- **5.4's local-path check** expects nothing and finds three lines that quote the pattern itself (the rule in
  `CLAUDE.md`, the builder's refusal in `phase-3d-walkthrough.md`, and 5.4's own command). Accept them as rule
  text, or reword them? **Answered by the human:** accepted, they quote the rule itself.

- **5.4's email check** expects only `@example.com` and `noreply`. Outside the example domains it finds fake
  credentials in URLs, the inputs of the credential-stripping tests, not email addresses:
  `tests/Feature/Rdap/RdapBootstrapTest.php:82`–`83` (T6: user info `user` and `user:secret` on
  `rdap.verisign.com`), `e2e/walkthrough/build.test.mjs:401` (T14: user info `x:tok` on `github.com`) and
  `phase-3d-walkthrough.md:136` (3D's `Done:` note quoting the same test URLs). Left as they are. Also one
  address each at the reserved `example.org` and `example.net`, in `build.test.mjs:367` and `:383`, the inputs of
  T20's refusal of emails outside example.com. Accept all of these as test data, or change them? **Answered by
  the human:** accepted as not real addresses.

## Handover

- **2026-11-15 16:24.** Last step: 5.3, plus 5.4's automated checks (above; 5.4 unticked). Next: **5.4's [you]
  step**, the human's private checklist outside the repo, and the answers to the Open questions (Stage A's and the
  practice runs' hours for the README's `TODO`s; the `kit` tag; how 5.4 treats the local-path and URL user-info
  matches). Then 5.5, the push, only on the human's go-ahead. Done since the start: 5.1 (`4901ab9`), 5.2
  (`977a5f0`), 5.3 (`40b7f4c`); and two changes the human asked for: PHP 8.5 required in `composer.json`
  (`a2e248b`: `composer update --lock` moved only the lock's content hash and platform line; `composer validate`
  and `composer qa` green), and a Requirements section in the README (`4f1f123`). Surprises: the human started
  `composer dev` at 16:19 (port 8000, Vite with `public/hot`), so the screenshot was taken on it and nothing was
  started or stopped here; it's still running. Corrections to the requested Requirements: `curl` isn't a PHP
  extension Composer requires, but the command is, for `scripts/e2e.sh`; Vite's 5173 is its default, not set in
  the config. Nothing of this session's is left running.

- **2026-11-15 17:10. Done.** https://github.com/patrick91tolentino/domain-watchlist, with the walkthrough at
  https://patrick91tolentino.github.io/domain-watchlist/walkthrough/. Exit gate: pushed (`main` and the `kit`
  tag); CI's first run green, the end-to-end job included (43696840455, on `d146c24`); the walkthrough live on
  Pages, seen by the human; a fresh clone ran the demo and the end-to-end suite (9 passed); the README and the
  security model final. Since the last entry: 5.4 recorded with the human's answers; the human's README revision
  (`155d2cb`); the push (Finding 58: the credentials Phase 0.3 expected didn't work); Pages; the fresh clone, which
  corrected the README twice (Findings 59, 60). Known gaps, not fixed: two open tabs can hit the read limit
  (Finding 51); the Pages site root is a 404 (the README links to `/walkthrough/`). The commits after `d146c24`
  aren't pushed yet; the orchestrator pushes them after asking the human. No open questions.
