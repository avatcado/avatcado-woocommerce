<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

use Avatcado\Exception\NetworkException;
use Avatcado\Http\Request;
use Avatcado\Http\Response;
use Avatcado\Http\Transport;

/** Use WordPress's HTTPS stack only for a single VAT lookup. */
final class WordPressTransport implements Transport
{
    private const int BODY_LIMIT = 262144;

    public function send(#[\SensitiveParameter] Request $request): Response
    {
        if (
            $request->method !== 'GET' || $request->body !== null
            || !preg_match('~\Ahttps://api\.avatcado\.com/v1/validate\?vat_number=[A-Z0-9]{3,32}\z~', $request->url)
        ) {
            throw new NetworkException('network_error');
        }
        $reply = wp_safe_remote_get($request->url, [
            'headers' => $request->headers,
            'timeout' => min(2.0, $request->timeout),
            'sslverify' => true,
            'user-agent' => 'Avatcado-WooCommerce/0.1.0',
            'redirection' => 0,
            'limit_response_size' => self::BODY_LIMIT,
            'cookies' => [],
        ]);
        if ($reply instanceof \WP_Error) {
            throw new NetworkException('network_error');
        }
        $status = (int) wp_remote_retrieve_response_code($reply);
        $body = wp_remote_retrieve_body($reply);
        // WordPress can truncate a response at the byte limit without returning WP_Error.
        if (($status !== 200 && $status < 400) || $status >= 600 || strlen($body) >= self::BODY_LIMIT) {
            throw new NetworkException('network_error');
        }
        return new Response($status, $body);
    }
}
