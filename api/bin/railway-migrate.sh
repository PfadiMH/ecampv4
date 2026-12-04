#!/bin/sh
# Railway pre-deploy: run the migrations. The staging database sleeps when idle and
# refuses the first connections while it wakes up, so wait for it (up to ~3 min)
# instead of failing the deploy.
set -u
i=0
until php /app/bin/console dbal:run-sql --no-interaction 'SELECT 1' >/dev/null 2>&1; do
    i=$((i + 1))
    if [ "$i" -ge 18 ]; then
        echo "database not reachable after $i attempts" >&2
        break
    fi
    echo "waiting for the database ($i)..."
    sleep 10
done
exec php -d memory_limit=-1 /app/bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
