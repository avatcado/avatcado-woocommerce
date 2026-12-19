<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\StoreApi\Exceptions {
    class RouteException extends \Exception
    {
        public function __construct(public string $error_code, string $message, int $status = 400)
        {
            parent::__construct($message, $status);
        }
    }
}

namespace Automattic\WooCommerce\Blocks\Domain\Services {
    class CheckoutFields
    {
        public function persist_field_for_order(
            string $key,
            mixed $value,
            \WC_Order $order,
            string $group = 'other',
            bool $set_customer = true
        ): void {
            if ($set_customer || $group !== 'other') {
                throw new \LogicException('The field is private to the order');
            }
            $order->update_meta_data('_wc_other/' . $key, $value);
        }

        public function get_field_from_object(
            string $key,
            \WC_Order $order,
            string $group = 'other',
            bool $apply_defaults = true
        ): mixed {
            return $order->get_meta('_wc_other/' . $key);
        }
    }
}

namespace {
    class WC_Order
    {
        public array $metadata = [];
        public int $saves = 0;

        public function get_id(): int
        {
            return 15;
        }

        public function update_meta_data(string $key, mixed $value): void
        {
            $this->metadata[$key] = $value;
        }

        public function get_meta(string $key, bool $single = true): mixed
        {
            return $this->metadata[$key] ?? '';
        }

        public function delete_meta_data(string $key): void
        {
            unset($this->metadata[$key]);
        }

        public function save_meta_data(): void
        {
            ++$this->saves;
        }
    }

    class WP_REST_Request
    {
        public function __construct(private string $method, private array $params = [])
        {
        }

        public function get_method(): string
        {
            return $this->method;
        }

        public function get_param(string $key): mixed
        {
            return $this->params[$key] ?? null;
        }
    }

    function __(string $message, string $domain): string
    {
        return $message;
    }

    function esc_html(string $message): string
    {
        return htmlspecialchars($message, ENT_QUOTES);
    }

    function current_user_can(string $permission, mixed ...$args): bool
    {
        return $GLOBALS['can_edit_order'] ?? false;
    }
}
