<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

use Avatcado\Client;

/** Keys belong to the server environment or wp-config.php. They never enter plugin settings. */
final class Credentials
{
    private const NAME = 'AVATCADO_WOOCOMMERCE_API_KEY';

    public static function parse(#[\SensitiveParameter] mixed $raw): ?string
    {
        $pattern = '/\A(?:avat|vtly)_(?:live|test)_[a-zA-Z0-9_-]{1,256}\z/';
        return is_string($raw) && preg_match($pattern, $raw) ? $raw : null;
    }

    private static function read(): ?string
    {
        return self::parse(defined(self::NAME) ? constant(self::NAME) : getenv(self::NAME));
    }

    public static function status(): string
    {
        $key = self::read();
        return match (true) {
            $key === null => 'missing',
            str_starts_with($key, 'avat_test_'), str_starts_with($key, 'vtly_test_') => 'test',
            default => 'live',
        };
    }

    public static function checker(Configuration $config): Checker
    {
        return new Checker($config, static function (): ?Client {
            $key = self::read();
            if ($key === null) {
                return null;
            }
            return new Client(
                apiKey: $key,
                transport: new WordPressTransport(),
                timeout: 2,
                totalTimeout: 2,
                maxRetries: 0
            );
        }, simulation: $config->remote && self::status() === 'test');
    }
}
