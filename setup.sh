#!/usr/bin/env bash
# DepGuard: first-time setup on Linux / macOS.
# Can be re-run; demo data is recreated each time.
set -euo pipefail
cd "$(dirname "$0")"

ADMIN_PASSWORD='admin123'
step() { printf '\n\033[36m==> %s\033[0m\n' "$1"; }
fail() { printf '\033[31m%s\033[0m\n' "$1"; exit 1; }

step 'Checking tools'
for tool in php composer npm; do
    command -v "$tool" >/dev/null || fail "'$tool' not found in PATH."
done
missing=()
for ext in pdo_pgsql intl mbstring openssl curl; do
    php -m | grep -qix "$ext" || missing+=("$ext")
done
[ ${#missing[@]} -eq 0 ] || fail "PHP extensions not enabled: ${missing[*]}"

if command -v docker >/dev/null; then
    step 'docker compose up -d (PostgreSQL + Mailpit)'
    docker compose up -d || true
fi

step 'Waiting for PostgreSQL on 127.0.0.1:5432'
for i in $(seq 1 30); do
    php -r 'exit(@fsockopen("127.0.0.1", 5432) ? 0 : 1);' && break
    [ "$i" -eq 30 ] && fail 'PostgreSQL is not reachable. Run: docker compose up -d'
    sleep 2
done
sleep 3

step 'Admin password hash -> .env.local'
if [ -f .env.local ] && grep -q "ADMIN_PASSWORD_HASH='\$2" .env.local; then
    echo '   .env.local already has a hash, skipping.'
else
    hash=$(php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT);' "$ADMIN_PASSWORD")
    printf "###> app/admin ###\nADMIN_PASSWORD_HASH='%s'\n###< app/admin ###\n" "$hash" > .env.local
    echo "   Admin: admin / $ADMIN_PASSWORD"
fi

step 'composer install'
composer install --no-interaction

step 'npm install && npm run build'
npm install
npm run build

step 'Migrations'
php bin/console doctrine:migrations:migrate -n

step 'Demo data (fixtures)'
php bin/console doctrine:fixtures:load -n

step 'Scanning demo project via OSV.dev (needs internet)'
php bin/console app:projects:rescan --sync || echo '   (scan failed, can be repeated later)'

printf '\n\033[32mDone. Now run ./start.sh\033[0m\n'
echo '  User:  demo@depguard.local / Demo-Pass-2026!'
echo "  Admin (/admin/users): admin / $ADMIN_PASSWORD"
