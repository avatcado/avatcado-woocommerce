<?php

declare(strict_types=1);

/** Build only the WordPress.org variant after the complete SDK source and license pin is validated. */
function adaptWordPressSdk(array &$entries): void
{
    $replace = static function (string &$source, string $before, string $after): void {
        $source = str_replace($before, $after, $source, $count);
        if ($count !== 1) {
            throw new RuntimeException('Review the WordPress adapter against the pinned SDK.');
        }
    };
    $prefix = 'src/PrivateSdk/';
    // Checkout already injects this transport. Make the private client's fallback equally restrictive.
    $client = &$entries[$prefix . 'Client.php'];
    $replace(
        $client,
        'use Avatcado\WooCommerce\PrivateSdk\Http\CurlTransport;',
        'use Avatcado\WooCommerce\WordPressTransport;'
    );
    $replace($client, 'new CurlTransport()', 'new WordPressTransport()');
    unset($entries[$prefix . 'Http/CurlTransport.php']);
    $replace($client, 'parse_url($baseUrl)', 'wp_parse_url($baseUrl)');
    $replace(
        $entries[$prefix . 'Resource/Webhooks.php'],
        'parse_url($url, PHP_URL_SCHEME)',
        'wp_parse_url($url, PHP_URL_SCHEME)'
    );

    // This message contains only a numeric limit. The transport also carries structured metadata.
    $message = '"Expected a list of 1 to $max numbers."';
    $replace($entries[$prefix . 'Resource/Numbers.php'], $message, 'esc_html(' . $message . ')');

    // Escape the one human-readable message at its source. Preserve raw request IDs, integers and rate limits
    // as typed fields. Hand only the completed exception to throw, never each field to an HTML encoder.
    $exception = &$entries[$prefix . 'Exception/AvatcadoException.php'];
    $replace($exception, 'parent::__construct(match (true) {', 'parent::__construct(esc_html(match (true) {');
    $replace($exception, '}, $statusCode);', '}), $statusCode);');

    $gateway = &$entries[$prefix . 'Internal/Gateway.php'];
    $type = 'new (?:Cancelled|Timeout|Network|UnexpectedResponse)Exception|Errors::http';
    $gateway = preg_replace(
        '/^( +)throw ((?:' . $type . ')\([^;\r\n]*\));$/m',
        '$1$failure = $2;' . "\n" . '$1throw $failure;',
        $gateway,
        -1,
        $count
    );
    if (!is_string($gateway) || $count !== 11) {
        throw new RuntimeException('Review the typed gateway failures against the pinned SDK.');
    }
    foreach ($entries as $file => $source) {
        if (str_ends_with($file, '.php')) {
            token_get_all($source, TOKEN_PARSE);
        }
    }
}
