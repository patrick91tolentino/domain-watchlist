# Phase 3D: Walkthrough track

The tooling that turns a recorded tour into the walkthrough page, which is also the human's review tool in
Phase 4: the video beside the synced flow diagram and state machine, the WebVTT chapters, and, for each step,
the code that does it and the tests that prove it. This track builds and tests the tooling against sample data.
Phase 4 records the real run and generates the files that get committed.

Owner: the **walkthrough** session, in worktree `../dw-walkthrough`, branch `phase3/walkthrough`. Time box:
**50 minutes**, the last 8 for the AI review.
Started: 2026-11-15 12:53
Finished:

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

- [ ] **D4 Gate.** `node --test e2e/walkthrough/` green. Run the **AI review** (see "How the build is checked"
  in `README.md`) and fix what it confirms. Fill in `Finished:`, write the **Review brief** below, and add a
  Handover entry: "ready to merge". Commit: `docs(plan): hand over phase 3D at step D4`

## Review brief

Written at the gate, for the human who reviews this track before it's merged.

| File | What it does, in one line | Implements (an A1 rule, or an A3 state or transition) | Proved by |
|---|---|---|---|

**AI review findings** (`/code-review` and `/security-review`), each with its fix commit, or why it was
rejected:

**Least sure about** (up to three places, each with its file and line, where the plan was unclear or the code
had to guess):

## Open questions

## Handover
