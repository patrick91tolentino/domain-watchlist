# Phase 1: Setup

The plan committed, the starter kit installed untouched, and every quality gate in place and green **before any
feature code exists**, so every later commit is checked from the start.

Owner: the main session, in the main checkout. Time box: **15 minutes**.
Started: 2026-11-15 11:50
Finished: 2026-11-15 12:02

**Exit gate:** `composer qa` is green on the starter kit with every gate below.

## Steps

- [x] **1.1 Commit the plan.** Stage `CLAUDE.md` and `docs/` by name.
  Check: `git log --oneline` shows one commit.
  Commit: `docs: add the build plan, threat model and agent rules`

  Done: `CLAUDE.md` and `docs/` (with Phase 0's edits) are the first and only commit on `main`.

- [x] **1.2 Install the starter kit, untouched.** The repo already has files, so install into a temporary
  folder and move the kit in:
    1. `laravel new --help`, and confirm the flags for the React kit, Pest, SQLite and npm.
    2. `laravel new /tmp/dw-kit --react --pest --database=sqlite --npm --no-interaction` (adjusted to step 1).
       Don't install Laravel Boost or any optional extras.
    3. Copy everything from `/tmp/dw-kit` into the repo root, dotfiles included, without overwriting
       `CLAUDE.md` or `docs/`. Delete `/tmp/dw-kit`.
    4. Make sure `.env*` (except `.env.example`) and `database/*.sqlite*` are git-ignored. The end-to-end run
       adds `.env.e2e` and `database/e2e.sqlite`.

  Check: `php artisan test` passes and `npm run build` succeeds.
  Commit: `build: scaffold Laravel 13 with the React starter kit` (the kit exactly as installed, so reviewers can
  compare against it). Then tag it, `git tag kit`: the walkthrough lists every file changed since this tag
  that no step shows.

  Done: ran `laravel new /tmp/dw-kit --react --pest --database=sqlite --npm --no-boost --no-interaction`
  (installer 5.33.0; `--no-boost` added so Boost is skipped explicitly) → Laravel 13.42.0,
  `laravel/react-starter-kit` dev-main (Inertia 3.7, React 19.3.1, Vite+ 1.4.0, Pest 5.3.6); `php artisan test`
  42 passed (147 assertions); `npm run build` succeeds. Only kit change: `.gitignore` adds `.env.*` and
  `!.env.example`; the kit's `database/.gitignore` already ignores `*.sqlite*`.

- [x] **1.3 Coding style and static analysis.**
    - `pint.json`: preset `per`, rules `declare_strict_types` and `strict_comparison`. Run Pint over the kit.
    - `composer require --dev larastan/larastan spaze/phpstan-disallowed-calls`.
    - `phpstan.neon`: level `max` over `app/`, `config/`, `database/`, `routes/`. Banned calls:
      `Request::all()` (method and facade), `dd`, `dump`, `ray`, and raw SQL: `DB::raw`, `DB::statement`,
      `DB::unprepared`, and the `whereRaw`, `orWhereRaw`, `orderByRaw`, `selectRaw`, `havingRaw` and
      `groupByRaw` builder methods.
    - Fix the kit's findings without a baseline. **Time box: 10 minutes.** If it needs longer, stop and ask.

  Check: `vendor/bin/pint --test` and `vendor/bin/phpstan analyse` both pass.

  Done: both pass. Pint fixed all 55 kit PHP files. Larastan 3.15.0 (already in the kit) and
  spaze/phpstan-disallowed-calls 4.15.1; the kit's `bootstrap/app.php` path is kept. Facade and
  `Model::__callStatic` calls resolve to the class behind them, so the bans name `Request`, `Connection` and the
  two builders and apply to static calls too; a probe file confirmed all 23 banned call forms are reported. The
  kit's 16 max-level findings took 2 minutes, no baseline (the changes are listed in the 1.3–1.5 commit).

- [x] **1.4 Tests and app defaults.**
    - `tests/Arch/PresetsTest.php`: the `php`, `security` and `laravel` presets.
    - `tests/Arch/StrictTypesTest.php`: `App`, `Database` use strict types.
    - `tests/TestCase.php`: `Http::preventStrayRequests()` in `setUp`.
    - `AppServiceProvider::boot`: `Date::use(CarbonImmutable::class)`;
      `Model::shouldBeStrict(! app()->isProduction())`;
      `DB::prohibitDestructiveCommands(app()->isProduction())`; strong `Password::defaults` in production.
    - `config/database.php`, the `sqlite` connection: `journal_mode` `wal`, `busy_timeout` `5000`.
    - `.env.example`: `SESSION_ENCRYPT=true`. Check that the queue, cache and sessions use `database` and that
      mail goes to the log (the kit's defaults).
    - The frontend linter that the kit ships: add `react/no-danger` as an error (or the equivalent rule if it
      isn't ESLint).

  Check: `php artisan test` passes, the arch tests included.

  Done: 47 passed (193 assertions), 5 of them arch tests, in a new `Arch` suite in `phpunit.xml`. The kit
  already had `Date::use`, `prohibitDestructiveCommands` and the production password rules; added
  `shouldBeStrict`. The kit's linter is Oxlint through Vite+ (`vp check`): `react/no-danger` needed the `react`
  plugin turned on, or it was silently inert. The kit's QR code used `dangerouslySetInnerHTML`, so it's an
  `<img>` with an SVG data URI now. `docs/**` is kept out of the formatter. `vp check` fails on a probe file
  that uses the prop.

- [x] **1.5 One command for every check.** Composer scripts:
    - `setup`, unless the kit's own `setup` already does all of it: `composer install`, `.env` from
      `.env.example`, `key:generate`, `migrate --seed`, `npm ci`, `npm run build` (V9)
    - `lint`: Pint (fix) and the frontend linter (fix)
    - `qa`: `pint --test`, `phpstan analyse`, `pest --parallel`, the frontend lint and type check, `npm run build`

  Check (the **exit gate**): `composer qa` is green.
  Commit (1.3–1.5 together): `build: add the quality gates`

  Done: `composer qa` green: Pint, PHPStan (0 errors), build, Pest (47 passed), `vp check`, `tsc`. `setup` is
  the kit's plus `--seed` and `npm ci`. `qa` builds before Pest and the type check: page tests need the Vite
  manifest (12 fail without it) and the build regenerates Wayfinder's route types.

## Open questions

## Handover

- **2026-11-15 12:02.** Last step: 1.5, the exit gate (`composer qa` green). Next: Phase 2, step 2.1.
  Surprises: the kit already ships Larastan, a `setup` script and Oxlint (Vite+), not ESLint; Oxlint ignores
  rules of plugins that aren't enabled; feature tests that render a page need `npm run build` first (CI and new
  pages too); the kit's `.gitignore` lists `/CLAUDE.md`, harmless because it's already tracked. No open
  questions.
