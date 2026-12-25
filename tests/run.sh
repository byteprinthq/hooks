#!/usr/bin/env bash
# run.sh <stack>: all tests on a stack of its own (<stack>-panel-1, with a real Wings), one line for each part, about twenty-five minutes. Never on a panel
# that others use: health.sh stops its database, names.sh changes its name service, every.php uses each part of it. Run up.sh <stack> before and down.sh after.
cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; stack=${1:?the stack, by its name}; panel=$stack-panel-1; bad=0
[ "$stack" = byteprint-cloud ] && { echo "not on the shared panel"; exit 2; }
docker exec "$panel" sh -c 'rm -rf /tmp/hookx; mkdir -p /tmp/hookx; for log in /app/storage/logs/laravel-*.log; do : > $log; done' && tar --exclude=./node_modules --exclude=./.git --exclude=./art --exclude=./dist --exclude=./.kit -cf - . | docker exec -i "$panel" tar -C /tmp/hookx -xmf - || exit 2
part() { # name, command...
    local name=$1; shift; out=$("$@" 2>&1); code=$?
    # A script that breaks off can still end with 0: only its own last count says that it got to the end.
    [ $code = 0 ] && echo "$out" | grep -Eq ' asked, 0 wrong$|^health: fine$' || { bad=1; echo "$out" | grep -v '^ *$' | tail -20; }
    echo "$name: $(echo "$out" | grep -E ' asked, |^health: ' | tr '\n' ' ' | grep . || echo 'did not get to the end')"
}
php() { docker exec -u nginx -w /tmp/hookx -e ROOT_WORD="$ROOT_WORD" "$panel" timeout 580 php "tests/$1.php"; }
for one in ${PARTS:-every units offers rights delivery}; do part $one php $one; done
[ -n "$PARTS" ] || { part verify bash tests/verify.sh "$stack"; part names bash tests/names.sh "$stack"; part health bash tests/health.sh "$stack"; part gone php gone; }
docker exec "$panel" sh -c 'rm -rf /tmp/hookx /tmp/hookx-*; grep -l "Failed to load \"hooks\"" /app/storage/logs/laravel-*.log' && { echo "the panel could not load Hooks"; bad=1; }
exit $bad
