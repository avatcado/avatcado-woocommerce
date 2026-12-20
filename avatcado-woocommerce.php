<?php

/**
 * Plugin Name: Avatcado VAT Checks for WooCommerce
 * Plugin URI: https://github.com/avatcado/avatcado-woocommerce
 * Description: Check VAT and GST numbers at checkout. Keep unavailable registrations open for review.
 * Version: 0.1.0
 * Author: Remco de Jongh
 * Author URI: https://www.avatcado.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: avatcado-woocommerce
 * Requires PHP: 8.3
 * Requires at least: 7.1
 * Requires Plugins: woocommerce
 * WC requires at least: 11.3
 * WC tested up to: 11.4
 */

declare(strict_types=1);

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Avatcado\WooCommerce\Checker;
use Avatcado\WooCommerce\Checkout;
use Avatcado\WooCommerce\Configuration;
use Avatcado\WooCommerce\Credentials;
use Avatcado\WooCommerce\Integration;
use Avatcado\WooCommerce\Orders;

defined('ABSPATH') || exit;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Avatcado\\WooCommerce\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $name = substr($class, strlen($prefix));
    if (!preg_match('/\A[A-Za-z0-9_\\\\]+\z/', $name)) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', $name) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

add_action('before_woocommerce_init', static function (): void {
    if (!defined('WC_VERSION') || version_compare(WC_VERSION, '11.3', '<')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('Avatcado needs WooCommerce 11.3 or later.', 'avatcado-woocommerce');
            echo '</p></div>';
        });
        return;
    }
    if (!is_file(__DIR__ . '/src/PrivateSdk/Client.php')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('Install the Avatcado plugin ZIP with its bundled SDK.', 'avatcado-woocommerce');
            echo '</p></div>';
        });
        return;
    }
    FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);

    add_filter('woocommerce_integrations', static function (array $services): array {
        $services[] = Integration::class;
        return $services;
    });

    add_action('woocommerce_init', static function (): void {
        $config = new Configuration(get_option('woocommerce_avatcado_settings', []));
        $checker = Credentials::checker($config);
        $orders = new Orders(Package::container()->get(CheckoutFields::class), $checker);
        add_filter('woocommerce_privacy_export_order_personal_data_meta', [$orders, 'export']);
        add_action('woocommerce_privacy_before_remove_order_personal_data', [$orders, 'erase']);
        add_action('woocommerce_admin_order_data_after_billing_address', [$orders, 'render']);
        add_action('woocommerce_set_additional_field_value', [$orders, 'invalidate'], 10, 4);
        if (!$config->enabled) {
            return;
        }

        $checkout = new Checkout($checker, $orders);
        woocommerce_register_additional_checkout_field([
            'id' => Checkout::FIELD,
            'location' => 'order',
            'type' => 'text',
            'label' => __('VAT or GST number', 'avatcado-woocommerce'),
            'required' => $config->required,
            'attributes' => [
                'autocomplete' => 'off',
                'title' => __('Include the country prefix', 'avatcado-woocommerce'),
            ],
            'show_in_order_confirmation' => false,
            'sanitize_callback' => [Checker::class, 'normalize'],
            'validate_callback' => [$checkout, 'blockValidate'],
        ]);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [$checkout, 'blockOrder'], 10, 2);
        add_filter('woocommerce_checkout_fields', [$checkout, 'classicFields']);
        add_action('woocommerce_after_checkout_validation', [$checkout, 'classicValidate'], 90, 2);
        add_action('woocommerce_checkout_create_order', [$checkout, 'classicCreate'], 10, 2);

        if ($config->remote) {
            add_filter('woocommerce_order_actions', [$orders, 'actions'], 10, 2);
            add_action('woocommerce_order_action_avatcado_recheck', [$orders, 'recheck']);
        }
    });
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links): array {
    if (current_user_can('manage_woocommerce')) {
        $url = admin_url('admin.php?page=wc-settings&tab=integration&section=avatcado');
        array_unshift(
            $links,
            '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'avatcado-woocommerce') . '</a>'
        );
    }
    return $links;
});

add_action('admin_init', static function (): void {
    if (function_exists('wp_add_privacy_policy_content')) {
        wp_add_privacy_policy_content('Avatcado', '<p>' . esc_html__(
            'Our checkout can store a VAT or GST number with your order.',
            'avatcado-woocommerce'
        ) . ' ' . esc_html__(
            'When checks are enabled, we send the number to Avatcado at checkout and on staff rechecks.',
            'avatcado-woocommerce'
        ) . ' ' . esc_html__(
            'We store the outcome and time with the order.',
            'avatcado-woocommerce'
        ) . '</p>');
    }
});
