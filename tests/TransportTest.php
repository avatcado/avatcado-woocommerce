<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce\Tests;

use Avatcado\Client;
use Avatcado\Exception\NetworkException;
use Avatcado\Http\Request;
use Avatcado\WooCommerce\Checker;
use Avatcado\WooCommerce\Configuration;
use Avatcado\WooCommerce\Credentials;
use Avatcado\WooCommerce\Outcome;
use Avatcado\WooCommerce\WordPressTransport;
use PHPUnit\Framework\TestCase;

final class TransportTest extends TestCase
{
    protected function setUp(): void
    {
        \OfflineHttp::reset();
    }

    protected function tearDown(): void
    {
        \OfflineHttp::reset();
    }

    public function testOnlyExpectedAsciiCredentialsAreAccepted(): void
    {
        foreach (['', false, null, [], 'avat_test_', 'avatar', "avat_live_valid\n", 'avat_live_test:foo'] as $value) {
            self::assertNull(Credentials::parse($value));
        }
        foreach (['avat_live_fixture', 'avat_test_fixture', 'vtly_live_fixture', 'vtly_test_fixture'] as $valid) {
            self::assertSame($valid, Credentials::parse($valid));
        }
    }

    public function testLegacyKeyKeepsItsMode(): void
    {
        $name = 'AVATCADO_WOOCOMMERCE_API_KEY';
        $previous = getenv($name);
        try {
            putenv($name . '=vtly_test_fixture');
            self::assertSame('test', Credentials::status());
            putenv($name . '=vtly_live_fixture');
            self::assertSame('live', Credentials::status());
        } finally {
            putenv($previous === false ? $name : $name . '=' . $previous);
        }
    }

    public function testAnIncompleteResponseCannotDecideRegistration(): void
    {
        $client = new Client('avat_live_fixture', new WordPressTransport());
        $check = new Checker(new Configuration(['mode' => 'remote']), static fn() => $client);
        $body = json_encode([
            'data' => [
                'valid' => false, 'vat_number' => 'DE111111111', 'country_code' => 'DE',
                'requested_at' => '2026-01-02T00:00:00Z',
            ],
            'meta' => [
                'request_id' => 'fixture', 'source_status' => 'live', 'source' => 'vies',
                'stale' => false, 'cached' => false,
            ],
        ], JSON_THROW_ON_ERROR);
        foreach ([[206, $body], [200, str_pad($body, 262144)]] as [$status, $content]) {
            \OfflineHttp::$reply = ['response' => ['code' => $status], 'body' => $content];
            self::assertSame(Outcome::Unavailable, $check->check('DE111111111'));
        }
    }

    public function testNoArbitraryDestinationMethodOrPayloadCanCarryACredential(): void
    {
        $endpoint = 'https://api.avatcado.com/v1/validate?vat_number=DE111111111';
        foreach (
            [
            ['GET', 'http://api.avatcado.com/v1/validate', null],
            ['GET', 'https://api.avatcado.com.other.invalid/v1/validate', null],
            ['GET', $endpoint . '&extra=private', null],
            ['POST', $endpoint, null],
            ['GET', $endpoint, 'secret'],
            ] as [$method, $url, $body]
        ) {
            try {
                (new WordPressTransport())->send(new Request($method, $url, [], $body, 2));
                self::fail('Unsafe endpoint accepted');
            } catch (NetworkException $exception) {
                self::assertStringNotContainsString('secret', (string) $exception);
                self::assertStringNotContainsString('DE111111111', (string) $exception);
            }
        }
        self::assertSame([], \OfflineHttp::$calls);
    }

    public function testNativeTransportIsBoundedAndRedactsProviderFailures(): void
    {
        $client = new Client(
            'avat_test_fixture',
            new WordPressTransport(),
            timeout: 2,
            totalTimeout: 2,
            maxRetries: 0
        );
        $check = new Checker(new Configuration(['mode' => 'remote']), static fn() => $client);
        \OfflineHttp::$reply = new \WP_Error('transport', 'DE111111111 avat_test_fixture');
        self::assertSame(Outcome::Unavailable, $check->check('DE111111111'));
        self::assertCount(1, \OfflineHttp::$calls);
        [$url, $args] = \OfflineHttp::$calls[0];
        self::assertSame('https://api.avatcado.com/v1/validate?vat_number=DE111111111', $url);
        self::assertSame(0, $args['redirection']);
        self::assertTrue($args['sslverify']);
        self::assertLessThanOrEqual(2.0, $args['timeout']);
        self::assertSame(262144, $args['limit_response_size']);
        self::assertSame('Bearer avat_test_fixture', $args['headers']['Authorization']);
        \OfflineHttp::$reply = ['response' => ['code' => 302], 'body' => 'private'];
        self::assertSame(Outcome::Unavailable, $check->check('DE111111111'));
        \OfflineHttp::$reply = ['response' => ['code' => 503], 'body' => 'private'];
        self::assertSame(Outcome::Unavailable, $check->check('DE111111111'));
        self::assertCount(3, \OfflineHttp::$calls);
    }

    public function testATestCredentialCannotProduceALiveDecisionWhenTheModeIsMissing(): void
    {
        $client = new Client('avat_test_fixture', new WordPressTransport());
        $check = new Checker(new Configuration(['mode' => 'remote']), static fn() => $client, simulation: true);
        \OfflineHttp::$reply = [
            'response' => ['code' => 200],
            'body' => json_encode([
                'data' => [
                    'valid' => false,
                    'vat_number' => 'DE111111111',
                    'country_code' => 'DE',
                    'requested_at' => '2026-01-02T00:00:00Z',
                    'company' => null,
                ],
                'meta' => ['request_id' => 'fixture', 'source_status' => 'live', 'stale' => false],
            ]),
        ];
        self::assertSame(Outcome::Simulation, $check->check('DE111111111'));
    }
}
