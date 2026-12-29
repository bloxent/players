#!/usr/bin/env bash
# run.sh <panel> [server uuid] [name]: every test, on a test panel of this computer that has the extension installed. Not on a panel people use.
# With a running Java server and somebody on it who may lose what they carry, boxes and bundles are tried in the real game too.
# lift.php, attack.php, games.php and panel.php each make a server of their own on the panel and delete it again. Exit 0 when everything is right.
[ -n "$1" ] || { echo "usage: run.sh <panel> [server uuid] [name]"; exit 2; }
cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; box=$1-panel-1; bad=0
trap 'docker exec "$box" rm -rf /tmp/plrs-run' EXIT
docker exec "$box" sh -c 'rm -rf /tmp/plrs-run; mkdir -p /tmp/plrs-run' && tar -cf - php tests resources database plans.json | docker exec -i "$box" tar -C /tmp/plrs-run -xf - || exit 2
for test in units box many pictures desk others plans lift attack games panel; do
    echo "--- $test"
    out=$(docker exec "$box" timeout 900 php "/tmp/plrs-run/tests/$test.php" 2>&1) || { bad=1; echo "$out" | grep '^WRONG' | head -40; }
    echo "$out" | tail -1
    # One that fell over in the middle may still end with 0: only the last line of a whole run counts.
    echo "$out" | tail -1 | grep -qE '^([0-9]+ right|[0-9]+ asked, 0 wrong|All [0-9]+ right\.?)$' || { bad=1; echo "WRONG $test did not come to its end"; echo "$out" | grep -v '^ *$' | head -5; }
done
if [ -n "$2" ] && [ -n "$3" ]; then
    for test in live-box live-hard; do
        echo "--- $test"
        out=$(docker exec "$box" timeout 2400 php "/tmp/plrs-run/tests/$test.php" "$2" "$3" 2>&1) || bad=1
        echo "$out" | tail -30
        echo "$out" | tail -1 | grep -qE '^[0-9]+ right$' || bad=1
    done
fi
exit $bad
