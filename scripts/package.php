<?php

declare(strict_types=1);

$forWordPressOrg = PHP_SAPI === 'cli' && $argc === 4 && $argv[3] === '--wordpress-org';
if (PHP_SAPI !== 'cli' || (!$forWordPressOrg && $argc !== 3) || !in_array($argv[1], ['build', 'verify'], true)) {
    throw new RuntimeException('Use build or verify with an output path and optionally --wordpress-org.');
}
$slug = $forWordPressOrg ? 'avatcado-vat-checks-for-woocommerce' : 'avatcado-woocommerce';

/** Scope SDK symbols without rewriting string literals, resource names or plugin symbols. */
function scopedSource(string $source): string
{
    $result = '';
    foreach (token_get_all($source, TOKEN_PARSE) as $token) {
        if (is_string($token)) {
            $result .= $token;
            continue;
        }
        [$type, $text] = $token;
        if (in_array($type, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            $name = ltrim($text, '\\');
            if (
                ($name === 'Avatcado' || str_starts_with($name, 'Avatcado\\'))
                && !str_starts_with($name, 'Avatcado\\WooCommerce')
            ) {
                $text = ($text[0] === '\\' ? '\\' : '')
                    . 'Avatcado\\WooCommerce\\PrivateSdk' . substr($name, strlen('Avatcado'));
            }
        }
        $result .= $text;
    }
    token_get_all($result, TOKEN_PARSE);
    return $result;
}

$base = dirname(__DIR__);
$sdk = $base . '/vendor/avatcado/avatcado';
$entries = [];
foreach (['LICENSE', 'readme.txt', 'uninstall.php', 'avatcado-woocommerce.php'] as $name) {
    $entries[$name] = file_get_contents($base . '/' . $name);
}
$entries['sdk-license.txt'] = file_get_contents($sdk . '/LICENSE');
$sdkFiles = ['LICENSE' => hash('sha256', $entries['sdk-license.txt'])];
foreach ([$base . '/src' => 'src/', $sdk . '/src' => 'src/PrivateSdk/'] as $directory => $prefix) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $relative = substr($file->getPathname(), strlen($directory) + 1);
        if ($file->isLink() || !preg_match('~\A(?:[a-zA-Z0-9_]+/)*[a-zA-Z0-9_]+\.php\z~', $relative)) {
            throw new RuntimeException('Unexpected plugin or SDK source.');
        }
        $source = file_get_contents($file->getPathname());
        if ($prefix === 'src/PrivateSdk/') {
            $sdkFiles['src/' . $relative] = hash('sha256', $source);
        } elseif (str_starts_with($relative, 'PrivateSdk/')) {
            throw new RuntimeException('Only the reviewed PHP SDK may supply private classes.');
        }
        $entries[$prefix . $relative] = scopedSource($source);
    }
}

// Pin the actual files we scope, independent of how Composer obtained the archive.
ksort($sdkFiles, SORT_STRING);
$manifest = '';
foreach ($sdkFiles as $path => $digest) {
    $manifest .= $digest . '  ' . $path . "\n";
}
$expected = '8f8113b66e6b4900263cd9e3977be7825de8df2d9d3adfff29555571099740e1';
if (!hash_equals($expected, hash('sha256', $manifest))) {
    throw new RuntimeException('Install the reviewed PHP SDK source and license listed in CONTRIBUTING.md.');
}

$required = [
    'src/Checkout.php',
    'src/Integration.php',
    'src/PrivateSdk/Client.php',
    'src/PrivateSdk/VatFormat.php',
    'src/PrivateSdk/RegistrationStatus.php',
];
foreach ($required as $key) {
    if (empty($entries[$key])) {
        throw new RuntimeException('The plugin or SDK is incomplete.');
    }
}
// The directory derives its slug from the display name. Keep the GitHub URL and order keys unchanged.
if ($forWordPressOrg) {
    require_once __DIR__ . '/wordpress/adapt.php';
    adaptWordPressSdk($entries);
    $main = 'avatcado-woocommerce.php';
    $entries[$main] = str_replace(
        " * Text Domain: avatcado-woocommerce\n",
        " * Text Domain: $slug\n",
        $entries[$main],
        $headers
    );
    if ($headers !== 1) {
        throw new RuntimeException('Review the WordPress.org text domain.');
    }
    foreach ([$main, 'src/Checkout.php', 'src/Integration.php', 'src/Orders.php'] as $name) {
        $entries[$name] = str_replace("'avatcado-woocommerce'", "'$slug'", $entries[$name]);
    }
}
ksort($entries);
$zip = new ZipArchive();
$path = $argv[2];
if ($argv[1] === 'build') {
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException('Supply a new plugin archive path.');
    }
    foreach ($entries as $name => $bytes) {
        $entry = $slug . '/' . $name;
        if (
            !$zip->addFromString($entry, $bytes)
            || !$zip->setMtimeName($entry, 1577880000)
            || !$zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, 0100644 << 16)
        ) {
            throw new RuntimeException('Could not package the plugin.');
        }
    }
    $zip->close();
}
if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->numFiles !== count($entries)) {
    throw new RuntimeException('Incomplete plugin ZIP.');
}
foreach ($entries as $name => $bytes) {
    $entry = $slug . '/' . $name;
    if (
        $zip->getFromName($entry) !== $bytes || !$zip->getExternalAttributesName($entry, $system, $permissions)
        || $system !== ZipArchive::OPSYS_UNIX || ($permissions >> 16) !== 0100644
    ) {
        throw new RuntimeException('Archive differs from reviewed sources.');
    }
}
$zip->close();
echo hash_file('sha256', $path) . '  ' . $path . PHP_EOL;
