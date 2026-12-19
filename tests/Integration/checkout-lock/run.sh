#!/usr/bin/env bash
set -euo pipefail

# Start a new loopback-only instance. No application settings or live data are used.
export MYSQL_PASSWORD
MYSQL_PASSWORD="$(openssl rand -hex 24)"
instance="$(docker run -d --rm -p 127.0.0.1::3306 \
  -e MYSQL_DATABASE=checkout_lock_test -e MYSQL_USER=checkout_test \
  -e MYSQL_PASSWORD -e MYSQL_RANDOM_ROOT_PASSWORD=yes mysql:8.4)"
trap 'docker stop "$instance" >/dev/null' EXIT
export CHECKOUT_TEST_PORT
CHECKOUT_TEST_PORT="$(docker port "$instance" 3306/tcp | cut -d: -f2)"
for attempt in {1..60}; do
  if docker exec "$instance" mysqladmin --protocol=tcp -h 127.0.0.1 ping --silent >/dev/null 2>&1; then
    php "$(dirname "$0")/tenant-lock.php"
    exit 0
  fi
  sleep 1
done
echo "MySQL did not start within 60 seconds." >&2
exit 1
