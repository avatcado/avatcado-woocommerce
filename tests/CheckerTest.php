<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce\Tests;

use Avatcado\Client;
use Avatcado\Testing\FakeTransport;
use Avatcado\WooCommerce\Checker;
use Avatcado\WooCommerce\Configuration;
use Avatcado\WooCommerce\Outcome;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckerTest extends TestCase
{
    private FakeTransport $http;

    protected function setUp(): void
    {
        $this->http = new FakeTransport();
    }

    protected function tearDown(): void
    {
        $this->http->assertDone();
    }

    private function checker(): Checker
    {
        return new Checker(
            new Configuration(['mode' => 'remote']),
            fn(): Client => new Client('avat_live_fixture', $this->http)
        );
    }

    private function reply(
        bool $valid,
        array $meta = [],
        string $number = 'DE111111111',
        ?string $country = null
    ): void {
        $this->http->respond(200, [
            'data' => [
                'vat_number' => $number,
                'country_code' => $country ?? substr($number, 0, 2),
                'company' => null,
                'valid' => $valid,
                'requested_at' => '2026-01-02T00:00:00Z',
            ],
            'meta' => $meta + [
                'request_id' => 'offline-order',
                'source' => match (substr($number, 0, 2)) {
                    'CH' => 'bfs',
                    'NO' => 'brreg',
                    'AU' => 'abr',
                    default => 'vies',
                },
                'source_status' => 'live',
                'stale' => false,
                'cached' => false,
            ],
        ]);
    }

    public function testDisabledAndLocalModesNeverReadCredentials(): void
    {
        $unused = static fn() => throw new \LogicException('Unnecessary client');
        foreach ([null, false, 'yes', ['mode' => 'other'], ['mode' => ['remote']]] as $saved) {
            $config = new Configuration($saved);
            self::assertFalse($config->enabled);
            self::assertSame(Outcome::Absent, (new Checker($config, $unused))->check('DE111111111'));
        }
        $local = new Configuration(['mode' => 'local']);
        self::assertFalse($local->remote);
        self::assertSame(Outcome::FormatOnly, (new Checker($local, $unused))->check('DE111111111'));
    }

    public function testConfigurationRequiresExplicitFlags(): void
    {
        $config = new Configuration(['mode' => 'remote', 'required' => 'no', 'negative' => 'other']);
        self::assertTrue($config->remote);
        self::assertFalse($config->required);
        self::assertFalse($config->blocks(Outcome::Negative));
        self::assertFalse($config->blocks(Outcome::Absent));
        self::assertTrue($config->blocks(Outcome::Malformed));
        $strict = new Configuration(['mode' => 'remote', 'required' => 'yes', 'negative' => 'block']);
        foreach (Outcome::cases() as $outcome) {
            $blocks = in_array($outcome, [Outcome::Absent, Outcome::Malformed, Outcome::Negative], true);
            self::assertSame($blocks, $strict->blocks($outcome), $outcome->name);
        }
    }

    public function testLocalFailuresNeverCallARemoteService(): void
    {
        $check = $this->checker();
        self::assertSame(Outcome::Absent, $check->check('  '));
        self::assertSame(Outcome::Malformed, $check->check('DE123'));
        self::assertSame(Outcome::Malformed, $check->check('DE111111111MVAMVA'));
        self::assertSame(Outcome::Malformed, $check->check(['DE111111111']));
        self::assertSame(Outcome::Malformed, $check->check(str_repeat(' ', 500) . 'DE111111111'));
        self::assertSame(Outcome::Unsupported, $check->check('ZZ123'));
        self::assertSame([], $this->http->requests());
    }

    public function testOnlyTheNumberIsSentToTheValidationEndpoint(): void
    {
        $this->reply(true);
        self::assertSame(Outcome::Registered, $this->checker()->check(' de 111-111.111 '));
        $request = $this->http->requests()[0];
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.avatcado.com/v1/validate?vat_number=DE111111111', $request->url);
        self::assertNull($request->body);
    }

    public function testAliasesAreCanonicalizedBeforeLookup(): void
    {
        foreach (
            [
            'CHE-116.281.710 MWST' => 'CH116281710',
            'NO 974 760 673 MVA' => 'NO974760673',
            'ABN 51 824 753 556' => 'AU51824753556',
            ] as $local => $normal
        ) {
            self::assertSame($normal, Checker::normalize($local));
            $this->reply(true, number: $normal);
            self::assertSame(Outcome::Registered, $this->checker()->check($local));
        }
    }

    public function testOnlyFreshMatchingResultsCanDetermineRegistration(): void
    {
        $check = $this->checker();
        $this->reply(false);
        $this->reply(true, ['source_status' => 'cached', 'cached' => true, 'cached_at' => '2026-01-02T00:00:00Z']);
        $this->reply(true, number: 'DE222222222');
        self::assertSame(Outcome::Negative, $check->check('DE111111111'));
        self::assertSame(Outcome::Registered, $check->check('DE111111111'));
        self::assertSame(Outcome::Review, $check->check('DE111111111'));
    }

    public function testLiechtensteinMayBeReportedForASwissUid(): void
    {
        $this->reply(true, number: 'CH123456788', country: 'LI');
        self::assertSame(Outcome::Registered, $this->checker()->check('LI123456788'));
    }

    public function testTestSourceAlonePreventsLiveDecisions(): void
    {
        $this->reply(false, ['source' => 'test']);
        self::assertSame(Outcome::Simulation, $this->checker()->check('DE111111111'));
    }

    public function testTestModeCannotRejectALocallyRecognizedNumber(): void
    {
        $check = new Checker(
            new Configuration(['mode' => 'remote', 'negative' => 'block']),
            fn(): Client => new Client('avat_test_fixture', $this->http),
            simulation: true
        );
        $this->http->error(422, 'invalid_vat_format');
        self::assertSame(Outcome::Simulation, $check->check('DE111111111'));
        self::assertSame(Outcome::Malformed, $check->check('DE123'));
    }

    public function testTestModeCannotAffectALiveCheckoutDecision(): void
    {
        foreach ([true, false] as $answer) {
            $this->http->vat('DE111111111', $answer);
            self::assertSame(Outcome::Simulation, $this->checker()->check('DE111111111'));
        }
    }

    public function testStaleAndUnclearAnswersRequireManualReview(): void
    {
        foreach (
            [
            ['stale' => true],
            ['stale' => null],
            ['source_status' => 'fallback'],
            ['source_status' => 'unavailable'],
            ['source_status' => null],
            ['source_status' => 'unknown'],
            ['mode' => 'unknown'],
            ['source' => null],
            ['source' => 'hmrc'],
            ['cached' => true],
            ['cached' => null],
            ['source_status' => 'cached', 'cached' => true],
            ] as $meta
        ) {
            foreach ([true, false] as $answer) {
                $this->reply($answer, $meta);
                self::assertSame(Outcome::Review, $this->checker()->check('DE111111111'));
            }
        }
    }

    public function testMissingConfigurationAndLostConnectivityRemainDistinct(): void
    {
        $unconfigured = new Checker(new Configuration(['mode' => 'remote']), static fn() => null);
        self::assertSame(Outcome::Configuration, $unconfigured->check('DE111111111'));
        $this->http->fail()->respond(200, 'broken');
        self::assertSame(Outcome::Unavailable, $this->checker()->check('DE111111111'));
        self::assertSame(Outcome::Unavailable, $this->checker()->check('DE111111111'));
    }

    public function testOnlyAConfirmedBurstRefusalCanRepeatALookup(): void
    {
        $body = '{"error":{"code":"burst_limit_exceeded","message":"Wait"},"meta":{"request_id":"offline"}}';
        $this->http->respond(429, $body, ['Content-Length' => (string) (strlen($body) + 1)]);
        $this->http->respond(429, $body, ['X-Request-Id' => 'other', 'x-request-id' => 'offline']);
        $this->http->respond(429, $body, ['Content-Length' => (string) strlen($body)])->vat('DE111111111');
        $check = new Checker(
            new Configuration(['mode' => 'remote']),
            fn(): Client => new Client('avat_test_fixture', $this->http, maxRetries: 1, maxRetryDelay: 0)
        );
        self::assertSame(Outcome::Unavailable, $check->check('DE111111111'));
        self::assertCount(1, $this->http->requests());
        self::assertSame(Outcome::Unavailable, $check->check('DE111111111'));
        self::assertCount(2, $this->http->requests());
        self::assertSame(Outcome::Simulation, $check->check('DE111111111'));
        self::assertCount(4, $this->http->requests());
    }

    public static function errors(): iterable
    {
        yield 'service unavailable' => [503, 'upstream_unavailable', Outcome::Unavailable];
        yield 'quota' => [429, 'quota_exceeded', Outcome::Unavailable];
        yield 'access' => [403, 'forbidden', Outcome::Configuration];
        yield 'authentication' => [401, 'unauthorized', Outcome::Configuration];
        yield 'remote syntax' => [422, 'invalid_vat_format', Outcome::Malformed];
        yield 'unrelated error' => [422, 'validation_error', Outcome::Unavailable];
        yield 'server error' => [500, 'internal_error', Outcome::Unavailable];
    }

    #[DataProvider('errors')]
    public function testErrorsDoNotBecomeCompletedNegativeAnswers(int $status, string $code, Outcome $expected): void
    {
        $this->http->error($status, $code);
        self::assertSame($expected, $this->checker()->check('DE111111111'));
        self::assertCount(1, $this->http->requests());
    }
}
