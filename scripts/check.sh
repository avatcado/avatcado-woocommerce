#!/bin/sh
set -eu

wp=${1:?Supply the WordPress version}
wc=${2:?Supply the WooCommerce version}
archives=${3:?Supply the dependency archive folder}
destination=${4:?Supply the plugin output directory}
unset COMPOSER
export COMPOSER_NO_INTERACTION=1
export COMPOSER_AUTH='{}'
composer validate --strict --no-check-lock

# Before registry publication, a CI maintainer can supply an exact public SDK revision.
if [ -n "${AVATCADO_PHP_REVISION:-}" ]; then
    php -r 'exit(preg_match("/\\A[0-9a-f]{40}\\z/", getenv("AVATCADO_PHP_REVISION")) ? 0 : 1);'
    test -z "${AVATCADO_PHP_ZIP:-}${AVATCADO_PHP_SHA256:-}"
    AVATCADO_PHP_ZIP=$(mktemp "${TMPDIR:-/tmp}/avatcado-source.XXXXXXXX")
    curl --proto '=https' --fail --silent --show-error --max-time 60 \
        "https://codeload.github.com/avatcado/avatcado-php/zip/$AVATCADO_PHP_REVISION" -o "$AVATCADO_PHP_ZIP"
    AVATCADO_PHP_SHA256=$(php -r 'echo hash_file("sha256", $argv[1]);' "$AVATCADO_PHP_ZIP")
    export AVATCADO_PHP_ZIP AVATCADO_PHP_SHA256
fi
php scripts/dependencies.php
COMPOSER=composer.test.json composer --no-plugins --no-scripts update --prefer-dist --no-progress
work=$(mktemp -d "${TMPDIR:-/tmp}/avatcado-unit.XXXXXXXX")
vendor/bin/phpunit --log-junit "$work/test-results.xml"
php -r '
    $xml = simplexml_load_file($argv[1]);
    if (!$xml || count($xml->xpath("//testcase")) < 30 || count($xml->xpath("//skipped"))) {
        throw new RuntimeException("The mandatory suite was incomplete.");
    }
' "$work/test-results.xml"
vendor/bin/phpcs
vendor/bin/phpstan analyse --no-progress --memory-limit=512M
php examples/checkout.php > "$work/actual.txt"
printf '%s\n' 'absent continue' 'malformed correct' 'unsupported continue' 'test continue' 'unavailable continue' > "$work/expected.txt"
diff -u "$work/expected.txt" "$work/actual.txt"
sh scripts/verify.sh "$wp" "$wc" "$archives" "$destination"
