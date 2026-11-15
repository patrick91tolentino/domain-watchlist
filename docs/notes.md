# Notes

For anyone who wants more than the [README](../README.md).

## Security

The threat model was written before the code: twenty threats, T1–T20, each with a control and a proof. In short:
input is validated once, at the Form Request, with sizes capped before parsing, and domain names are ASCII only;
every query for watched domains starts from the signed-in user, and PHPStan refuses any other; React escapes all
text under a nonce-based Content Security Policy; lookups go only to allow-listed registry hosts, over `https`,
with no redirects, timeouts and a 256 KB cap; registry answers are parsed strictly and sanitised, and anything
unexpected shows Unknown, never a guess; writes, reads and lookups are rate-limited; and the settings that point
the end-to-end run at the fake registry are ignored in production. Phase 4 broke six of these controls on purpose
to prove a test notices. The full model, with each proof linked to its test: [`security.md`](security.md).

## Decisions

| Choice | Why |
|---|---|
| Laravel 13, PHP 8.5, React starter kit (Inertia, React 19, TypeScript, Tailwind, shadcn/ui) | My main stack. The kit provides login, two-factor authentication, layout and components, so the time goes into the app |
| SQLite, in WAL mode with a busy timeout | No database server. WAL lets the web app and the worker write to the same file without "database is locked" errors |
| Laravel's **database** queue | A real queue with rate limiting and unique jobs, and no Redis to run |
| Worker = `php artisan queue:work`, a second process | The same code as the web app; `composer dev` starts both |
| Inertia polling for live updates | Simple and enough for a list this size; no websocket server to secure |
| No containers | The reviewer reads the code, and CI and the walkthrough show it running. Containers would add an image build to every end-to-end run in a two-hour build. Production hosting is under "Next" |
| Pest, Larastan, Pint, `composer audit`, `npm audit` | Tests, static analysis, coding style and dependency checks, all enforced in CI |

- **The status overrides the date.** At expiry, the registry renews .com and .net names automatically, so a
  name in its redemption period, or pending delete, can show an expiry date a year away. Either status makes it
  Expired whatever the date says, and it sorts first.
- **Health is derived, never stored.** It's worked out from the last lookup and today's date each time the page
  is built, so it can't go stale. There's no `health` column.
- **Failures are recorded, not retried.** A failed lookup shows Unknown with a fixed reason and keeps the last
  good data. That keeps the behaviour predictable and fail-closed: the app never guesses OK or Not registered.
- **`retryUntil`, not a number of tries.** When the registries' limit (20 lookups a minute) is reached, the job
  is released back to the queue, and Laravel counts each release as an attempt, so a fixed number of tries would
  fail jobs that never ran. A 10-minute deadline doesn't.
- **An allow-list on top of IANA's bootstrap.** IANA's `dns.json` says which server answers for each extension,
  but a poisoned or wrong file could send lookups to an internal address. A URL from it is used only if it's
  `https`, has no user info or port, and its host is on the allow-list in `config/watchlist.php`.
- **A fake registry for the end-to-end tests.** Against the real registries, results depend on the day, the
  network and their rate limits. A small Node server, built-in modules only, answers the same way every time,
  the 429, 500, redirect and wrong-name cases included, with dates in 2001 or 2099 so nothing changes over time.

## Limits

- "Not registered" means the registry has no record of the name (HTTP 404), not that you can buy it.
- Only .com, .net and .org.
- SQLite and one queue worker suit a demo, not production.
- PHP's built-in server, and plain HTTP on `127.0.0.1`.
- Two open tabs while checks run make 60 reads a minute between them, the read limit per user, so the next poll
  gets a 429, which Inertia shows in an error dialog. One tab stays well under it. The limits were left as they
  are ([Finding 51](plan/phase-4-verify.md#findings)).

## Next, for production

- A hardened container (non-root, code owned by root, dropped capabilities) and a production web server.
- TLS, with HSTS and secure cookies.
- Email alerts, and a scheduled refresh.
- PostgreSQL and Redis.
- Websockets instead of polling.
- A separate migrate step.
- An audit log.
- The Should items, none built: refreshing selected domains (with a 5-minute cooldown per domain), a
  `watchlist:lookup` command, a secret scan in CI, the registrar as a column, and sorting by any column.
