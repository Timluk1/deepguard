#!/usr/bin/env bash
# DepGuard: web server + queue worker. Ctrl+C stops both.
# ./start.sh --dev also starts the Vite dev server with hot reload.
set -euo pipefail
cd "$(dirname "$0")"

pids=()
cleanup() { kill "${pids[@]}" 2>/dev/null || true; }
trap cleanup EXIT INT TERM

php -S 127.0.0.1:8000 -t public & pids+=($!)
php bin/console messenger:consume async -vv & pids+=($!)
if [ "${1:-}" = '--dev' ]; then
    npm run dev & pids+=($!)
fi

echo 'App:     http://127.0.0.1:8000/'
echo 'Mailpit: http://localhost:8025/'
wait
