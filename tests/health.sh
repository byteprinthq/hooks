#!/usr/bin/env bash
# health.sh <stack>: takes the parts of a stack of its own away, one after the other, and looks at what the health address says. Never on a shared panel.
export MSYS_NO_PATHCONV=1; s=$1; panel=$s-panel-1; bad=0
ask() { docker exec -u nginx -w /tmp/hookx "$panel" timeout 100 php tests/health.php "$@" || bad=1; }
[ "$s" = byteprint-cloud ] && { echo "not on the shared panel"; exit 2; }
trap 'docker exec "$s-cache-1" redis-cli config set maxmemory 0 >/dev/null 2>&1; docker start "$s-database-1" "$s-cache-1" "$s-wings-1" >/dev/null; docker exec "$panel" sh -c "pkill -CONT -f queue:work; pkill -CONT crond" 2>/dev/null' EXIT
ask well
docker stop -t 2 "$s-wings-1" >/dev/null; ask down node; docker start "$s-wings-1" >/dev/null
# There, but full or read-only
docker exec "$s-cache-1" redis-cli config set maxmemory 1 >/dev/null; sleep 6; ask gone "room in the cache"; docker exec "$s-cache-1" redis-cli config set maxmemory 0 >/dev/null
ask version keep; docker exec "$s-cache-1" redis-cli config set maxmemory 1 >/dev/null; ask down cache not_written; docker exec "$s-cache-1" redis-cli config set maxmemory 0 >/dev/null; ask version
sql() { docker exec -e MYSQL_PWD="${ROOT_WORD:?the password of the database of this test stack}" "$s-database-1" sh -c '$(command -v mariadb || command -v mysql) -uroot -e "$1"' - "$1"; }
sql 'set global read_only = 1'; ask down database not_written; sql 'set global read_only = 0'
# Not there at all
docker stop -t 2 "$s-cache-1" >/dev/null; ask gone cache; docker start "$s-cache-1" >/dev/null; sleep 5
docker stop -t 5 "$s-database-1" >/dev/null; ask gone database; docker start "$s-database-1" >/dev/null; sleep 20
docker exec "$panel" pkill -STOP crond; sleep 190; ask down scheduler; docker exec "$panel" pkill -CONT crond
docker exec "$panel" pkill -STOP -f queue:work; sleep 305; ask down queue; docker exec "$panel" pkill -CONT -f queue:work
echo "health: $([ $bad = 0 ] && echo fine || echo WRONG)"; exit $bad
