#!/usr/bin/env bash
# Builds a throwaway Exponential installation with this extension, for the
# integration test (tests/integration/run.sh).
#
#   tests/integration/setup-site.sh <site dir> <extension checkout>
#
# <site dir> is a clone of the Exponential kernel (se7enxweb/exponential). The
# extension is installed into it with Composer from <extension checkout> (a path
# repository, copied, not linked), Exponential is installed on SQLite with
# bin/php/install.php, and exp_find is activated for the installation, with its
# table and the Solr URL of SOLR_URL (default http://127.0.0.1:8983/solr/ezp-default).
#
# Environment: ADMIN_PASSWORD (the administrator's password, required),
#              SOLR_URL (optional), PHP (the PHP binary, default php),
#              COMPOSER_PHP (optional: the PHP that runs Composer, when it is another one).
set -euo pipefail

site=$(cd "$1" && pwd)
ext=$(cd "$2" && pwd)
php=${PHP:-php}
solr_url=${SOLR_URL:-http://127.0.0.1:8983/solr/ezp-default}
: "${ADMIN_PASSWORD:?ADMIN_PASSWORD must be set}"
# No install report from a test run
export EXP_SETUP_TELEMETRY=${EXP_SETUP_TELEMETRY:-0}

cd "$site"
echo "== Composer: the kernel and se7enxweb/exp_find from $ext"
composer config --no-interaction repositories.exp_find \
    "{\"type\": \"path\", \"url\": \"$ext\", \"options\": {\"symlink\": false}}"
composer require --no-interaction --no-update 'se7enxweb/exp_find:*@dev'
for attempt in 1 2 3; do
    # COMPOSER_PHP: the PHP that runs Composer, so it resolves the packages for that version
    COMPOSER_ROOT_VERSION=dev-main ${COMPOSER_PHP:+"$COMPOSER_PHP"} \
        $( [ -n "${COMPOSER_PHP:-}" ] && command -v composer || echo composer ) update --no-dev --prefer-dist \
        --no-progress --no-interaction && break
    [ "$attempt" = 3 ] && exit 1
    echo "composer update failed (attempt $attempt of 3), retrying"
    sleep $((attempt * 15))
done

test -f extension/ezfind/ezinfo.php || { echo "FAIL: the installer did not put the extension in extension/ezfind"; exit 1; }
echo "PASS: the package is installed in extension/ezfind"
grep -q '"name": "se7enxweb/exp_find"' extension/ezfind/composer.json \
    && echo "PASS: extension/ezfind is se7enxweb/exp_find"

echo "== Exponential: installing on SQLite"
"$php" bin/php/install.php --apply --no-crontab --password="$ADMIN_PASSWORD" --url=http://127.0.0.1:8000

echo "== Inactive until a site enables it"
if "$php" bin/php/ezexec.php --allow-root-user "$ext/tests/integration/active_extensions.php" 2>/dev/null | grep -qx 'ezfind'; then
    echo "FAIL: ezfind is active right after the installation"; exit 1
fi
echo "PASS: ezfind is installed but not active after the installation"

echo "== Activating ezfind (settings/override)"
mkdir -p settings/override
override=settings/override/site.ini.append.php
if [ ! -f "$override" ]; then
    printf '<?php /* #?ini charset="utf-8"?\n\n*/ ?>\n' > "$override"
fi
# A second [ExtensionSettings] block continues the first one.
"$php" -d display_errors=stderr "$ext/tests/integration/ini_append.php" "$override" \
    '[ExtensionSettings]' 'ActiveExtensions[]=ezfind'
# The test signs in to the administration with a password only: no second factor on this
# throwaway installation (the installer enforces it for administrators)
if [ -f settings/override/sevenxauthentication2fa.ini.append.php ]; then
    "$php" "$ext/tests/integration/ini_append.php" settings/override/sevenxauthentication2fa.ini.append.php \
        '[General]' 'Enforce2FA=disabled'
fi
cat > settings/override/solr.ini.append.php <<INI
<?php /* #?ini charset="utf-8"?

[SolrBase]
SearchServerURI=$solr_url

*/ ?>
INI

echo "== Autoloads, the elevation table, caches"
"$php" bin/php/ezpgenerateautoloads.php -e --allow-root-user
"$php" bin/php/ezexec.php --allow-root-user "$ext/tests/integration/create_table.php"
"$php" bin/php/ezcache.php --clear-all --allow-root-user >/dev/null
echo "PASS: site ready in $site"
