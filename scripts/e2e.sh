#!/usr/bin/env bash
# The end-to-end suite against a throwaway copy of the app: its own database,
# port, environment and a fake registry (a1-requirements.md, "End-to-end suite").
# RECORD=1 runs only the tour, on video, for the walkthrough. Any arguments go
# to Playwright, e.g. ./scripts/e2e.sh tests/smoke.spec.ts
set -euo pipefail

cd "$(dirname "$0")/.."
root="$(pwd)"

app_url="http://127.0.0.1:8081"
registry_url="http://127.0.0.1:8099"
logs="e2e/report/logs"
report="e2e/report/html/index.html"
pids=()

refuse() {
    echo "e2e: $1" >&2
    exit 1
}

if [[ -e public/hot ]]; then
    refuse "public/hot exists: Vite's dev server is running, so the page would load its assets instead of the build. Stop it first."
fi
if [[ ! -f public/build/manifest.json ]]; then
    refuse "public/build/manifest.json is missing. Run npm run build first."
fi
# Without it, npx would run whatever Playwright it finds or installs, outside the lockfile and the audit (T15).
if [[ ! -x e2e/node_modules/.bin/playwright ]]; then
    refuse "e2e/node_modules/.bin/playwright is missing. Run npm ci in e2e/ first."
fi
# A cached config would skip .env.e2e and point the run at the demo database.
if [[ -f bootstrap/cache/config.php ]]; then
    refuse "the config is cached, so .env.e2e would be ignored. Run php artisan config:clear first."
fi
# artisan serve moves to the next free port, which would leave another app answering here.
for url in "$app_url" "$registry_url"; do
    if curl -s -o /dev/null --max-time 2 "$url/"; then
        refuse "something is already answering on $url. Stop it first."
    fi
done

app_key="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
cat > .env.e2e <<EOF
APP_ENV=e2e
APP_DEBUG=false
APP_KEY=${app_key}
APP_URL=${app_url}
DB_CONNECTION=sqlite
DB_DATABASE=${root}/database/e2e.sqlite
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_ENCRYPT=true
MAIL_MAILER=log
WATCHLIST_LOOKUPS_PER_MINUTE=600
RDAP_BOOTSTRAP_URL=${registry_url}/dns.json
RDAP_HOSTS=127.0.0.1
RDAP_ALLOW_HTTP=true
EOF
# Laravel never overrides a variable that's already set, so anything exported in
# this shell would beat .env.e2e: unset every key it sets, and DB_URL, which
# would replace the database settings.
while IFS='=' read -r key _; do
    unset "$key"
done < .env.e2e
unset DB_URL
# Laravel loads .env.e2e instead of .env for every command, and artisan serve
# passes APP_ENV through to the server it starts (validation.md V9).
export APP_ENV=e2e

# Never wipe a database unless Laravel will use exactly this run's settings.
expected="e2e|sqlite|${root}/database/e2e.sqlite|false"
effective="$(php artisan tinker --execute='echo implode("|", [app()->environment(), config("database.default"), config("database.connections.sqlite.database"), var_export(config("app.debug"), true)]);')"
if [[ "$effective" != "$expected" ]]; then
    refuse "Laravel isn't set up for the e2e run (environment|connection|database|debug: $effective), so no database is touched."
fi

rm -f database/e2e.sqlite database/e2e.sqlite-wal database/e2e.sqlite-shm
touch database/e2e.sqlite
php artisan migrate:fresh --force --seed --seeder=E2eSeeder

stop_all() {
    if [[ ${#pids[@]} -gt 0 ]]; then
        kill "${pids[@]}" 2>/dev/null || true
        wait "${pids[@]}" 2>/dev/null || true
    fi
}
trap stop_all EXIT

mkdir -p "$logs"
node e2e/rdap-mock/server.mjs > "$logs/rdap-mock.log" 2>&1 &
pids+=($!)
echo "Fake registry: PID $! on $registry_url"
php artisan serve --host=127.0.0.1 --port=8081 --no-reload > "$logs/serve.log" 2>&1 &
pids+=($!)
echo "Web server: PID $! on $app_url"
php artisan queue:work --sleep=1 --timeout=30 > "$logs/queue.log" 2>&1 &
pids+=($!)
echo "Queue worker: PID $!"

deadline=$((SECONDS + 30))
for check in "web server|$app_url/up" "fake registry|$registry_url/dns.json"; do
    name="${check%%|*}"
    url="${check#*|}"
    until curl -sf -o /dev/null --max-time 2 "$url"; do
        if ((SECONDS >= deadline)); then
            refuse "the $name didn't answer at $url within 30 s. See $logs/."
        fi
        sleep 0.5
    done
done

status=0
(cd e2e && E2E_BASE_URL="$app_url" RECORD="${RECORD:-}" npx --no-install playwright test "$@") || status=$?
echo "Report: $report (logs in $logs/)"
exit "$status"
