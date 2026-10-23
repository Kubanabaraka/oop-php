#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
pgbin="${MLMS_TEST_PGBIN:-/usr/lib/postgresql/18/bin}"
cluster_dir=$(mktemp -d /tmp/mlms-pg-XXXXXX)
"$pgbin/initdb" -D "$cluster_dir/data" -A trust --no-locale > "$cluster_dir/init.log"
trap '"$pgbin/pg_ctl" -D "$cluster_dir/data" -m immediate stop >/dev/null' EXIT
"$pgbin/pg_ctl" -D "$cluster_dir/data" -l "$cluster_dir/server.log" -o "-k $cluster_dir -h 127.0.0.1 -p 55439" start
export MLMS_DB_HOST="$cluster_dir" MLMS_DB_PORT=55439 MLMS_DB_NAME=postgres MLMS_DB_USER="$(id -un)"
psql -h "$cluster_dir" -p 55439 -U "$MLMS_DB_USER" -d postgres -v ON_ERROR_STOP=1 -f app/database/phase1.sql
psql -h "$cluster_dir" -p 55439 -U "$MLMS_DB_USER" -d postgres -v ON_ERROR_STOP=1 -f app/database/customer_portal.sql
# Check migrations can be applied again without damaging existing tables.
psql -h "$cluster_dir" -p 55439 -U "$MLMS_DB_USER" -d postgres -v ON_ERROR_STOP=1 -f app/database/customer_portal.sql
php tests/phase1.php
export MLMS_ISOLATED_TEST=1
python tests/http_phase1.py
