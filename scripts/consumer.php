<?php

declare(strict_types=1);

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use Automattic\WooCommerce\Utilities\OrderUtil;

if (PHP_SAPI !== 'cli' || !defined('AVATCADO_TEST_SITE')) {
    exit(1);
}

function expectCheckout(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

function persistConfiguration(string $mode, string $required = 'no', string $negative = 'review'): void
{
    $_POST = [
        '_wpnonce' => wp_create_nonce('woocommerce-settings'),
        'woocommerce_avatcado_mode' => $mode,
        'woocommerce_avatcado_required' => $required,
        'woocommerce_avatcado_negative' => $negative,
    ];
    $_REQUEST = $_POST;
    do_action('woocommerce_update_options_integration_avatcado');
    $_POST = [];
    $_REQUEST = [];
    expectCheckout(
        get_option('woocommerce_avatcado_settings') === compact('mode', 'required', 'negative'),
        'Merchant preferences did not round-trip.'
    );
}

function responseForShopper(string $number, bool $valid = true, bool $stale = false, string $source = 'vies'): array
{
    return [
        'response' => ['code' => 200],
        'body' => wp_json_encode([
            'data' => [
                'vat_number' => $number,
                'country_code' => substr($number, 0, 2),
                'company' => null,
                'valid' => $valid,
                'requested_at' => '2026-01-02T00:00:00Z',
            ],
            'meta' => [
                'request_id' => 'checkout-test',
                'source' => $source,
                'source_status' => 'live',
                'cached' => false,
                'stale' => $stale,
            ],
        ]),
    ];
}

function savedOrder(WC_Order $order, string $expected, string $number): WC_Order
{
    $order->save();
    $loaded = wc_get_order($order->get_id());
    expectCheckout($loaded instanceof WC_Order, 'Missing order.');
    expectCheckout($loaded->get_meta('_avatcado_vat_status') === $expected, 'Wrong order status.');
    expectCheckout($loaded->get_meta('_wc_other/avatcado/vat-number') === $number, 'Wrong order field.');
    expectCheckout(!$loaded->get_total_tax(), 'Tax settings were changed.');
    return $loaded;
}

$fields = Package::container()->get(CheckoutFields::class);
$integration = WC()->integrations->get_integration('avatcado');
expectCheckout($integration instanceof WC_Integration, 'No merchant settings page.');
expectCheckout(get_current_user_id() === 1 && current_user_can('manage_woocommerce'), 'No test shop manager.');
expectCheckout(!class_exists('Avatcado\\Client'), 'Global SDK class conflicts with other plugins.');
expectCheckout(class_exists('Avatcado\\WooCommerce\\PrivateSdk\\Client'), 'Missing private SDK.');
expectCheckout($GLOBALS['avatcado_calls'] === [], 'Unexpected lookup before checkout.');
if ($step === 'sdk') {
    require __DIR__ . '/sdk-consumer.php';
    return;
}
if ($step === 'defaults') {
    expectCheckout(!$fields->is_field('avatcado/vat-number'), 'Unexpected default checkout field.');
    ob_start();
    $integration->admin_options();
    $settings = ob_get_clean();
    expectCheckout(str_contains($settings, 'woocommerce_avatcado_mode'), 'Missing mode selector.');
    expectCheckout(!str_contains($settings, 'avat_live_fixture'), 'Key rendered in admin.');
    persistConfiguration('local');
    expectCheckout($GLOBALS['avatcado_calls'] === [], 'Saving settings made a network call.');
    update_option('woocommerce_custom_orders_table_enabled', 'no');
    echo 'Default and merchant settings passed.' . PHP_EOL;
    return;
}

$registration = $fields->get_additional_fields()['avatcado/vat-number'] ?? null;
expectCheckout(is_array($registration) && $registration['location'] === 'order', 'Missing checkout block field.');
expectCheckout(!$registration['show_in_order_confirmation'], 'Unnecessary confirmation field.');
$classic = WC()->checkout()->get_checkout_fields('billing');
expectCheckout(isset($classic['avatcado_vat']), 'Missing classic checkout field.');
expectCheckout($registration['label'] === $classic['avatcado_vat']['label'], 'Inconsistent checkout labels.');
expectCheckout(
    $registration['optionalLabel'] === 'VAT or GST number (optional)',
    'The optional checkout label must fit a narrow screen.'
);
expectCheckout(
    ($registration['attributes']['title'] ?? null) === $classic['avatcado_vat']['placeholder'],
    'Missing country prefix hint.'
);
expectCheckout($fields->validate_field($registration, 'DE123')->has_errors(), 'Malformed value was accepted.');
expectCheckout(!$fields->validate_field($registration, 'DE111111111')->has_errors(), 'Valid format was rejected.');
expectCheckout($GLOBALS['avatcado_calls'] === [], 'Validation contacted the provider before submission.');
$hpos = OrderUtil::custom_orders_table_usage_is_enabled();
echo 'Native checkout fields ready. HPOS ' . ($hpos ? 'on' : 'off') . PHP_EOL;
if ($step === 'local') {
    expectCheckout(!$hpos, 'Classic order storage was not enabled.');
    $errors = new WP_Error();
    $post = ['avatcado_vat' => 'de111 111 111'];
    do_action('woocommerce_after_checkout_validation', $post, $errors);
    expectCheckout(!$errors->has_errors(), 'Local validation failed.');
    $order = new WC_Order();
    do_action('woocommerce_checkout_create_order', $order, $post);
    $order = savedOrder($order, 'local', 'DE111111111');
    expectCheckout($GLOBALS['avatcado_calls'] === [], 'Local checkout contacted the provider.');
    $order->delete(true);
    persistConfiguration('remote', 'no', 'block');
    update_option('woocommerce_custom_orders_table_enabled', 'yes');
    echo 'Local checkout passed.' . PHP_EOL;
    return;
}
if ($step === 'required') {
    expectCheckout($registration['required'] && $classic['avatcado_vat']['required'], 'Required field missing.');
    $errors = new WP_Error();
    do_action('woocommerce_after_checkout_validation', ['avatcado_vat' => ''], $errors);
    expectCheckout($errors->get_error_code() === 'avatcado_absent', 'Required field not enforced.');
    expectCheckout($GLOBALS['avatcado_calls'] === [], 'Required field triggered an unnecessary lookup.');
    $GLOBALS['avatcado_replies'][] = responseForShopper('DE000000000', false);
    $errors = new WP_Error();
    $post = ['avatcado_vat' => 'DE000000000'];
    do_action('woocommerce_after_checkout_validation', $post, $errors);
    expectCheckout(!$errors->has_errors(), 'Review mode blocked the order.');
    $order = new WC_Order();
    do_action('woocommerce_checkout_create_order', $order, $post);
    $order = savedOrder($order, 'negative', 'DE000000000');
    $fields->persist_field_for_order('avatcado/vat-number', 'DE222222222', $order, 'other', false);
    expectCheckout($order->get_meta('_avatcado_vat_status') === '', 'An edited number kept the old result.');
    wp_set_current_user(0);
    $actions = apply_filters('woocommerce_order_actions', [], $order);
    expectCheckout(!isset($actions['avatcado_recheck']), 'Recheck leaked to a guest.');
    do_action('woocommerce_order_action_avatcado_recheck', $order);
    expectCheckout(count($GLOBALS['avatcado_calls']) === 1, 'A guest could run a staff lookup.');
    echo 'Required field, negative review, order edit and permissions passed.' . PHP_EOL;
    return;
}

if ($step !== 'remote') {
    throw new RuntimeException('Unexpected verification step.');
}
expectCheckout($hpos, 'HPOS order storage was not enabled.');
if (!WC()->cart) {
    wc_load_cart();
}
$product = new WC_Product_Simple();
$product->set_name('Offline download');
$product->set_regular_price('0');
$product->set_virtual(true);
$product->set_status('publish');
$product->save();
expectCheckout((bool) WC()->cart->add_to_cart($product->get_id(), 1), 'Cannot create checkout cart.');
WC()->cart->calculate_totals();
$billing = [
    'first_name' => 'Example',
    'last_name' => 'Customer',
    'email' => 'shopper@example.test',
    'phone' => '0200000000',
    'address_1' => 'Example Street 1',
    'city' => 'Berlin',
    'country' => 'DE',
    'state' => '',
    'postcode' => '10115',
];
function checkoutRequest(array $billing, string $number): WP_REST_Response
{
    $request = new WP_REST_Request('POST', '/wc/store/v1/checkout');
    $request->set_header('Nonce', wp_create_nonce('wc_store_api'));
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode([
        'billing_address' => $billing,
        'additional_fields' => ['avatcado/vat-number' => $number],
    ]));
    return rest_do_request($request);
}
$GLOBALS['avatcado_replies'][] = responseForShopper('DE000000000', false);
$denied = checkoutRequest($billing, 'DE000000000');
expectCheckout(
    $denied->get_status() === 400 && $denied->get_data()['code'] === 'avatcado_negative',
    'Negative registration did not return the configured error.'
);
$GLOBALS['avatcado_replies'][] = ['response' => ['code' => 503], 'body' => '{"error":{"code":"upstream_unavailable"}}'];
$allowed = checkoutRequest($billing, 'DE999999999');
expectCheckout($allowed->get_status() === 200, 'Outage blocked the order.');
$order = wc_get_order($allowed->get_data()['order_id']);
expectCheckout($order instanceof WC_Order, 'Missing block order.');
$order = savedOrder($order, 'unavailable', 'DE999999999');
expectCheckout(count($GLOBALS['avatcado_calls']) === 2, 'Expected one request per checkout.');
expectCheckout(get_user_meta(1, '_wc_other/avatcado/vat-number', true) === '', 'Unexpected profile copy.');
$actions = apply_filters('woocommerce_order_actions', [], $order);
expectCheckout(isset($actions['avatcado_recheck']), 'Recheck action is missing.');
ob_start();
do_action('woocommerce_admin_order_data_after_billing_address', $order);
$summary = ob_get_clean();
expectCheckout(str_contains($summary, 'Check unavailable'), 'No actionable order status.');
expectCheckout(!str_contains($summary, 'avat_live_fixture'), 'Key disclosure in order status.');
$GLOBALS['avatcado_replies'][] = responseForShopper('DE999999999');
do_action('woocommerce_order_action_avatcado_recheck', $order);
$order = wc_get_order($order->get_id());
expectCheckout($order->get_meta('_avatcado_vat_status') === 'registered', 'Remote recheck was not persisted.');
$export = apply_filters('woocommerce_privacy_export_order_personal_data_meta', []);
expectCheckout(isset($export['_wc_other/avatcado/vat-number']), 'Missing privacy export.');
WC_Privacy_Erasers::remove_order_personal_data($order);
$erased = wc_get_order($order->get_id());
expectCheckout($erased->get_meta('_avatcado_vat_status') === '', 'Status remains on anonymized order.');
expectCheckout($erased->get_meta('_wc_other/avatcado/vat-number') === '', 'Number remains on anonymized order.');

