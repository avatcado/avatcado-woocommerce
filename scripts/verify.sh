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

# Separate the two installed candidates while keeping the direct ZIP at its existing path.
mkdir "$destination/wordpress-org"
name=$(basename "$archive")
directory="$destination/wordpress-org/avatcado-vat-checks-for-woocommerce-${name#avatcado-woocommerce-}"
php scripts/package.php build "$directory" --wordpress-org
php scripts/package.php verify "$directory" --wordpress-org
if php scripts/package.php verify "$directory" >"$work/wrong-channel.log" 2>&1 ||
    php scripts/package.php verify "$archive" --wordpress-org >"$work/wrong-domain.log" 2>&1; then
    echo 'Verification accepted a ZIP from the wrong distribution.'
    exit 1
fi
php -r '
    $zip = new ZipArchive();
    $slug = "avatcado-vat-checks-for-woocommerce";
    if ($zip->open($argv[1], ZipArchive::RDONLY) !== true) exit(1);
    $main = $zip->getFromName($slug . "/avatcado-woocommerce.php");
    if (!is_string($main) || !str_contains($main, "Text Domain: " . $slug . "\n")) exit(1);
    if ($zip->locateName($slug . "/src/PrivateSdk/Http/CurlTransport.php") !== false) exit(1);
    $direct = new ZipArchive();
    if ($direct->open($argv[2], ZipArchive::RDONLY) !== true) exit(1);
    $root = "avatcado-woocommerce/";
    if ($direct->locateName($root . "src/PrivateSdk/Http/CurlTransport.php") === false) exit(1);
    if ($direct->getFromName($root . "sdk-license.txt") !== $zip->getFromName($slug . "/sdk-license.txt")) exit(1);
    for ($i = 0; $i < $zip->numFiles; ++$i) {
        $path = $zip->getNameIndex($i);
        if (!str_starts_with($path, $slug . "/")) exit(1);
        if (str_ends_with($path, ".php") && str_contains($zip->getFromIndex($i), "\x27avatcado-woocommerce\x27")) exit(1);
    }
' "$directory" "$archive"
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

cp scripts/boot.php scripts/consumer.php scripts/sdk-consumer.php "$work/"
check_store() (
    package=$1
    slug=$2
    shop="$work/$slug"
    php scripts/site.php "$shop" "$archives" "$wp" "$wc"
    unzip -q "$package" -d "$shop/wordpress/wp-content/plugins/"
    cd "$shop"
    for phase in install activate defaults local remote required sdk; do
        php "$work/boot.php" "$shop" "$phase" "$slug" > "$phase.log" 2>&1 || { cat "$phase.log"; exit 1; }
        cat "$phase.log"
    done
    grep -Fxq 'WordPress installed.' install.log
    grep -Fxq 'Extensions activated.' activate.log
    grep -Fxq 'Default and merchant settings passed.' defaults.log
    grep -Fxq 'Local checkout passed.' local.log
    grep -Fxq 'Block order, staff recheck, erasure and classic order passed.' remote.log
    grep -Fxq 'Required field, negative review, order edit and permissions passed.' required.log
    grep -Fxq 'Installed SDK and transport checks passed.' sdk.log
)
check_store "$archive" avatcado-woocommerce
check_store "$directory" avatcado-vat-checks-for-woocommerce
echo 'Installed checkout checks passed and the broken ZIP was rejected.'
