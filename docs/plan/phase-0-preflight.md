# Phase 0: Pre-flight

Everything that isn't code, done before the clock starts, so no session waits on a download or a decision.

Started: 2026-11-15 11:42
Finished: 2026-11-15 11:49

## Steps

- [x] **0.1 Tools.** Each of these works and prints the expected version:
    - `php -v` (8.5), with `php -m` listing `pdo_sqlite` and `intl`
    - `composer --version` (2.x), `node -v` (26), `npm -v`
    - `laravel --version` (update with `composer global update laravel/installer` if it's old)
    - `git --version`, `gh auth status` (any account: it only reads public data), `jq --version`

  Done: PHP 8.5.12 with pdo_sqlite and intl, Composer 2.10.3, Node 26.12.1, npm 11.20.0, git 2.54.0,
  jq 1.7.1, gh logged in. Installer 5.22.0 → 5.33.0; it needed `-W`, because the plain update stayed
  capped by a locked `laravel/prompts` 0.3.7.
- [x] **0.2 Chromium for Playwright** (the first end-to-end run would otherwise spend minutes downloading):

  ```sh
  PW=$(npm view @playwright/test version) && echo "Playwright $PW"
  npx -y playwright@$PW install chromium
  ```

  Write the Playwright version under **Notes** below; Phase 3C pins it.

  Done: Playwright 1.65.1; chromium-1255 and chromium_headless_shell-1255 in the Playwright cache.
- [x] **0.3 The repo.** Create an empty public GitHub repo (no README, `.gitignore` or licence, so the plan is
  the first commit) and clone it. Cloning sets `origin`, so the walkthrough's code links can name the repo
  before the first push. Set a **repo-local** identity (`git config user.name …`, `git config user.email
  <GitHub no-reply address>`), and make sure pushes log in as the account that owns the repo, not whichever
  account the machine normally uses.

  Done: `gh repo view` reports public, empty, owned by the repo account; `origin` set; repo-local name and a
  no-reply email set. The only credential helper is osxkeychain, `origin` names the owner, and the keychain
  holds an entry for the owner, so pushes don't go through `gh`'s logged-in account (unproven until 5.x's push).
- [x] **0.4 The plan files** are in place: `CLAUDE.md`, `docs/security.md`, `docs/plan/*.md`. Not committed
  yet: Phase 1 commits them as its first step.

  Done: all present and untracked; `main` has no commits.
- [x] **0.5 The unregistered demo name.** Pick a long random `.com` name and confirm it prints `404`:
  `curl -s -o /dev/null -w "%{http_code}\n" https://rdap.verisign.com/com/v1/domain/<name>`. Replace
  `<UNREGISTERED_NAME>` in `a1-requirements.md` with it.

  Done: `ifviges9e95zj7moubsjnqp782r5.com` → 404 (control `example.com` → 200); replaced in a1.
- [x] **0.6 Terminals.** One for the main checkout (Phases 1, 2, 4 and 5) and four more ready for Phase 3. **Stage A is reviewed** (each A file's Review gate is done).

  Done: Stage A reviewed (confirmed by the human). Instead of terminals, one orchestrating session runs each
  phase as a subagent, and Phase 3 as four parallel subagents with one worktree each, plus a separate
  reviewer subagent per track.
- [x] **0.7 The Claude account.** Claude Code is signed in to the account the build runs on, and that account's
  usage limits can carry four sessions at once for 50 minutes. The practice run shows whether they do.

  Done: confirmed by the human; Phase 3's four tracks run as parallel subagents of this one session.

## Notes

Playwright version: 1.65.1