expectCheckout((bool) WC()->cart->add_to_cart($product->get_id(), 1), 'Cannot rebuild cart.');
WC()->cart->calculate_totals();
$post = ['avatcado_vat' => 'de111 111 111', 'payment_method' => '', 'order_comments' => ''];
foreach ($billing as $field => $value) {
    $post['billing_' . $field] = $value;
}
$GLOBALS['avatcado_replies'][] = responseForShopper('DE111111111', false, source: 'hmrc');
$errors = new WP_Error();
do_action('woocommerce_after_checkout_validation', $post, $errors);
expectCheckout(!$errors->has_errors(), 'The wrong registry blocked checkout.');
$GLOBALS['avatcado_replies'][] = responseForShopper('DE111111111', false, true);
$errors = new WP_Error();
do_action('woocommerce_after_checkout_validation', $post, $errors);
expectCheckout(!$errors->has_errors(), 'Stale data prevented the order.');
$id = WC()->checkout()->create_order($post);
expectCheckout(is_numeric($id), 'Native classic checkout could not create the order.');
savedOrder(wc_get_order($id), 'review', 'DE111111111');

$expected = ['DE000000000', 'DE999999999', 'DE999999999', 'DE111111111', 'DE111111111'];
expectCheckout($GLOBALS['avatcado_replies'] === [], 'Required provider replies were skipped.');
expectCheckout(count($GLOBALS['avatcado_calls']) === count($expected), 'Unexpected provider call count.');
foreach ($expected as $index => $number) {
    expectCheckout(
        $GLOBALS['avatcado_calls'][$index] === [
            'https://api.avatcado.com/v1/validate?vat_number=' . $number,
            'GET',
            0,
            true,
        ],
        'Checkout sent an unexpected request.'
    );
}
persistConfiguration('remote', 'yes', 'review');
echo 'Block order, staff recheck, erasure and classic order passed.' . PHP_EOL;
