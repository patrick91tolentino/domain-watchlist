# Data validation

Facts the plan depends on, checked against real data and the real tools in Phase 2 (step 2.1), before any
code relies on them. Each fact records how it was checked and when. If a fact contradicts
`a1-requirements.md`, the build stops until the plan is corrected.

| # | Question | Answer | How it was checked | Date |
|---|---|---|---|---|
| V1 | RDAP base URL for .com, .net and .org | | `jq` on `iana-dns.json` | |
| V2 | The host allow-list (the hosts in V1) | | from V1 | |
| V3 | `ldhName` casing in the Verisign and PIR responses | | the fixtures | |
| V4 | `eventAction` values present (`registration`, `expiration`, others) | | the fixtures | |
| V5 | `status` strings exactly as returned | | the fixtures | |
| V6 | The 404 answer: status, content type, body | | `curl -D -` | |
| V7 | Response sizes in bytes, compared with the 256 KB cap | | `wc -c` | |
| V8 | The status string for redemption (not observable live) | `redemption period` per RFC 8056, unless the fixtures suggest another format | RFC 8056 | |
| V9 | What the kit's `composer setup` and `composer dev` run (the server's port, the queue command and its flags); that the job's `retryUntil` still applies under them; that `php artisan serve` passes `APP_ENV` through, so it loads `.env.e2e` | | `composer.json`, Laravel's `ServeCommand` and queue docs | |
| V10 | The installed Inertia version; `usePoll` available | | `package.json`, the docs | |
| V11 | Laravel's `sqlite` connection accepts `journal_mode` and `busy_timeout` | | `config/database.php` | |
| V12 | Does Fortify throttle registration already? | | the Fortify config and routes | |
| V13 | The kit's frontend linter, formatter and test runner | | `package.json` | |
| V14 | The `laravel new` flags used | | `laravel new --help` | |
| V15 | The Playwright version (from Phase 0) | | `npm view @playwright/test version` | |
| V16 | Does the kit require verified email for the dashboard routes? | | `routes/web.php` | |
| V17 | How a 429 reaches an Inertia page (Inertia shows non-Inertia responses in a modal) | | the Inertia docs and a quick test | |
