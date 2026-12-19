<?php

declare(strict_types=1);

/** No network is available in unit tests. The installed suite boots WordPress separately. */
final class OfflineHttp
{
    public static array $calls = [];
    public static mixed $reply = null;

    public static function reset(): void
    {
        self::$calls = [];
        self::$reply = null;
    }
}

class WP_Error
{
    public function has_errors(): bool
    {
        return $this->code !== '';
    }

    public function add(string $code, string $message): void
    {
        $this->code = $code;
        $this->message = $message;
    }

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }

    public function __construct(public string $code = '', public string $message = '')
    {
    }
}

function wp_safe_remote_get(string $url, array $args): WP_Error|array
{
    OfflineHttp::$calls[] = [$url, $args];
    return OfflineHttp::$reply ?? throw new LogicException('Unexpected network request');
}

function wp_remote_retrieve_response_code(array $response): int|string
{
    return $response['response']['code'] ?? '';
}

function wp_remote_retrieve_body(array $response): string
{
    return $response['body'] ?? '';
}
