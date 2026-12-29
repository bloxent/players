#!/usr/bin/env bash
# tests/alone.sh [part ...]: the tests that need no running panel. Everything happens in one container that is gone afterwards.
#   units   what reads and calculates    box   boxes and bundles, in a small stand-in for the game    many   300 on, 20,000 known: how long it takes
cd "$(dirname "$0")/.." || exit 2
here=$(cygpath -m "$PWD" 2>/dev/null || pwd); parts=${*:-units box many}
MSYS_NO_PATHCONV=1 docker run --rm --memory 900m --cpus 1 --network none --entrypoint sh -v "$here:/app/extensions/players:ro" ghcr.io/pterodactyl/panel:v2.0.0 -c "
cd /app/extensions/players/tests; php base.php >/tmp/base 2>&1 && grep -q '^made' /tmp/base || { head -c 3000 /tmp/base; echo; echo 'did not run, the panel could not be made'; exit 1; }
cp /tmp/players.sqlite /tmp/fresh; bad=0
for part in $parts; do cp /tmp/fresh /tmp/players.sqlite; echo \"\$part:\"; php -d auto_prepend_file=/app/extensions/players/tests/env.php \$part.php 2>/tmp/err; code=\$?; [ \$code = 0 ] || { bad=1; echo \"\$part: FAILED (\$code)\"; }; head -c 2500 /tmp/err; done; exit \$bad"
