<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('AVATCADO_TEST_SITE')) {
    exit(1);
}

add_filter('pre_wp_mail', '__return_true');
add_filter('pre_http_request', static function ($pre, $args, $url) {
    if (str_starts_with($url, 'https://api.avatcado.com/')) {
        $GLOBALS['avatcado_calls'][] = [
            $url,
            $args['method'],
            $args['redirection'],
            $args['headers']['Authorization'] === 'Bearer avat_live_fixture',
        ];
        return array_shift($GLOBALS['avatcado_replies']) ?? new WP_Error('missing_fixture');
    }
    return new WP_Error('offline');
}, PHP_INT_MAX, 3);

$GLOBALS['avatcado_calls'] = [];
$GLOBALS['avatcado_replies'] = [];
