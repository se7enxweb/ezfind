#!/usr/bin/env bash
# Integration test of exp_find on an installation built by setup-site.sh, with Solr
# running at the URL that script wrote into settings/override/solr.ini.append.php.
#
#   tests/integration/run.sh <site dir>
#
# 1. indexes the whole installation (bin/php/updatesearchindexsolr.php --clean)
# 2. search_checks.php: publish, find through eZSearch and fetch( ezfind, search ),
#    facets, filters, more like this, removal
# 3. the web: content/search of the site and of the administration, the admin's
#    eZ Find tab (ezfind/elevate), through PHP's built-in web server
# 4. no PHP deprecation, warning or error from the extension in the logs
#
# Environment: ADMIN_PASSWORD (required), PHP (default php), WEB_PORT (default 8000).
set -uo pipefail

site=$(cd "$1" && pwd)
php=${PHP:-php}
port=${WEB_PORT:-8000}
: "${ADMIN_PASSWORD:?ADMIN_PASSWORD must be set}"
cd "$site"
fail=0
pass() { echo "PASS: $*"; }
failed() { echo "FAIL: $*"; fail=$((fail + 1)); }
# The start of a page that failed a check, without its markup
show() { sed -e 's/<[^>]*>//g' -e '/^[[:space:]]*$/d' <<<"$1" | head -25 | sed 's/^/    | /'; }

echo "== Index"
if "$php" -d error_reporting=-1 extension/ezfind/bin/php/updatesearchindexsolr.php -s admin --clean --allow-root-user; then
    pass "updatesearchindexsolr.php indexed the installation"
else
    failed "updatesearchindexsolr.php exited with $?"
fi

echo "== Search checks"
# Letters only, see search_checks.php
word="web$(head -c 512 /dev/urandom | tr -dc 'a-z' | head -c 12)"
if EXPFIND_WEB_WORD="$word" "$php" -d error_reporting=-1 bin/php/ezexec.php -s admin --allow-root-user \
        extension/ezfind/tests/integration/search_checks.php; then
    pass "search_checks.php"
else
    failed "search_checks.php"
    # The kernel's handler prints only "An unexpected error has occurred" on the command
    # line; the exception itself is in the error log
    for log in $(find var -name 'error.log' 2>/dev/null); do
        echo "== $log"
        tail -15 "$log"
    done
fi

echo "== Web: PHP's built-in server on 127.0.0.1:$port"
# The kernel's router for the built-in server (what exp:velocity's php engine runs): the
# rewrite rules of .htaccess, so URLs carry no index.php
EXP_VELOCITY_ROOT="$site" "$php" -d error_reporting=-1 -S "127.0.0.1:$port" -t "$site" bin/php/velocity-router.php \
    > var/log/expfind-web.log 2>&1 &
server=$!
trap 'kill $server 2>/dev/null' EXIT
for _ in $(seq 1 30); do
    curl -s -o /dev/null "http://127.0.0.1:$port/Q/health" && break
    sleep 1
done

# content/search answers a search text with a redirect to its view parameters, (text)/<word>
page=$(curl -s -L -w '\n%{http_code}' "http://127.0.0.1:$port/site/content/search?SearchText=$word")
code=${page##*$'\n'}
if [ "$code" = 200 ] && grep -q "Web $word" <<<"$page"; then
    pass "the site's content/search lists \"Web $word\""
else
    failed "the site's content/search ($code) does not list \"Web $word\""
    show "$page"
fi

jar=$(mktemp)
curl -s -o /dev/null -c "$jar" -b "$jar" "http://127.0.0.1:$port/admin/user/login"
curl -s -o /dev/null -c "$jar" -b "$jar" --data-urlencode "Login=admin" \
    --data-urlencode "Password=$ADMIN_PASSWORD" --data-urlencode "LoginButton=Login" \
    "http://127.0.0.1:$port/admin/user/login"

page=$(curl -s -w '\n%{http_code}' -b "$jar" "http://127.0.0.1:$port/admin/ezfind/elevate")
code=${page##*$'\n'}
if [ "$code" = 200 ] && grep -q 'name="ezfind-elevate-searchquery"\|ezfind-elevate\|ezfind/elevate' <<<"$page" \
        && ! grep -q 'name="LoginButton"' <<<"$page"; then
    pass "the admin's eZ Find tab (ezfind/elevate) opens for the administrator"
else
    failed "the admin's eZ Find tab (ezfind/elevate) answered $code"
    show "$page"
fi

page=$(curl -s -L -w '\n%{http_code}' -b "$jar" "http://127.0.0.1:$port/admin/content/search?SearchText=$word")
code=${page##*$'\n'}
if [ "$code" = 200 ] && grep -q "Web $word" <<<"$page"; then
    pass "the admin's content/search lists \"Web $word\""
else
    failed "the admin's content/search ($code) does not list \"Web $word\""
    show "$page"
fi
rm -f "$jar"

echo "== Logs: nothing from the extension"
# PHP's messages name the file: "<Deprecated|Warning|Notice|...> ... in <path> on line <n>"
problems=$(grep -rhiE '(deprecated|warning|notice|error).* in [^ ]*extension/ezfind/[^ ]* on line' var/log var/*/log 2>/dev/null \
    | sort | uniq -c | sort -rn | head -20)
if [ -z "$problems" ]; then
    pass "no deprecation, warning or error from the extension in var/log"
else
    failed "the extension wrote to the logs:"
    echo "$problems"
fi

if [ "$fail" != 0 ]; then
    echo "== The web server's log"
    tail -30 var/log/expfind-web.log
fi

echo
[ "$fail" = 0 ] && echo "PASS: exp_find integration test" || echo "FAIL: $fail check(s) of the exp_find integration test"
exit "$fail"
