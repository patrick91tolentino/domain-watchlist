# Phase 3D: Walkthrough track

The tooling that turns a recorded tour into the walkthrough page, which is also the human's review tool in
Phase 4: the video beside the synced flow diagram and state machine, the WebVTT chapters, and, for each step,
the code that does it and the tests that prove it. This track builds and tests the tooling against sample data.
Phase 4 records the real run and generates the files that get committed.

Owner: the **walkthrough** session, in worktree `../dw-walkthrough`, branch `phase3/walkthrough`. Time box:
**50 minutes**, the last 8 for the AI review.
Started: 2026-11-15 12:53
Finished: 2026-11-15 14:03

**Exit gate:** the builder's unit tests pass; the page builds from the sample data and its panels work for a
human; steps D1–D3 committed; the AI review done; the Review brief written.

## Files this track owns

Create or edit only these, plus this phase file (its checkboxes, `Done:` notes, times, Review brief, Open
questions and Handover). For anything else, stop and ask.

- `e2e/walkthrough/**` **except** `narration.json`, `flow.mmd` and `state-machine.mmd` (frozen in Phase 2)
- `scripts/walkthrough.sh`

The builder uses only Node's built-in modules, so it doesn't depend on track 3C's `e2e/package.json`. It runs on
the host, because it reads the source files and `git`.

## Steps

- [x] **D0 Read** "Walkthrough", including "The review map", in `a1-requirements.md`; D3, D9, the walkthrough
  script and the narration format in A3; "How the build is checked" in `README.md`. No commit.
  Done: read; D3's ids come from its eight `state "…" as <Id>` lines (`Registered` is a composite, not one).
  `chapters.json`'s shape isn't pinned beyond A1's `{ id, startMs }` / `{ endMs }`; the builder reads an array
  of `{ id, startMs, endMs }`.

