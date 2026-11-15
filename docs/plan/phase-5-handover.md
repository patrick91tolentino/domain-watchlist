# Phase 5: Handover

Write it up, publish it, and prove that a stranger can run it from a fresh clone.

Owner: the main session, in the main checkout. Time box: **15 minutes**. The README is written from the Phase 4
Results, Findings and Review tables and the Handover entries; nothing new is measured here.
Started: 2026-11-15 16:10
Finished:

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

- [ ] **5.4 Before pushing:**
    - `git ls-files | grep -E '(^|/)\.env|\.sqlite' | grep -v '\.env\.example$'` → nothing
    - `git grep -n '/Users/'` → nothing
    - `git grep -nE '[[:alnum:]._%+-]+@[[:alnum:].-]+\.[a-z]{2,}' -- ':!*.lock'` → only `@example.com` and
      `noreply` addresses
    - `git log --format='%an <%ae>' | sort -u` → only the repo-local identity (and the Claude co-author)
    - **[you]** the private checks in your own checklist, outside the repo

- [ ] **5.5 Push.** `git push -u origin main` (the remote was added in Phase 0). **[you]** CI is green on
  GitHub, the end-to-end job included. If it isn't, fix it in a commit and push again.

- [ ] **5.6 GitHub Pages.** **[you]** In the repo's Settings → Pages: deploy from the `main` branch, folder
  `/docs`. Open `https://<account>.github.io/domain-watchlist/walkthrough/`: the video plays; the chapters, the
  diagram and the state machine stay in sync; the code and test links open the right lines on GitHub; the
  browser console is clean. Put the link in the README if it isn't there yet.

- [ ] **5.7 Fresh clone.** In an empty temporary folder: `git clone <repo URL> .`, `composer setup`,
  `composer dev`, and log in. Stop it; then `npm ci` in `e2e/` and `./scripts/e2e.sh`. Both must work exactly as
  the README says.

- [ ] **5.8 Close.** Fill in `Finished:`, check the README's time section, and add a final Handover entry:
  "Done", with the repo link.
  Commit: `docs(plan): close the build`

## Open questions

- **Stage A's and the practice runs' hours.** The README's time section needs them in hours, but no phase file
  records them. They read `TODO` in `README.md` until the human gives them; fill them in before the push (5.5).

## Handover
