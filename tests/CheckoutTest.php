<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce\Tests;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Avatcado\Client;
use Avatcado\Testing\FakeTransport;
use Avatcado\WooCommerce\Checker;
use Avatcado\WooCommerce\Checkout;
use Avatcado\WooCommerce\Configuration;
use Avatcado\WooCommerce\Orders;
use PHPUnit\Framework\TestCase;

final class CheckoutTest extends TestCase
{
    private FakeTransport $http;
    private Checkout $checkout;
    private Orders $orders;
    private \WC_Order $order;
    private \WP_Error $errors;

    protected function setUp(): void
    {
        $this->http = new FakeTransport();
        $check = new Checker(
            new Configuration(['mode' => 'remote', 'negative' => 'block']),
            fn() => new Client('avat_live_fixture', $this->http)
        );
        $this->order = new \WC_Order();
        $this->orders = new Orders(new CheckoutFields(), $check);
        $this->checkout = new Checkout($check, $this->orders);
        $this->errors = new \WP_Error();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['can_edit_order']);
        $this->http->assertDone();
    }

    private function block(string $method, mixed $value): \WP_REST_Request
    {
        return new \WP_REST_Request($method, ['additional_fields' => ['avatcado/vat-number' => $value]]);
    }

    private function negative(string $source = 'vies'): void
    {
        $this->http->respond(200, [
            'data' => [
                'valid' => false,
                'vat_number' => 'DE111111111',
                'country_code' => 'DE',
                'company' => null,
                'requested_at' => '2026-01-02T00:00:00Z',
            ],
            'meta' => [
                'request_id' => 'checkout',
                'source' => $source,
                'source_status' => 'live',
                'cached' => false,
                'stale' => false,
            ],
        ]);
    }

    public function testClassicCheckoutPreservesExistingFieldsAndChecksOnlyOnSubmit(): void
    {
        $fields = $this->checkout->classicFields(['billing' => ['billing_city' => []]]);
        self::assertArrayHasKey('billing_city', $fields['billing']);
        self::assertFalse($fields['billing']['avatcado_vat']['required']);
        $post = ['avatcado_vat' => 'de111 111 111'];
        $this->checkout->classicValidate($post, new \WP_Error('invalid_email'));
        self::assertSame([], $this->http->requests());
        $this->http->error(503, 'upstream_unavailable');
        $this->checkout->classicValidate($post, $this->errors);
        self::assertFalse($this->errors->has_errors());
        $this->checkout->classicCreate($this->order, $post);
        self::assertCount(1, $this->http->requests());
        self::assertSame('unavailable', $this->order->get_meta('_avatcado_vat_status'));
        self::assertSame('DE111111111', $this->order->get_meta('_wc_other/avatcado/vat-number'));
    }

    public function testAResultCannotBeAttachedToADifferentCustomerNumber(): void
    {
        $this->http->error(429, 'quota_exceeded');
        $this->checkout->classicValidate(['avatcado_vat' => 'DE111111111'], $this->errors);
        $this->checkout->classicCreate($this->order, ['avatcado_vat' => 'DE222222222']);
        self::assertSame('review', $this->order->get_meta('_avatcado_vat_status'));
        self::assertCount(1, $this->http->requests());
    }

    public function testClassicCompletedNegativeCanBeRejectedWithoutLeakingTheNumber(): void
    {
        $this->negative();
        $this->checkout->classicValidate(['avatcado_vat' => 'DE111111111'], $this->errors);
        self::assertSame('avatcado_negative', $this->errors->code);
        self::assertStringNotContainsString('DE111111111', $this->errors->message);
    }

    public function testNegativeFromAWrongSourceCannotBlockEitherCheckout(): void
    {
        $this->negative('hmrc');
        $this->negative('hmrc');
        $post = ['avatcado_vat' => 'DE111111111'];
        $this->checkout->classicValidate($post, $this->errors);
        self::assertFalse($this->errors->has_errors());
        $this->checkout->classicCreate($this->order, $post);
        self::assertSame('review', $this->order->get_meta('_avatcado_vat_status'));
        $this->checkout->blockOrder($this->order, $this->block('POST', 'DE111111111'));
        self::assertSame('review', $this->order->get_meta('_avatcado_vat_status'));
    }

    public function testBlockFieldValidationAndDraftSavesStayLocal(): void
    {
        self::assertNull($this->checkout->blockValidate('DE111111111'));
        self::assertSame('avatcado_malformed', $this->checkout->blockValidate('DE123')->code);
        foreach (['PUT', 'PATCH'] as $method) {
            $this->checkout->blockOrder($this->order, $this->block($method, 'DE111111111'));
        }
        self::assertSame([], $this->http->requests());
        self::assertSame([], $this->order->metadata);
    }

    public function testFinalBlockPostAllowsOutagesAndClearsPriorStatusOnRemoval(): void
    {
        $this->http->fail();
        $this->checkout->blockOrder($this->order, $this->block('POST', 'DE111111111'));
        self::assertSame('unavailable', $this->order->get_meta('_avatcado_vat_status'));
        $this->checkout->blockOrder($this->order, $this->block('POST', ''));
        self::assertSame('', $this->order->get_meta('_avatcado_vat_status'));
        self::assertSame('', $this->order->get_meta('_wc_other/avatcado/vat-number'));
        self::assertCount(1, $this->http->requests());
    }

    public function testFinalBlockPostCanRejectACompletedNegative(): void
    {
        $this->negative();
        $this->expectException(RouteException::class);
        $this->expectExceptionCode(400);
        $this->checkout->blockOrder($this->order, $this->block('POST', 'DE111111111'));
    }

    public function testRecheckIsExplicitAndChecksOrderPermissions(): void
    {
        $this->checkout->blockOrder($this->order, $this->block('POST', 'ZZ001'));
        self::assertSame('unsupported', $this->order->get_meta('_avatcado_vat_status'));
        self::assertSame([], $this->orders->actions([], $this->order));
        $this->order->update_meta_data('_wc_other/avatcado/vat-number', 'DE111111111');
        $this->orders->recheck($this->order);
        self::assertSame([], $this->http->requests());
        $GLOBALS['can_edit_order'] = true;
        self::assertArrayHasKey('avatcado_recheck', $this->orders->actions([], $this->order));
        $this->http->vat('DE111111111');
        $this->orders->recheck($this->order);
        self::assertSame('test', $this->order->get_meta('_avatcado_vat_status'));
        self::assertSame(1, $this->order->saves);
    }

    public function testPrivacyHooksExportAndDeleteOnlyOurOwnOrderData(): void
    {
        $this->order->update_meta_data('_unrelated', 'keep');
        $this->checkout->blockOrder($this->order, $this->block('POST', 'ZZ001'));
        self::assertArrayHasKey('_wc_other/avatcado/vat-number', $this->orders->export([]));
        $this->orders->erase($this->order);
        self::assertSame(['_unrelated' => 'keep'], $this->order->metadata);
    }
}
