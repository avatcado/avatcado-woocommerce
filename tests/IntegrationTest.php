<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce\Tests;

use Avatcado\WooCommerce\Integration;
use PHPUnit\Framework\TestCase;

final class IntegrationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['can_edit_order'], $GLOBALS['settings_nonce'], $GLOBALS['saved_settings']);
    }

    public function testFormContainsNoCredentialEntryOrUntrustedRedirect(): void
    {
        $integration = new Integration();
        self::assertSame('avatcado', $integration->id);
        self::assertSame(['mode', 'required', 'negative'], array_keys($integration->form_fields));
        self::assertSame('off', $integration->form_fields['mode']['default']);
        self::assertSame('no', $integration->form_fields['required']['default']);
        self::assertSame('review', $integration->form_fields['negative']['default']);
        foreach ($integration->form_fields as $field) {
            self::assertSame('select', $field['type']);
            self::assertSame($field['default'], $field['sanitize_callback']('unexpected'));
            self::assertSame($field['default'], $field['sanitize_callback'](['remote']));
            foreach (array_keys($field['options']) as $which) {
                self::assertSame($which, $field['sanitize_callback']($which));
            }
        }
        self::assertStringNotContainsString('avat_test_fixture', $integration->method_description);
    }

    public function testSavingRequiresBothPermissionAndTheWooCommerceNonce(): void
    {
        $page = new Integration();
        $page->save();
        self::assertArrayNotHasKey('saved_settings', $GLOBALS);
        $GLOBALS['can_edit_order'] = true;
        $page->save();
        self::assertArrayNotHasKey('saved_settings', $GLOBALS);
        $GLOBALS['settings_nonce'] = true;
        $page->save();
        self::assertTrue($GLOBALS['saved_settings']);
    }
}
