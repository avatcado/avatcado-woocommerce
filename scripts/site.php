<?php

declare(strict_types=1);

// The official WordPress release and plugin archives are pinned after file checksum verification.
$versions = [
    'wordpress.7.2' => '1c2cc8b25bf47aedc0bf5efcdd3188280cadab326ef40f2f90f84940517889a7',
    'wordpress.7.1.5' => 'cd44160a3fcce179fe170331132fcfc05e84e2f9284e2aad38df2aea6edaeab1',
    'woocommerce.11.4.1' => '6070f03b539574e8f74e1fecbe46f310f8319bdc5b75e67f2c080c1f0834b478',
    'woocommerce.11.3.2' => 'fc14c4f29b37ce23074bddd243784dcffdd4f991cfe87c24c2a5ff3278881455',
    'sqlite-database-integration.3.2.1' => '931fb6767b8296e69eb6e681725f4b194cc7faabb9b0976150553d14277bf798',
];

if (PHP_SAPI !== 'cli' || $argc !== 5) {
    throw new RuntimeException('Supply a new site directory, dependency archive folder and two versions.');
}
[, $root, $archives, $wp, $woo] = $argv;
if (!mkdir($root, 0700)) {
    throw new RuntimeException('A fresh site directory is mandatory.');
}
$plugins = $root . '/wordpress/wp-content/plugins';

$packages = [
    "wordpress.$wp" => $root,
    "woocommerce.$woo" => $plugins,
    'sqlite-database-integration.3.2.1' => $plugins,
];
foreach ($packages as $name => $directory) {
    $package = $archives . '/' . $name . '.zip';
    if (!isset($versions[$name]) || !hash_equals($versions[$name], hash_file('sha256', $package))) {
        throw new RuntimeException('Unexpected WordPress dependency archive.');
    }
    $zip = new ZipArchive();
    if ($zip->open($package, ZipArchive::RDONLY) !== true || !$zip->extractTo($directory)) {
        throw new RuntimeException('WordPress dependency extraction failed.');
    }
    $zip->close();
}
$content = dirname($plugins);
if (
    !copy($plugins . '/sqlite-database-integration/db.copy', $content . '/db.php')
    || !copy(__DIR__ . '/site-config.php', $root . '/wordpress/wp-config.php')
    || !mkdir($content . '/mu-plugins', 0700)
    || !copy(__DIR__ . '/offline.php', $content . '/mu-plugins/offline.php')
) {
    throw new RuntimeException('Unable to prepare offline WordPress.');
}
echo "Prepared WordPress $wp and WooCommerce $woo." . PHP_EOL;
