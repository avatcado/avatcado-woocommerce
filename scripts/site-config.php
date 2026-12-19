<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('AVATCADO_TEST_SITE')) {
    exit(1);
}

define('DB_NAME', 'fixture');
define('DB_USER', 'fixture');
define('DB_PASSWORD', '');
define('DB_HOST', 'localhost');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('WP_ENVIRONMENT_TYPE', 'local');
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_AUTO_UPDATE_CORE', false);
define('WP_DEBUG', false);
define('WP_HOME', 'http://example.test');
define('WP_SITEURL', WP_HOME);
define('AVATCADO_WOOCOMMERCE_API_KEY', 'avat_live_fixture');
$table_prefix = 'wp_';
require ABSPATH . 'wp-settings.php';