- [x] **D1 The builder.** `e2e/walkthrough/build.mjs` (plain ESM JavaScript, built-in modules only):
    - **Input:** `narration.json`, `flow.mmd`, `state-machine.mmd`, a recording folder (`chapters.json`,
      `screens/`, `video.webm`), the commit and the repo URL. It also reads the source files the narration
      names, and runs `git diff --name-only kit <commit>`. **Output:** an out folder with every file in the
      "Walkthrough" outputs table.
    - **The review map.** For each `code` entry and `%% source` line: the file; the line where the symbol is
      defined (the first line where `function`, `class`, `enum` or `const` is followed by the symbol; line 1
      when there's no symbol); an excerpt of up to 40 lines from there; and a link to
      `<repo>/blob/<commit>/<path>#L<line>`. For each test and state proof: the file and its link. The D3 state
      ids, read from the `state "…" as <Id>` lines of `state-machine.mmd`. **Review directly:** the files from
      the `git diff` under `app/`, `bootstrap/`, `config/`, `database/`, `routes/` and `resources/`, minus every
      file a step or a `%% source` line names.
    - **Refuses to build** (exit code 1, naming the problem) when: a step has no `explain`, no `code` or no
      `tests`; the ids aren't `s1`…`sN` in order; a step has no chapter, or the chapters aren't in time order
      with `startMs` < `endMs`; `flow.mmd` uses an `s` id with no step; a dashed (`:::alt`) box has no
      `%% source` line; a code entry, `%% source` line, test or state proof names a file that doesn't exist or a
      symbol that isn't defined in it; a step's `states` names an id that isn't in D3; a D3 state is neither in
      a step's `states` nor in `stateProofs`; or the narration or an excerpt contains a local path (`/Users/`)
      or an email address other than `@example.com`.
    - Writes `chapters.vtt` (WebVTT, `HH:MM:SS.mmm`, one cue per step titled "s3 · Paste a mixed list").
    - Inlines the merged narration and the review map into `index.html` as `<script type="application/json">`,
      with `<` escaped as `<`, so no text can become markup and the page works from a local file.
    - Sample input in `e2e/walkthrough/sample/`: a three-step narration, flow, state machine and chapters,
      pointing at files that exist after Phase 2 (for example `app/Watchlist/DomainName.php#tryFromInput` and
      its test), with no video or screenshots (the page shows placeholders).

  Tests: `e2e/walkthrough/build.test.mjs` with `node:test`: the VTT time format (0, 59,999 and 3,723,004 ms);
  each refusal rule; the symbol lookup (found; missing; a name that's only called, never defined, is refused);
  the Review directly list; the merge; a `</script><img onerror=…>` in an explanation and in a code excerpt stays
  inert in the output; the Mermaid script tag carries an `integrity` attribute (T20).
  Check: `node --test e2e/walkthrough/` passes.
  Commit: `feat(walkthrough): build the walkthrough and its review map`
  Done: `node --test e2e/walkthrough/` 40/40 (23 refusal cases, the CLI's exit code 1, VTT times, symbol
  lookup, Review directly, the merge, a `</script><img onerror>` payload inert, Mermaid's SRI); `vp check`
  clean; a sabotage of the `<` escaping fails the payload test. `page.html` is a bare template until D2.

- [x] **D2 The page.** `e2e/walkthrough/page.html`, the template for `index.html`, light mode:
    - **Left:** the video, with `<track kind="chapters" src="chapters.vtt">`. Under it, **Now playing**: the
      step's title, its explanation and its tour cards; then **Code** (each excerpt as text, with its file, line
      number and a link to GitHub) and **Tests** (each file, linked); then **Up next**. Under that, the chapter
      list with timestamps; clicking one seeks to it.
    - **Right:** two tabs, both drawn by Mermaid (loaded from jsDelivr at a pinned version with its SRI hash):
        - **Flow** (D9): the box for the chapter playing now is highlighted and finished boxes are tinted.
          Clicking a box seeks to its chapter; clicking a dashed box shows its source excerpt.
        - **State machine** (D3): the states the current step shows are highlighted, and states seen so far are
          tinted. States that only tests reach are dashed; clicking one shows its tests. Clicking a seen state
          seeks to the first step that shows it.
    - A **Pause before each step** toggle: the video pauses at each chapter boundary, so the reviewer can
      predict the next step before seeing it.
    - **Review directly**, below everything: the changed files no step shows, each linked.
    - Every piece of text from the narration and the excerpts goes into the page with `textContent`, never
      `innerHTML`.
    - Without a video (the sample), chapters can still be clicked, and the highlights follow them.
    - Below 900 px, the diagrams move under the video.

  Check: build from the sample and open the page in Chrome. **[you]** Clicking chapters, boxes and states moves
  the highlights; each sample step shows its code and tests; a dashed state shows its test; nothing loads from
  anywhere except jsDelivr (the dev tools network tab).
  Commit: `feat(walkthrough): add the walkthrough and review page`
  Done: built from the sample; checked by the human in Chrome (chapters, boxes and states move the highlights,
  each step shows its code and tests, the dashed states show their tests, only jsDelivr on the network);
  `node --test e2e/walkthrough/` 41/41 (adds: no `innerHTML` in the template); `composer qa` green. The pause
  toggle needs a recording, so Phase 4 checks it.

- [x] **D3 The script.** `scripts/walkthrough.sh`, on the host:
    1. `set -euo pipefail`. Refuse to run with uncommitted changes under `app/`, `bootstrap/`, `config/`,
       `database/`, `routes/`, `resources/` or `e2e/`, so the excerpts and links match a commit.
    2. Unless `--build-only`: `RECORD=1 ./scripts/e2e.sh` (track 3C's script records the tour into
       `e2e/report/walkthrough/`).
    3. `node e2e/walkthrough/build.mjs` with the recording folder, an out folder, `git rev-parse HEAD`, and the
       repo URL from `git remote get-url origin` (an SSH remote converted to `https://github.com/<owner>/<repo>`).
    4. Replace `docs/walkthrough/` with the out folder, and print what changed.

    `--build-only` skips step 2 and rebuilds from the last recording, for fixing the narration without recording
    again.

  Check: `shellcheck scripts/walkthrough.sh` if installed, otherwise a careful read. The real run is in Phase 4.
  Commit: `build(walkthrough): add the walkthrough script`
  Done: shellcheck isn't installed, so a careful read plus `bash -n`. Exercised: an untracked file under `e2e/`
  is refused (exit 1, listed); an unknown flag exits 2; `--build-only` with no recording stops at the
  builder's refusal and leaves `docs/walkthrough/` untouched; the remote conversion gives
  `https://github.com/<owner>/<repo>` for SSH, `ssh://`, `https://user@`, `https://user:token@` and plain
  forms; the replace-and-copy step, run by hand on the sample, removes stale files.

- [x] **D4 Gate.** `node --test e2e/walkthrough/` green. Run the **AI review** (see "How the build is checked"
  in `README.md`) and fix what it confirms. Fill in `Finished:`, write the **Review brief** below, and add a
  Handover entry: "ready to merge". Commit: `docs(plan): hand over phase 3D at step D4`
  Done: `node --test e2e/walkthrough/` 56/56 in 12 suites; `composer qa` green (Pest 162/162, PHPStan 0,
  `vp check` clean); the AI review's six findings, its test gaps and the asset-build fix are each committed with
  a test or a stated check (below); `main` merged in (`de4b31f`, `3c44cc7`) with the tests still green.

## Review brief

Written at the gate, for the human who reviews this track before it's merged.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|
| `e2e/walkthrough/build.mjs` | Checks the narration, chapters and diagrams against each other and against the commit, then writes `index.html`, `chapters.vtt`, `narration.json`, the diagrams and the recording's files | A1 "Walkthrough" (outputs, "The review map"); A3 "Narration format"; D3 ids from `state "…" as`; T14 (repo URL), T20 (escaping, privacy refusals) | `build.test.mjs`: "refusals" (33 cases, one per rule), "the command line", "WebVTT", "findSymbolLine", "Review directly", "a file deleted since the kit", "the merge", "excerpts", "reading the sources from the commit", "the sample" |
| `e2e/walkthrough/build.test.mjs` | The builder's `node:test` unit tests | — | `node --test e2e/walkthrough/`: 56/56 |
| `e2e/walkthrough/page.html` | The template for `index.html`: video and chapters, Now playing (explanation, tour cards, code, tests), Up next, the Flow and State machine tabs, the pause toggle, What to check, Review directly | A1 "Walkthrough" `index.html`; A3 D9 (current box, finished boxes, dashed boxes) and D3 (shown, seen, tests-only states); T20 | Tests: "keeps a script tag in an explanation or an excerpt inert", "puts text into the page only as text" (no `innerHTML` in the template), and the "page's only third-party script (T20)" suite (one script, pinned jsDelivr URL, `sha384` integrity, `crossorigin`, no other external `src`/`href`/CSS URL, Mermaid `securityLevel: 'strict'`). **Not proved by a test:** the highlights, the clicks and that Mermaid itself fetches nothing else, which the human checked in Chrome at D2; the pause toggle, which needs a recording (Phase 4) |
| `e2e/walkthrough/sample/` (`narration.json`, `flow.mmd`, `state-machine.mmd`, `chapters.json`) | A three-step sample on Phase 2 files, with a dashed box, a composite state and two tests-only states | D1's sample input | "builds every output from the sample data and the files in this repository"; the human's D2 check |
| `scripts/walkthrough.sh` | Refuses a dirty tree, normalises `origin`, builds the assets, records with `RECORD=1 ./scripts/e2e.sh` (unless `--build-only`), runs the builder at `HEAD` and replaces `docs/walkthrough/` | A1 "How it's made"; D3; T14 (strips user, token and port) | **No automated test.** `bash -n`; shellcheck isn't installed; runs by hand: dirty tree refused, unknown flag exits 2, `--build-only` without a recording leaves `docs/walkthrough/` untouched, and the remote cases in D3's `Done:` plus `https://x:tok@github.com:443/o/r`, `https://x:tok@GitHub.com/o/r` (normalised) and `https://gitlab.com/o/r`, `http://…` (refused). The builder's T14 test backs it |

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected. `/security-review` couldn't run (it needs `origin/HEAD`), so the reviewer applied its method by
hand. The reviewer's mutation run: 21 refusal mutations, all caught. The frozen `narration.json` doesn't build
yet (empty `tests`, `LookingUp` and `ExpiringSoon` without `stateProofs`, files and symbols not on this
branch), as expected until Phase 4. Each fix's new test was run against the code before the fix and failed:

1. **Medium (T14/T20): the builder read sources from the working tree**, following symlinks and reading
   untracked or ignored files. Fixed in `1045037`: each referenced file is read with `git ls-tree` and
   `git cat-file` from the commit and refused unless it is a regular file there; the script's clean-tree guard
   now covers `tests/`. Test: "refuses a symlinked, an ignored and an untracked file, and reads a committed
   one" (failed on the old reader).
2. **Medium (T14): a credentialed repo URL was accepted.** Fixed in `9ade658`: the builder accepts only
   `^https://github\.com/[\w.-]+/[\w.-]+$` and doesn't echo the value; the script normalises case-insensitively,
   drops user, token and port, and refuses what it can't normalise. Tests: "refuses a repo URL with user info or
   a token (T14)" (T14's "builder test refusing a repo URL with user info"), "… with an odd-case host", "… with
   a port", "… on another host" (all four failed before).
3. **Low–Medium: a step without `states` or a title, or a narration without `checks`, blanked the page.** Fixed
   in `60e5087`. Tests: "refuses a step with no states list", "… a step with no title", "… a narration with no
   checks list" (all three failed before).
4. **Low–Medium: the symbol lookup took comments and strings for definitions.** Fixed in `cf83564`: comment
   lines, string literals and trailing comments are skipped (PHP `#[…]` attributes still count as code). Tests:
   "ignores a mention in a comment or a string", "refuses a symbol mentioned only in a comment" (both failed
   before).
5. **Low: `--commit` reached `git diff` before it was validated.** Fixed in `1af306c`: the command line checks
   the commit and repo URL before any git command, and `git diff` gets `--end-of-options` (the git reads from
   finding 1 already had it). Test: "refuses a bad commit before any git command can run" (failed before: git
   wrote the file).
6. **Low: a file deleted since the kit got a dead link under Review directly.** Fixed in `c332c2f`: the builder
   reads `git diff --name-status --no-renames` and lists a deleted file as deleted, without a link. Test: "lists
   a file deleted since the kit as deleted, without a link" (failed before: the old code had no deleted state,
   so the test file couldn't even import `parseChangedFiles`).
7. **Test gaps and the 50-line nit.** `3ad00b6`: "runs Mermaid at its strict security level" (fails when the
   level is changed to `loose`, checked), "refuses a commit that is not a hex SHA", "refuses a state proof for a
   state that is not in D3". The refusal table moved to module scope and the long suites were split; every
   callback is now under 50 lines.
8. **The video must come from the same commit as the excerpts.** `c78aeac`: the script runs `npm run build`
   after the clean-tree check and before recording (not with `--build-only`). No automated test (shell); checked
   by `bash -n` and a careful read.

Rejected, with the reviewer's reasons: the `.mmd` files aren't privacy-scanned (they're frozen and already
committed verbatim); `--build-only` reuses an old recording (that's its purpose); the pause toggle can miss a
boundary you scrubbed past (arguably intended, and chapters are longer than the `timeupdate` interval); a
newline or `-->` in a VTT title (none exist; the missing title is finding 3); no catch on `mermaid.run` (frozen
diagrams, cosmetic).

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

1. `e2e/walkthrough/page.html:590` (`onTimeUpdate`, with `pauseBefore` at 581): "Pause before each step" has
   never run against a video. It relies on `timeupdate` (about every 250 ms) and snaps back 1 ms before the next
   chapter. Phase 4's recording is its first real test.
2. `e2e/walkthrough/build.mjs:61` (`codeOnly`): the comment and string skipping works line by line. A line
   inside a multi-line string, or inside a block comment that doesn't start with `*`, can still look like a
   definition.
3. `e2e/walkthrough/build.mjs:332` (`parseChangedFiles`, fed by `changedSinceKit` at 621): git's name-status
   output is read without `-z`, so a path git quotes (non-ASCII or special characters) would be listed under
   Review directly in its quoted form, with a wrong link. This repo has no such path today.

## Open questions

## Handover

- **2026-11-15 14:03.** Ready to merge. Last step: D4. D1–D3 committed; the AI review's six findings, its test
  gaps and the asset-build fix each have their own commit (see the Review brief); `node --test e2e/walkthrough/`
  56/56 and `composer qa` green, with `main` merged in. For Phase 4: the frozen `narration.json` won't build
  until 4.7 fills `tests` and `stateProofs` (`LookingUp` and `ExpiringSoon`) and the merged code has the symbols
  it names; s2's Select all and Remove selected cards share one text (A3 describes them together); the pause
  toggle needs the real recording. No open questions.
