#!/usr/bin/env bash
# names.sh <panel>: names.php with names.py as the name service of the panel; afterwards the usual one is back. After up.sh, with the files in /tmp/hookx.
cd "$(dirname "$0")"; export MSYS_NO_PATHCONV=1; panel=$1-panel-1; me=$1-hookx-names
back() { docker exec "$panel" sh -c '[ -f /tmp/hookx-resolv ] && cat /tmp/hookx-resolv > /etc/resolv.conf && rm /tmp/hookx-resolv'; docker rm -f "$me" >/dev/null 2>&1; docker exec -u nginx -w /app "$panel" php artisan queue:restart >/dev/null; }
trap back EXIT
docker rm -f "$me" >/dev/null 2>&1
docker create --name "$me" --cpu-shares 128 --memory 100m --network "$1_default" --entrypoint python byteprint-game:1 -u /names.py "$(docker inspect -f "{{(index .NetworkSettings.Networks \"$1-hookx\").IPAddress}}" "$1-hookx")" >/dev/null && docker cp names.py "$me:/names.py" >/dev/null && docker network connect "$1-hookx" "$me" && docker start "$me" >/dev/null || exit 2
ip=$(docker inspect -f "{{(index .NetworkSettings.Networks \"$1_default\").IPAddress}}" "$me")
docker exec "$panel" sh -c "cp /etc/resolv.conf /tmp/hookx-resolv && echo 'nameserver $ip' > /etc/resolv.conf"
docker exec -u nginx -w /app "$panel" php artisan queue:restart >/dev/null; sleep 5
docker exec -u nginx -w /tmp/hookx "$panel" timeout 200 php tests/names.php; code=$?
exit $code
