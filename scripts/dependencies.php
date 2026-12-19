<?php

declare(strict_types=1);

// Create a disposable development manifest. Keep machine-specific sources out of composer.json.
$root = dirname(__DIR__);
$package = json_decode(file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$zip = getenv('AVATCADO_PHP_ZIP');
$digest = getenv('AVATCADO_PHP_SHA256');
if ($zip !== false || $digest !== false) {
    if (
        !$zip || !$digest || !is_file($zip) || !preg_match('/\A[a-f0-9]{64}\z/', $digest)
        || !hash_equals($digest, hash_file('sha256', $zip))
    ) {
        throw new RuntimeException('Supply the SDK archive and its verified SHA-256 digest together.');
    }
    $archive = new ZipArchive();
    if ($archive->open($zip, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('Cannot open SDK archive.');
    }
    $revision = getenv('AVATCADO_PHP_REVISION') ?: '';
    $prefix = '';
    if ($revision !== '') {
        if (!preg_match('/\A[0-9a-f]{40}\z/', $revision) || trim($archive->getArchiveComment()) !== $revision) {
            throw new RuntimeException('The public SDK archive does not match the reviewed revision.');
        }
        $prefix = 'avatcado-php-' . $revision . '/';
    }
    $sdk = json_decode($archive->getFromName($prefix . 'composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $archive->close();
    if ($sdk['name'] !== 'avatcado/avatcado' || $sdk['type'] !== 'library' || isset($sdk['repositories'])) {
        throw new RuntimeException('Unexpected SDK archive.');
    }
    $sdk['version'] = '0.1.0';
    $sdk['dist'] = ['type' => 'zip', 'url' => 'file://' . realpath($zip), 'shasum' => sha1_file($zip)];
    $package['repositories'] = [['type' => 'package', 'package' => $sdk]];
}

$runtime = getenv('TEST_PHP_VERSION');
if ($runtime !== false) {
    if (!preg_match('/\A8\.[3456]\.[0-9]+\z/', $runtime)) {
        throw new RuntimeException('Unsupported PHP runtime for dependency resolution.');
    }
    $package['config']['platform']['php'] = $runtime;
}
file_put_contents($root . '/composer.test.json', json_encode($package, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
