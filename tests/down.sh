#!/usr/bin/env bash
# down.sh <panel>: takes away everything up.sh made.
export MSYS_NO_PATHCONV=1; panel=$1-panel-1
docker rm -f "$1-hookx" >/dev/null 2>&1; docker network disconnect "$1-hookx" "$panel" 2>/dev/null; docker network rm "$1-hookx" >/dev/null 2>&1
docker exec "$panel" sh -c "cp /etc/ssl/certs/ca-certificates.crt /tmp/hookx-ca && sed '/^# HOOKS TEST/,/^# HOOKS END/d' /tmp/hookx-ca > /etc/ssl/certs/ca-certificates.crt; cp /app/.env /tmp/hookx-env && grep -vE '^HOOKS_TEST=|^PTERODACTYL_CLIENT_(AVATARS|ALLOCATIONS)_' /tmp/hookx-env > /app/.env; rm -rf /tmp/hookx-env /tmp/hookx-ca /tmp/hookx-tls /tmp/hookx"
