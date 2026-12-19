#!/bin/sh
set -eu

wp=${1:?Supply the WordPress version}
wc=${2:?Supply the WooCommerce version}
archives=${3:?Supply the verified dependency archive folder}
destination=${4:?Supply a new output directory}
mkdir "$destination"
archive="$destination/avatcado-woocommerce-0.1.0.zip"
work=$(mktemp -d "${TMPDIR:-/tmp}/avatcado-store.XXXXXXXX")
export TZ=UTC

php scripts/package.php build "$archive"
php scripts/package.php verify "$archive"
php -r '
    copy($argv[1], $argv[2]);
    $zip = new ZipArchive();
    $zip->open($argv[2]);
    $zip->deleteName("avatcado-woocommerce/src/Checkout.php");
    $zip->close();
' "$archive" "$work/broken.zip"
if php scripts/package.php verify "$work/broken.zip" >"$work/invalid.log" 2>&1; then
    echo 'Verification accepted a damaged plugin.'
    exit 1
fi

php scripts/site.php "$work/shop" "$archives" "$wp" "$wc"
unzip -q "$archive" -d "$work/shop/wordpress/wp-content/plugins/"
cp scripts/boot.php scripts/consumer.php "$work/"
(
    cd "$work"
    for phase in install activate defaults local remote required; do
        php boot.php "$work/shop" "$phase" > "$phase.log" 2>&1 || { cat "$phase.log"; exit 1; }
        cat "$phase.log"
    done
    grep -Fxq 'WordPress installed.' install.log
    grep -Fxq 'Extensions activated.' activate.log
    grep -Fxq 'Default and merchant settings passed.' defaults.log
    grep -Fxq 'Local checkout passed.' local.log
    grep -Fxq 'Block order, staff recheck, erasure and classic order passed.' remote.log
    grep -Fxq 'Required field, negative review, order edit and permissions passed.' required.log
)
echo 'Installed checkout checks passed and the broken ZIP was rejected.'
