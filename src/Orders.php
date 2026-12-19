<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;

final readonly class Orders
{
    private const STATUS = '_avatcado_vat_status';
    private const CHECKED = '_avatcado_vat_checked_at';
    private const NUMBER = '_wc_other/' . Checkout::FIELD;

    public function __construct(private CheckoutFields $fields, private Checker $checker)
    {
    }

    public function record(\WC_Order $order, #[\SensitiveParameter] string $number, Outcome $result): void
    {
        if ($number === '' || $number === '!') {
            $this->erase($order);
            return;
        }

        // Reuse the native order field and avoid writing a second copy to the customer profile.
        if ($this->number($order) !== $number) {
            $this->fields->persist_field_for_order(Checkout::FIELD, $number, $order, 'other', false);
        }
        $order->update_meta_data(self::STATUS, $result->value);
        $order->update_meta_data(self::CHECKED, gmdate('Y-m-d H:i:s'));
    }

    public function invalidate(string $key, #[\SensitiveParameter] mixed $value, string $group, mixed $order): void
    {
        if (
            $key === Checkout::FIELD && $group === 'other' && $order instanceof \WC_Order
            && $this->number($order) !== Checker::normalize($value)
        ) {
            $order->delete_meta_data(self::STATUS);
            $order->delete_meta_data(self::CHECKED);
        }
    }

    private function number(\WC_Order $order): string
    {
        $value = $this->fields->get_field_from_object(Checkout::FIELD, $order, 'other', false);
        return is_string($value) ? $value : '';
    }

    private function canRecheck(\WC_Order $order): bool
    {
        return $this->checker->config->remote
            && current_user_can('edit_shop_order', $order->get_id())
            && $this->checker->local($this->number($order)) === Outcome::FormatOnly;
    }

    /** @param array<string, string> $actions
     *  @return array<string, string>
     */
    public function actions(array $actions, mixed $order = null): array
    {
        if ($order instanceof \WC_Order && $this->canRecheck($order)) {
            $actions['avatcado_recheck'] = __('Recheck VAT registration', 'avatcado-woocommerce');
        }
        return $actions;
    }

    public function recheck(\WC_Order $order): void
    {
        if (!$this->canRecheck($order)) {
            return;
        }
        $number = $this->number($order);
        $this->record($order, $number, $this->checker->check($number));
        $order->save_meta_data();
    }

    /** @param array<string, string> $fields
     *  @return array<string, string>
     */
    public function export(array $fields): array
    {
        $fields[self::NUMBER] = __('VAT or GST number', 'avatcado-woocommerce');
        $fields[self::STATUS] = __('VAT check result', 'avatcado-woocommerce');
        $fields[self::CHECKED] = __('VAT check time (UTC)', 'avatcado-woocommerce');
        return $fields;
    }

    public function erase(\WC_Order $order): void
    {
        $order->delete_meta_data(self::NUMBER);
        $order->delete_meta_data(self::STATUS);
        $order->delete_meta_data(self::CHECKED);
    }

    public function render(\WC_Order $order): void
    {
        if (!current_user_can('edit_shop_order', $order->get_id())) {
            return;
        }
        $result = $order->get_meta(self::STATUS);
        $date = $order->get_meta(self::CHECKED);
        if (!is_string($result) || $result === '') {
            return;
        }

        $label = match (Outcome::tryFrom($result)) {
            Outcome::Registered => __('Active registration', 'avatcado-woocommerce'),
            Outcome::FormatOnly => __('Format accepted. Registration was not checked.', 'avatcado-woocommerce'),
            Outcome::Negative => __('Review required. No active registration found.', 'avatcado-woocommerce'),
            Outcome::Unavailable => __('Check unavailable. Retry from order actions.', 'avatcado-woocommerce'),
            Outcome::Configuration => __('Review required. Check the server credential.', 'avatcado-woocommerce'),
            Outcome::Simulation => __('Simulated result. Verify before relying on it.', 'avatcado-woocommerce'),
            Outcome::Unsupported => __('Unsupported prefix. Check manually.', 'avatcado-woocommerce'),
            Outcome::Malformed => __('Review required. Check the number format.', 'avatcado-woocommerce'),
            default => __('Review required. Registration is unconfirmed.', 'avatcado-woocommerce'),
        };
        echo '<p><strong>' . esc_html(__('Avatcado VAT check', 'avatcado-woocommerce')) . '</strong><br>';
        echo esc_html($label);
        if (is_string($date) && preg_match('/\A[0-9-]{10} [0-9:]{8}\z/', $date)) {
            echo '<br><small>' . esc_html($date . ' UTC') . '</small>';
        }
        echo '</p>';
    }
}
