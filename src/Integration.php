<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

/** Merchant controls under WooCommerce settings, Integration, Avatcado. */
final class Integration extends \WC_Integration
{
    public function __construct()
    {
        $this->id = 'avatcado';
        $this->method_title = __('Avatcado', 'avatcado-woocommerce');
        $credential = match (Credentials::status()) {
            'live' => __('A live key is configured.', 'avatcado-woocommerce'),
            'test' => __('A test key is configured. Results are simulated.', 'avatcado-woocommerce'),
            default => __('No usable server key. Remote orders will need review.', 'avatcado-woocommerce'),
        };
        $this->method_description = $credential . ' ' . __(
            'Set AVATCADO_WOOCOMMERCE_API_KEY on the server or in wp-config.php. Never paste the key here.',
            'avatcado-woocommerce'
        );
        $this->form_fields = [
            'mode' => [
                'title' => __('Checkout VAT field', 'avatcado-woocommerce'),
                'type' => 'select',
                'default' => 'off',
                'options' => [
                    'off' => __('Off', 'avatcado-woocommerce'),
                    'local' => __('Check format on this site', 'avatcado-woocommerce'),
                    'remote' => __('Send numbers to Avatcado for registration checks', 'avatcado-woocommerce'),
                ],
                'description' => __(
                    'Remote checks use your API allowance on checkout submission or manual retry.',
                    'avatcado-woocommerce'
                ) . ' ' . __(
                    'Update your privacy notice before enabling.',
                    'avatcado-woocommerce'
                ) . ' ' . __(
                    'Outages leave orders open for review. Tax settings stay unchanged.',
                    'avatcado-woocommerce'
                ),
                'sanitize_callback' => static fn(mixed $value): string =>
                    in_array($value, ['local', 'remote'], true) ? $value : 'off',
            ],
            'required' => [
                'title' => __('Who must enter a number?', 'avatcado-woocommerce'),
                'type' => 'select',
                'default' => 'no',
                'options' => [
                    'no' => __('Optional for everyone', 'avatcado-woocommerce'),
                    'yes' => __('Required for every shopper', 'avatcado-woocommerce'),
                ],
                'description' => __(
                    'Confirm the Order information block is visible before requiring a number.',
                    'avatcado-woocommerce'
                ),
                'sanitize_callback' => static fn(mixed $value): string => $value === 'yes' ? 'yes' : 'no',
            ],
            'negative' => [
                'title' => __('When no active registration is found', 'avatcado-woocommerce'),
                'type' => 'select',
                'default' => 'review',
                'options' => [
                    'review' => __('Accept the order for manual review', 'avatcado-woocommerce'),
                    'block' => __('Ask the shopper to correct the number', 'avatcado-woocommerce'),
                ],
                'description' => __(
                    'Only a completed negative registration check can trigger this rule.',
                    'avatcado-woocommerce'
                ),
                'sanitize_callback' => static fn(mixed $value): string => $value === 'block' ? 'block' : 'review',
            ],
        ];
        $this->init_settings();
        add_action('woocommerce_update_options_integration_avatcado', [$this, 'save']);
    }

    public function save(): void
    {
        if (current_user_can('manage_woocommerce') && check_admin_referer('woocommerce-settings')) {
            $this->process_admin_options();
        }
    }
}
