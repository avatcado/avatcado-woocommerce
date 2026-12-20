<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 3) {
    throw new RuntimeException('Supply the disposable site directory and verification step.');
}
$site = $argv[1] . '/wordpress';
$step = $argv[2];
$slug = $argv[3] ?? 'avatcado-woocommerce';
if (!in_array($slug, ['avatcado-woocommerce', 'avatcado-vat-checks-for-woocommerce'], true)) {
    throw new RuntimeException('Unexpected plugin folder.');
}
if (!is_file($site . '/wp-config.php') || !is_file($site . '/wp-content/mu-plugins/offline.php')) {
    throw new RuntimeException('Expected an isolated WordPress site.');
}

$_SERVER['SERVER_NAME'] = 'example.test';
$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = '80';
define('AVATCADO_TEST_SITE', true);
if ($step === 'install') {
    define('WP_INSTALLING', true);
}

require $site . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

if ($step === 'install') {
    $setup = wp_install('Offline shop', 'shopadmin', 'admin@example.test', false, '', wp_generate_password(48));
    if (empty($setup['user_id'])) {
        throw new RuntimeException('Failed to install WordPress.');
    }
    echo 'WordPress installed.' . PHP_EOL;
    return;
}

wp_set_current_user(1);
if ($step === 'activate') {
    foreach (['woocommerce/woocommerce.php', $slug . '/avatcado-woocommerce.php'] as $entry) {
        $result = activate_plugin($entry);
        if (is_wp_error($result) || !is_plugin_active($entry)) {
            throw new RuntimeException('Activation failed for ' . $entry);
        }
    }
    echo 'Extensions activated.' . PHP_EOL;
    return;
}
if (!defined('WC_VERSION') || !class_exists('Avatcado\\WooCommerce\\Integration')) {
    throw new RuntimeException('Expected the installed plugin and WooCommerce.');
}
require __DIR__ . '/consumer.php';
