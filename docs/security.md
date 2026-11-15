# Security model

What this app protects, where the trust boundaries are, and, for each threat, the control and the check that
proves it. It was written before the code. Every "Proof" entry is a test or a tool that runs in CI unless
it's marked otherwise.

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
| T1 | **Another user's data (IDOR):** sending someone else's `ids[]` to refresh or remove | Every query starts from `$request->user()->watchedDomains()`. Ids outside it are ignored, and the response count shows what was affected. PHPStan bans direct `WatchedDomain` queries outside the job and seeders | Feature: user B's refresh, remove and page can't reach user A's rows; PHPStan |
| T2 | **Mass assignment:** smuggling `user_id` or result fields into a request | Explicit `$fillable` without `user_id` or result columns; rows are created through the user's relation; strict models throw on unknown attributes outside production | Feature: extra fields in the payload change nothing |
| T3 | **SQL injection** | Query builder with bindings only. Raw SQL methods (`DB::raw`, `whereRaw`, `orderByRaw`, `selectRaw`, `havingRaw`, `DB::statement`, `DB::unprepared`) are banned in `app/`. Sorting happens in PHP, so no raw `ORDER BY` is needed | PHPStan disallowed calls |
| T4 | **XSS:** script in a pasted entry or in registry data (e.g. a registrar name) | React escapes all text. `dangerouslySetInnerHTML` is banned by the linter. CSP allows scripts only from `'self'` plus a per-request nonce. Registry strings have control and Unicode format characters (category Cf, e.g. U+202E) stripped and are capped in length | Lint rule; headers test; parser test with `<script>` and U+202E in the registrar name |
| T5 | **CSRF** | Laravel's CSRF protection on every web route with no exceptions; `SameSite=Lax` session cookie; state changes only through POST and DELETE | No `validateCsrfTokens(except:)` anywhere (review); framework default |
| T6 | **SSRF:** making the server call an internal address | User input never forms a host. The RDAP base URL comes from IANA's file and must be `https` **and** on an allow-list of registry hosts (`config('watchlist.rdap_hosts')`), so a poisoned bootstrap file can't redirect lookups. Redirects are off | Unit: a bootstrap entry pointing at `http://169.254.169.254/` or an unlisted host is refused; the client doesn't follow a 302 |
| T7 | **URL or path injection into the lookup:** `../`, `?`, `#`, `%2f`, `@`, spaces | `DomainName` allows only `[a-z0-9-]` labels and one dot, so none of these characters can reach the URL. The name is URL-encoded as well | Unit: a dataset of these payloads is rejected |
| T8 | **Unicode tricks:** look-alike letters, zero-width characters, case-folding (the Kelvin sign `K` lowercases to `k`) | Any non-ASCII byte is rejected **before** lowercasing, which uses ASCII-only `strtolower`, never `mb_strtolower` | Unit: a dataset with each trick |
| T9 | **Denial of service through input:** huge pastes, catastrophic regexes | Paste ≤ 5,000 characters, checked before parsing; ≤ 50 entries; `ids[]` ≤ 200 distinct integers; only simple, anchored regexes with bounded quantifiers | Feature: oversized input gets 422 |
| T10 | **Abuse of the app or the registries:** request floods, a growing queue, the server's address getting blocked | The rate-limit table in `docs/plan/a1-requirements.md`: writes 10 per minute and reads 60 per minute per user; 20 lookups per minute in total (job middleware); one queued check per row (unique jobs), so a user never has more than 200 waiting; 200 domains per user; a 5-minute cooldown per domain on refresh | Feature: for each limit, the request after it gets 429 (or the job is released); the job is unique per row |
| T11 | **A malicious or broken RDAP response:** huge body, wrong domain, odd dates, injected strings | Body ≤ 256 KB; `ldhName` must equal the requested name; strict date parsing; statuses kept only if they match `^[a-z ]{1,64}$`, at most 20; registrar name stripped of control and Unicode format characters (Cf, e.g. U+202E) and capped at 120 characters. Anything unexpected → **Unknown**, never a guess | Unit: parser fixtures for each case |
| T12 | **Brute-force login and mass registration** | The starter kit's login and two-factor limiters (5 per minute); registration limited to 3 per hour per IP; Laravel's password-reset throttle; strong password rules in production; two-factor authentication available from the kit | Feature: the 6th failed login in a minute gets 429; the 4th registration in an hour is refused |
| T13 | **Information leakage:** stack traces, internals in error text | `APP_DEBUG=false` outside local development, including the end-to-end run. Failure reasons come from a fixed enum (`LookupFailure`), never from exception messages. PHP's `X-Powered-By` header is removed | Unit: every failure path maps to an enum value; E12 (no `X-Powered-By`) |
| T14 | **Secrets in the repo** | `APP_KEY` is generated by `composer setup` into the untracked `.env`, and the end-to-end run makes a throwaway one; `.env*` is in `.gitignore`; no credentials exist in this app at all; repo URLs written into the walkthrough carry no user or token: `scripts/walkthrough.sh` strips them from `origin` and the builder refuses a URL that has one | Pre-push history search (manual); builder test refusing a repo URL with user info |
| T15 | **Vulnerable dependencies** | `composer audit` and `npm audit --audit-level=high`. The end-to-end run uses only the locked Playwright: `scripts/e2e.sh` refuses when `e2e/node_modules` has no Playwright and calls it with `npx --no-install`, so npx never fetches an unpinned, unaudited package | CI; the script's refusal (checked by hand in Phase 4: no test runner for the shell) |
| T16 | **Damage from a compromised server process** | Out of scope for this demo: it runs on PHP's built-in server, bound to `127.0.0.1`. In production it would run in a hardened container (non-root, code owned by root, dropped capabilities); see "Out of scope" | — |
| T17 | **Clickjacking** | CSP `frame-ancestors 'none'`; `X-Frame-Options: DENY` | Headers test |
| T18 | **Sensitive data in logs or the queue** | Logs carry a user id, an action and counts, never RDAP bodies or passwords. The job payload is the row id only | Unit: the serialised job contains only the id |
| T19 | **Test-only settings reaching production:** the end-to-end variables that point lookups at a fake registry over plain HTTP | `RDAP_BOOTSTRAP_URL`, `RDAP_HOSTS` and `RDAP_ALLOW_HTTP` are used only by `RdapBootstrap`, and only when `APP_ENV` is `local`, `testing` or `e2e`. In production, IANA's URL, the built-in allow-list, the `https` rule and the no-port rule always apply. Outside production, `RDAP_ALLOW_HTTP` allows plain HTTP and a port, for the fake registry on `127.0.0.1`. The end-to-end run uses its own database file and port, and listens on `127.0.0.1` only | Feature: with `APP_ENV=production` and all three variables set, the bootstrap still uses IANA, `https` and the allow-list |
| T20 | **The published walkthrough:** real data in the video, screenshots or code excerpts; a tampered third-party script on the public page; narration or code text turning into markup | It's recorded only in the end-to-end run, against the fake registry, as `e2e-…@example.com` users. Mermaid is the page's only third-party script, loaded at a pinned version with a Subresource Integrity hash; there's no analytics. The narration and code excerpts are inlined as JSON with `<` escaped and shown as text. The builder refuses narration or excerpts containing local paths or non-`example.com` emails | Builder unit tests (escaping, the `integrity` attribute, the refusal rules); the Phase 4 review of the video and the page (manual) |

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

Set by `App\Http\Middleware\SecurityHeaders` on every web response and checked by one feature test:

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
