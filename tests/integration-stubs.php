<?php

declare(strict_types=1);

class WC_Integration
{
    public string $id;
    public string $method_title;
    public string $method_description;
    public array $form_fields;

    public function init_settings(): void
    {
    }

    public function process_admin_options(): bool
    {
        $GLOBALS['saved_settings'] = true;
        return true;
    }
}

function add_action(string $tag, callable $handler, int $priority = 10, int $parameters = 1): bool
{
    return true;
}

function check_admin_referer(string $name): int|false
{
    return $name === 'woocommerce-settings' && ($GLOBALS['settings_nonce'] ?? false) ? 1 : false;
}
