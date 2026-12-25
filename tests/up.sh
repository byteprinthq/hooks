#!/usr/bin/env bash
# up.sh <panel>: starts receiver.py beside a test panel. hooks.example.net and other.example.net have addresses that count as public, inside.example.net a
# private one, badcert.example.net a certificate for another name. down.sh <panel> undoes it. Nothing of the tests goes to the internet.
set -e; cd "$(dirname "$0")"; export MSYS_NO_PATHCONV=1
panel=$1-panel-1; me=$1-hookx; net=$1-hookx; work=/tmp/hookx-tls
docker network inspect $net >/dev/null 2>&1 || docker network create --internal --subnet ${SUBNET:-11.77.43.0/24} $net >/dev/null
docker rm -f "$me" >/dev/null 2>&1 || true
docker exec "$panel" sh -c "mkdir -p $work && cd $work && [ -f cert.pem ] || { cd $work && openssl req -x509 -newkey rsa:2048 -nodes -days 30 -subj '/CN=Hooks test' -keyout ca.key -out ca.pem &&
  openssl req -newkey rsa:2048 -nodes -subj '/CN=hooks.example.net' -keyout key.pem -out ask.pem && echo 'subjectAltName=DNS:hooks.example.net,DNS:other.example.net,DNS:inside.example.net,DNS:turn.example.net' > names &&
  openssl x509 -req -in ask.pem -CA ca.pem -CAkey ca.key -CAcreateserial -days 30 -extfile names -out cert.pem; } 2>/dev/null
  grep -q 'HOOKS TEST' /etc/ssl/certs/ca-certificates.crt || { echo '# HOOKS TEST'; cat $work/ca.pem; echo '# HOOKS END'; } >> /etc/ssl/certs/ca-certificates.crt"
docker create --name "$me" --cpu-shares 128 --memory 200m --network $net --network-alias hooks.example.net --network-alias other.example.net --network-alias badcert.example.net --entrypoint python byteprint-game:1 -u /receiver.py /cert.pem /key.pem >/dev/null
for file in cert key; do docker exec "$panel" cat $work/$file.pem > ".$file.pem"; docker cp ".$file.pem" "$me:/$file.pem" >/dev/null; rm ".$file.pem"; done
docker cp receiver.py "$me:/receiver.py" >/dev/null; docker start "$me" >/dev/null
docker network connect --alias inside.example.net "$1_default" "$me"
docker network connect $net "$panel" 2>/dev/null || true
# What the owner of a panel can allow and most do not: pictures of one's own, and further addresses for a server. The test panel takes such things only from here.
docker exec "$panel" sh -c "grep -q HOOKS_TEST /app/.env || printf 'HOOKS_TEST=1\nPTERODACTYL_CLIENT_AVATARS_ENABLED=true\nPTERODACTYL_CLIENT_ALLOCATIONS_ENABLED=true\nPTERODACTYL_CLIENT_ALLOCATIONS_RANGE_START=62500\nPTERODACTYL_CLIENT_ALLOCATIONS_RANGE_END=62600\n' >> /app/.env"
# A worker that has asked something over https before keeps the certificates of that time for a day.
docker exec -u nginx -w /app "$panel" php artisan queue:restart >/dev/null; sleep 5
docker exec "$panel" php -r 'foreach (["hooks", "other", "badcert", "inside"] as $one) { echo $one, " ", dns_get_record("$one.example.net.", DNS_A)[0]["ip"] ?? "not found", "\n"; }'
