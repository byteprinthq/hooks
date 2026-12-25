#!/usr/bin/env bash
# verify.sh <stack>: runs the four examples of docs/verify as they are and lets Hooks send to them. After up.sh, with the files in /tmp/hookx.
cd "$(dirname "$0")/../docs/verify"; export MSYS_NO_PATHCONV=1; s=$1; panel=$s-panel-1
key=$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')
end() { for one in php node python go; do docker rm -f "$s-hookx-$one" >/dev/null 2>&1; done; }
trap end EXIT; end
one() { # name image file command...
  local name=$1 image=$2 file=$3; shift 3
  docker create --name "$s-hookx-$name" --cpu-shares 128 --memory 700m --network "$s"_default --network-alias "verify-$name" -e HOOKS_KEY="$key" -e GOCACHE=/tmp/go --workdir /w --entrypoint "" "$image" "$@" >/dev/null && docker cp "$file" "$s-hookx-$name:/w/$file" >/dev/null && docker start "$s-hookx-$name" >/dev/null
}
one php php:8.4-cli-alpine receive.php php -S 0.0.0.0:8080 receive.php &&
one node node:24-alpine receive.mjs node receive.mjs &&
one python ghcr.io/pterodactyl/yolks:python_3.13 receive.py python -u receive.py &&
one go golang:1.25-alpine receive.go go run receive.go || exit 2
for i in $(seq 60); do docker exec "$panel" sh -c 'for n in php node python go; do nc -z -w 1 verify-$n 8080 || exit 1; done' 2>/dev/null && break; sleep 1; done
docker exec -u nginx -w /tmp/hookx -e VERIFY_KEY="$key" "$panel" timeout 120 php tests/verify.php; code=$?
[ $code = 0 ] || for one in php node python go; do echo "--- $one"; docker logs --tail 8 "$s-hookx-$one"; done
exit $code
