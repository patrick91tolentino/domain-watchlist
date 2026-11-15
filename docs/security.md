# Security model

What this app protects, where the trust boundaries are, and, for each threat, the control and the check that
proves it. It was written before the code. Each "Proof" names the test file and the test, or the tool, that
proves the control; they run in `composer qa` and in CI. Anything checked only by hand is marked **manual**, and
anything without a proof is marked **not proven** or **not built**. The end-to-end scenarios (`e2e/tests/`) ran
green locally in Phase 4; CI runs them from the first push on.

## Assets

- **Accounts:** email, password hash, sessions.
- **Each user's watchlist.** Which domains a company watches can be commercially sensitive, for example a
  planned brand launch.
- **The server's network position.** The app makes outbound requests, so it must never be steered to an
  internal address.
- **The registries' goodwill.** RDAP servers are public; abusing them gets the server's address blocked.

## Trust boundaries

1. **Browser → app:** all user input is untrusted. It's validated once, at the Form Request.
2. **App → IANA and RDAP servers:** all registry data is untrusted. It's parsed strictly, capped in size,
   and sanitised before it's stored or shown.
3. **Web app → worker:** internal. A job carries only a row id, and the worker reloads the row.

## Threats, controls and proof

| # | Threat | Control | Proof |
|---|---|---|---|
| T1 | **Another user's data (IDOR):** sending someone else's `ids[]` to refresh or remove | Every query starts from `$request->user()->watchedDomains()`. Ids outside it are ignored, and the response count shows what was affected. PHPStan bans direct `WatchedDomain` queries outside the job and seeders | `tests/Feature/Watchlist/RemoveDomainsTest.php` "removes nothing when user B sends user A's ids (T1)"; `tests/Feature/Watchlist/WatchlistPageTest.php` "shows a user only their own rows (T1)"; PHPStan, the T1 ban in `phpstan.neon`; E10 (`e2e/tests/edges.spec.ts`, and the tour's s11). **Not built:** refresh (Should 1 was cut), so it has nothing to prove |
| T2 | **Mass assignment:** smuggling `user_id` or result fields into a request | Explicit `$fillable` without `user_id` or result columns; rows are created through the user's relation; strict models throw on unknown attributes outside production | `tests/Feature/Watchlist/AddDomainsTest.php` "ignores user_id and result fields in the payload (T2)"; `tests/Feature/WatchedDomainTest.php` "lets only the name be mass-assigned (T2)" and "refuses result fields in a mass assignment (T2)" (the strict model throws) |
| T3 | **SQL injection** | Query builder with bindings only. Raw SQL methods (`DB::raw`, `whereRaw`, `orderByRaw`, `selectRaw`, `havingRaw`, `DB::statement`, `DB::unprepared`) are banned in `app/`. Sorting happens in PHP, so no raw `ORDER BY` is needed | PHPStan with `spaze/phpstan-disallowed-calls`: the raw SQL bans in `phpstan.neon`, in `composer qa` and CI. A probe file confirmed every banned form is reported (Phase 1, step 1.3); no test re-checks the config itself |
| T4 | **XSS:** script in a pasted entry or in registry data (e.g. a registrar name) | React escapes all text. `dangerouslySetInnerHTML` is banned by the linter. CSP allows scripts only from `'self'` plus a per-request nonce. Registry strings have control and Unicode format characters (category Cf, e.g. U+202E) stripped and are capped in length | `react/no-danger` in `vite.config.ts` (`npm run check`); `tests/Feature/Security/SecurityHeadersTest.php` "gives every executable script tag the nonce from the policy" and "uses a new nonce for each response"; `tests/Unit/Rdap/RdapDomainParserTest.php` "strips control and format characters, U+202E included, from the registrar name and keeps the rest as plain text (T4, T11)" (with `<script>` in the name); E8 (the tour's s8) and the CSP watcher in every end-to-end scenario (E12) |
| T5 | **CSRF** | Laravel's CSRF protection on every web route with no exceptions; `SameSite=Lax` session cookie; state changes only through POST and DELETE | **Manual, not tested.** Checked in Phase 5 (5.2): `git grep` finds no `preventRequestForgery`, `validateCsrfTokens`, `PreventRequestForgery` or `withoutMiddleware` in `app/`, `bootstrap/`, `config/`, `routes/`, `resources/` or `database/`, so Laravel's `PreventRequestForgery` stays on every web route; `same_site` defaults to `lax` in `config/session.php`. No test sends a write without the token |
| T6 | **SSRF:** making the server call an internal address | User input never forms a host. The RDAP base URL comes from IANA's file and must be `https` **and** on an allow-list of registry hosts (`config('watchlist.rdap_hosts')`), so a poisoned bootstrap file can't redirect lookups. Redirects are off | `tests/Feature/Rdap/RdapBootstrapTest.php` "refuses a URL that is not https on an allow-listed host with no user or port (T6)" (its cases include `http://169.254.169.254/` and an unlisted host); `tests/Feature/Rdap/RdapClientTest.php` "does not follow a redirect, and records it as a registry error (T6)"; E4 (the tour's s6) |
| T7 | **URL or path injection into the lookup:** `../`, `?`, `#`, `%2f`, `@`, spaces | `DomainName` allows only `[a-z0-9-]` labels and one dot, so none of these characters can reach the URL. The name is URL-encoded as well | `tests/Unit/Watchlist/DomainNameTest.php` "refuses everything that could change the lookup URL (T7)"; E2 (the tour's s3 and s4) |
| T8 | **Unicode tricks:** look-alike letters, zero-width characters, case-folding (the Kelvin sign `K` lowercases to `k`) | Any non-ASCII byte is rejected **before** lowercasing, which uses ASCII-only `strtolower`, never `mb_strtolower` | `tests/Unit/Watchlist/DomainNameTest.php` "refuses Unicode tricks before lowercasing (T8)"; `tests/Unit/Watchlist/DomainListParserTest.php` "splits only on ASCII separators, so look-alike spaces stay inside an entry (T8)"; `tests/Unit/Rdap/RdapDomainParserTest.php` "lowercases statuses with ASCII rules before filtering them (T8, T11)"; `tests/Arch/AsciiCaseTest.php` (no multibyte case functions, added after Phase 4's sabotage check); E2 (`bücher.com`) |
| T9 | **Denial of service through input:** huge pastes, catastrophic regexes | Paste ≤ 5,000 characters, checked before parsing; ≤ 50 entries; `ids[]` ≤ 200 distinct integers; only simple, anchored regexes with bounded quantifiers | `tests/Feature/Watchlist/AddDomainsTest.php` "adds nothing from a paste over 5,000 characters (T9)", "adds nothing from a paste of 51 entries (T9)", "adds nothing when the list would go over 200 domains (T9)" and "re-checks the 200 cap inside the insert, for a paste that raced another (T9)"; `tests/Feature/Watchlist/RemoveDomainsTest.php` "rejects invalid ids with a 422 (T9)"; E7 (`e2e/tests/edges.spec.ts`). **Not proven by a check:** "only simple, anchored regexes" is a review rule |
| T10 | **Abuse of the app or the registries:** request floods, a growing queue, the server's address getting blocked | The rate-limit table in `docs/plan/a1-requirements.md`: writes 10 per minute and reads 60 per minute per user; 20 lookups per minute in total (job middleware); one queued check per row (unique jobs), so a user never has more than 200 waiting; 200 domains per user; a 5-minute cooldown per domain on refresh | `tests/Feature/Security/RateLimitTest.php` "sends the 11th watchlist write in a minute back to the page with the wait (T10)" and "refuses the 61st watchlist read in a minute with a 429 (T10)"; `tests/Feature/Jobs/CheckWatchedDomainTest.php` "waits in the queue once the registry lookup limit is reached (T10)" and "is unique per row, so a second dispatch for the same row is dropped (T10)"; the 200-domain cap under T9; E11 (the tour's s10). **Not built:** the refresh cooldown (Should 1 was cut) |
| T11 | **A malicious or broken RDAP response:** huge body, wrong domain, odd dates, injected strings | Body ≤ 256 KB; `ldhName` must equal the requested name; strict date parsing; statuses kept only if they match `^[a-z ]{1,64}$`, at most 20; registrar name stripped of control and Unicode format characters (Cf, e.g. U+202E) and capped at 120 characters. Anything unexpected → **Unknown**, never a guess | `tests/Unit/Rdap/RdapDomainParserTest.php` "refuses an answer it must not trust (T11)", "refuses a date that is present but not strict RFC 3339 (T11)", "keeps only lower-case statuses of letters and spaces, at most 20 (T11)", "caps the registrar name at 120 characters (T11)" and the U+202E test under T4; `tests/Feature/Rdap/RdapClientTest.php` "refuses a body whose Content-Length is over the cap (T11)", "refuses a body over the cap even without a Content-Length (T11)" and "stops reading a body with no Content-Length one byte past the cap (T11)"; E4 (the tour's s6, the wrong-name answer) |
| T12 | **Brute-force login and mass registration** | The starter kit's login and two-factor limiters (5 per minute); registration limited to 3 per hour per IP; Laravel's password-reset throttle; strong password rules in production; two-factor authentication available from the kit | `tests/Feature/Security/RateLimitTest.php` "refuses the 6th failed login in a minute with a 429 (T12)" and "refuses the 4th registration from one address in an hour (T12)". **Not tested here:** the two-factor limiter, the password-reset throttle and the production password rules, which are the kit's and Laravel's, unchanged |
| T13 | **Information leakage:** stack traces, internals in error text | `APP_DEBUG=false` outside local development, including the end-to-end run. Failure reasons come from a fixed enum (`LookupFailure`), never from exception messages. PHP's `X-Powered-By` header is removed | `tests/Feature/Rdap/RdapClientTest.php` "maps each failure to a fixed LookupFailure (T13)", "records an error answer cut off mid-body as no answer, without throwing (T13)" and "records a 200 cut off mid-body as no answer (T13)"; E12 (`e2e/tests/edges.spec.ts`: no `X-Powered-By` on the page, a 404 or `/up`, from a real server). `APP_DEBUG=false` in the end-to-end run is set and checked by `scripts/e2e.sh` (**manual**: no test runner for the shell) |
| T14 | **Secrets in the repo** | `APP_KEY` is generated by `composer setup` into the untracked `.env`, and the end-to-end run makes a throwaway one; `.env*` is in `.gitignore`; no credentials exist in this app at all; repo URLs written into the walkthrough carry no user or token: `scripts/walkthrough.sh` strips them from `origin` and the builder refuses a URL that has one | **Manual:** the pre-push checks in Phase 5 (5.4). `e2e/walkthrough/build.test.mjs` "refuses a repo URL with user info or a token (T14)", and with an odd-case host, a port or another host. The stripping in `scripts/walkthrough.sh` has no test of its own (shell); the builder refuses anything it misses |
| T15 | **Vulnerable dependencies** | `composer audit` and `npm audit --audit-level=high`. The end-to-end run uses only the locked Playwright: `scripts/e2e.sh` refuses when `e2e/node_modules` has no Playwright and calls it with `npx --no-install`, so npx never fetches an unpinned, unaudited package | CI (`.github/workflows/ci.yml`): `composer audit` in the php job, `npm audit --audit-level=high` in the frontend job and, for `e2e/`, in the e2e job (CI's first run is the push, 5.5). The refusal in `scripts/e2e.sh`: **manual**, checked by hand in Phase 4 (Finding 53), no test runner for the shell |
| T16 | **Damage from a compromised server process** | Out of scope for this demo: it runs on PHP's built-in server, bound to `127.0.0.1`. In production it would run in a hardened container (non-root, code owned by root, dropped capabilities); see "Out of scope" | **Not proven:** out of scope for this demo |
| T17 | **Clickjacking** | CSP `frame-ancestors 'none'`; `X-Frame-Options: DENY` | `tests/Feature/Security/SecurityHeadersTest.php` "sends every security header on the login page", "sends every security header on the watchlist page" and "sends every header on responses the auth and throttle middleware answer, and on a 404"; E12 |
| T18 | **Sensitive data in logs or the queue** | Logs carry a user id, an action and counts, never RDAP bodies or passwords. The job payload is the row id only | `tests/Feature/Jobs/CheckWatchedDomainTest.php` "carries only the row id in its payload (T18)"; `tests/Feature/Watchlist/RemoveDomainsTest.php` "removes the selected rows of your own list and flashes the count" (the log line is exactly the user id, the action and the count); `tests/Feature/Rdap/RdapClientTest.php` "records an error answer cut off mid-body as no answer, without throwing (T13)" (no exception carries the body) |
| T19 | **Test-only settings reaching production:** the end-to-end variables that point lookups at a fake registry over plain HTTP | `RDAP_BOOTSTRAP_URL`, `RDAP_HOSTS` and `RDAP_ALLOW_HTTP` are used only by `RdapBootstrap`, and only when `APP_ENV` is `local`, `testing` or `e2e`. In production, IANA's URL, the built-in allow-list, the `https` rule and the no-port rule always apply. Outside production, `RDAP_ALLOW_HTTP` allows plain HTTP and a port, for the fake registry on `127.0.0.1`. The end-to-end run uses its own database file and port, and listens on `127.0.0.1` only | `tests/Feature/Rdap/RdapBootstrapTest.php` "ignores every override in production: IANA, https and the allow-list still apply (T19)" and "refuses plain http and a port in production even on an allow-listed host, with RDAP_ALLOW_HTTP set (T19)". The end-to-end run's own database, port and `127.0.0.1`: `scripts/e2e.sh` and its guard (**manual**, Finding 28) |
| T20 | **The published walkthrough:** real data in the video, screenshots or code excerpts; a tampered third-party script on the public page; narration or code text turning into markup | It's recorded only in the end-to-end run, against the fake registry, as `e2e-…@example.com` users. Mermaid is the page's only third-party script, loaded at a pinned version with a Subresource Integrity hash; there's no analytics. The narration and code excerpts are inlined as JSON with `<` escaped and shown as text. The builder refuses narration or excerpts containing local paths or non-`example.com` emails | `e2e/walkthrough/build.test.mjs` "keeps a script tag in an explanation or an excerpt inert", "puts text into the page only as text", "loads Mermaid from jsDelivr at a pinned version with an integrity hash (T20)", "loads nothing from anywhere except jsDelivr", the refusals of a local path or an email outside example.com in the narration or an excerpt, and "refuses a symlinked, an ignored and an untracked file, and reads a committed one". **Manual:** the Phase 4 review of the video and the page (4.8) |

The end-to-end suite (scenarios E1–E12 in `docs/plan/a1-requirements.md`) re-checks T1, T4, T6, T7, T8, T9, T10, T11, T13 and
T17 in a real browser against the real app and worker.

## Where each threat is handled in the build

Step ids are from the phase files in `docs/plan/` (`1.3` is Phase 1, step 3; `A4` is track 3A, step 4). A step
listed under **Built in** isn't done until the proofs listed for that threat pass. **Sabotage** marks threats
whose control Phase 4 breaks on purpose, to prove a test catches it.

| # | Built in | Proved in | Sabotage |
|---|---|---|---|
| T1 | 2.2 (PHPStan rule), B4 (remove, scoped to the user), B5 (page data, scoped) | `composer qa`; B4 and B5 tests; E10 | yes |
| T2 | 2.2 (`$fillable`), B3 (rows created through the user) | B3 test | |
| T3 | 1.3 (raw SQL banned in PHPStan) | `composer qa` and CI | |
| T4 | 1.4 (`react/no-danger`), A1 (registry text sanitised), B1 (CSP with nonce), B6 (text only) | A1 and B1 tests; E8; E12 | |
| T5 | Phase 1 (the kit's CSRF protection, unchanged) | manual review in 5.2: no CSRF exceptions | |
| T6 | A4 (allow-list, `https`, no redirects) | A4 tests; E4 | yes |
| T7 | 2.3 (`DomainName`) | 2.3 tests | |
| T8 | 2.3 (ASCII check before lowercasing) | 2.3 tests | yes |
| T9 | 2.3 (simple regexes), B3 (size and count limits) | B3 tests; E7 | yes |
| T10 | 2.2 (limiters), B2 (wired up), A5 (job limit, unique jobs) | B2 and A5 tests; E11 | yes |
| T11 | A1 (strict parser), A4 (size cap) | A1 and A4 tests; E4 | |
| T12 | Phase 1 (the kit's login limiter), B2 (registration limit) | B2 tests | |
| T13 | 2.2 (`LookupFailure`), B1 (`X-Powered-By` removed), C3 (`APP_DEBUG=false` in the end-to-end run) | A4 and A5 tests; E12 | |
| T14 | Phase 1 (`.gitignore`; `composer setup` generates the key), D1 and D3 (repo URLs without user or token) | 5.4 pre-push checks (manual); D1 test | |
| T15 | C1 (audits in CI), 4.1 (the end-to-end run uses only the locked Playwright) | CI; the refusal checked by hand in 4.1 | |
| T16 | out of scope (no container in this demo) | — | |
| T17 | B1 (`frame-ancestors`, `X-Frame-Options`) | B1 test; E12 | |
| T18 | A5 (row id only in the job), B4 (log line without user data) | A5 test | |
| T19 | 2.2 (overrides stored apart), A4 (production guard), C3 (own database and port, `127.0.0.1` only) | A4 test | yes |
| T20 | C4 (recording only in the end-to-end run), D1 and D2 (escaping, SRI) | D1 tests; 4.8 review (manual) | |

## Response headers

Set by `App\Http\Middleware\SecurityHeaders`, as global middleware, on every response, and checked by
`tests/Feature/Security/SecurityHeadersTest.php` and E12:

- `Content-Security-Policy`: `default-src 'self'; script-src 'self' 'nonce-{n}'; style-src 'self' 'unsafe-inline';
  img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self';
  form-action 'self'; frame-ancestors 'none'`. While the Vite dev server is running, its origin is allowed too.
  The `style-src` keeps `'unsafe-inline'` because the UI components position popovers with inline style
  attributes. That's a deliberate trade-off: inline styles can't run script.
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: camera=(), microphone=(), geolocation=()`
- `Cross-Origin-Opener-Policy: same-origin`

The starter kit's inline theme script is removed with dark mode (A2: light only); the script tags Vite and Inertia emit carry the nonce (`Vite::useCspNonce()`). Its external web font is removed
in favour of the system font stack, so the page makes no third-party requests.

## Out of scope for this demo

- **TLS:** the demo serves plain HTTP on `localhost`. In production it would sit behind a TLS proxy with
  HSTS, and with `SESSION_SECURE_COOKIE=true`.
- **Email delivery:** verification and password-reset mail goes to the log (`storage/logs/laravel.log`).
- **Production hosting:** the demo runs on PHP's built-in server on `127.0.0.1`. Production would add a
  hardened container (non-root, code owned by root, dropped capabilities), a production web server and a
  separate migrate step.
- Network-level denial of service, and account enumeration through the starter kit's registration form.
