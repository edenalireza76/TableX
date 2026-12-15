#!/usr/bin/env bash
# Full regression suite against a fresh WordPress for one TablePress version.
# Usage: ./run-suite.sh 3.5.1
set -u
export MSYS_NO_PATHCONV=1
export TP_VER="${1:-3.5.1}"
cd "$(dirname "$0")"

docker compose down -v >/dev/null 2>&1
docker compose up -d >/dev/null 2>&1
for i in $(seq 1 60); do docker compose exec -T cli test -f /var/www/html/wp-config.php 2>/dev/null && break; sleep 2; done
for i in $(seq 1 30); do docker compose exec -T cli wp db check >/dev/null 2>&1 && break; sleep 2; done

wpc() { docker compose exec -T cli wp "$@" 2>&1; }

wpc core install --url=http://localhost:8088 --title=TableXTest --admin_user=admin --admin_password=admin-test-pass --admin_email=admin@example.test --skip-email | tail -1
wpc config set WP_DEBUG_LOG true --raw | tail -1
wpc plugin activate tablepress tablex | tail -1

status=0
echo "=== TablePress $TP_VER: seed";      wpc eval-file /tests/seed.php --user=admin          | tail -3 || status=1
echo "=== TablePress $TP_VER: import";    out=$(wpc eval-file /tests/test-import.php --user=admin); echo "$out" | grep -E "FAIL|RESULT|warnings"; echo "$out" | grep -q "0 failed" || status=1
echo "=== TablePress $TP_VER: sync";      out=$(wpc eval-file /tests/test-sync.php --user=admin);   echo "$out" | grep -E "FAIL|RESULT|Fatal|Error"; echo "$out" | grep -q "0 failed" || status=1
echo "=== TablePress $TP_VER: editor";    out=$(wpc eval-file /tests/test-editor.php --user=admin); echo "$out" | grep -E "FAIL|RESULT|Fatal|Error|Warning|Deprecated"; echo "$out" | grep -q "0 failed" || status=1
echo "=== TablePress $TP_VER: design";    out=$(wpc eval-file /tests/test-design.php --user=admin); echo "$out" | grep -E "FAIL|RESULT|Fatal|Error|Warning|Deprecated"; echo "$out" | grep -q "0 failed" || status=1
echo "=== TablePress $TP_VER: release";   out=$(wpc eval-file /tests/test-release.php --user=admin); echo "$out" | grep -E "FAIL|RESULT|Fatal|Error|Warning|Deprecated"; echo "$out" | grep -q "0 failed" || status=1
echo "=== TablePress $TP_VER: perf";      out=$(wpc eval-file /tests/test-perf.php --user=admin);   echo "$out" | grep -E "PASS|FAIL|RESULT|cached|Fatal|Error"; echo "$out" | grep -q "0 failed" || status=1
wpc plugin deactivate tablepress | tail -1
echo "=== TablePress $TP_VER: inactive";  out=$(wpc eval-file /tests/test-inactive.php --user=admin); echo "$out" | grep -E "FAIL|RESULT|version|Fatal|Error"; echo "$out" | grep -q "0 failed" || status=1
echo "=== debug.log";                     docker compose exec -T wp sh -c 'cat /var/www/html/wp-content/debug.log 2>/dev/null | grep -iE "tablex|Fatal" | sort | uniq -c | head -20'
echo "SUITE_STATUS=$status"
exit $status
