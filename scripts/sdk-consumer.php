<?php

declare(strict_types=1);

use Avatcado\WooCommerce\PrivateSdk\Client;
use Avatcado\WooCommerce\PrivateSdk\Exception\AvatcadoException;
use Avatcado\WooCommerce\PrivateSdk\Exception\CancelledException;
use Avatcado\WooCommerce\PrivateSdk\Exception\NetworkException;
use Avatcado\WooCommerce\PrivateSdk\Exception\TimeoutException;
use Avatcado\WooCommerce\PrivateSdk\Exception\UnexpectedResponseException;
use Avatcado\WooCommerce\PrivateSdk\Http\Response;
use Avatcado\WooCommerce\PrivateSdk\Model\RateLimit;
use Avatcado\WooCommerce\PrivateSdk\Testing\FakeTransport;

if (PHP_SAPI !== 'cli' || !defined('AVATCADO_TEST_SITE')) {
    exit(1);
}

// Check both installed artifacts, including metadata the merchant page must never display.
$transport = new FakeTransport();
$key = 'avat_live_fixture';
$client = new Client($key, $transport);
$id = 'synthetic<&>';
$limits = new RateLimit(remaining: 2, retryAfter: 6);
$escaped = [];
$record = static function (string $safe, string $input) use (&$escaped): string {
    $escaped[] = $input;
    return $safe;
};
add_filter('esc_html', $record, 10, 2);
$failures = [new TimeoutException('timeout', 504, null, $limits), new NetworkException('network_error', 502)];
foreach ($failures as $failure) {
    $transport->fail($failure);
    try {
        $client->vat->validate('DE111111111', requestId: $id);
        throw new RuntimeException('Lost a transport failure.');
    } catch (AvatcadoException $error) {
        expectCheckout($error::class === $failure::class, 'Wrong exception class.');
        expectCheckout($error->statusCode === $failure->statusCode, 'Lost response status.');
        expectCheckout($error->rateLimit === $failure->rateLimit, 'Lost retry evidence.');
        expectCheckout($error->requestId === $id && $error->getPrevious() === null, 'Unsafe exception chain.');
        expectCheckout(!str_contains((string) $error . json_encode($error), 'synthetic'), 'Request ID disclosed.');
    }
}

$invalid = ['parse_error' => '{', 'response_too_large' => str_repeat('x', Response::MAX_BODY_BYTES + 1)];
foreach ($invalid as $code => $body) {
    $transport->respond(200, $body, ['x-request-id' => $id, 'x-ratelimit-remaining' => '2']);
    try {
        $client->vat->validate('DE111111111');
        throw new RuntimeException('Invalid response accepted.');
    } catch (UnexpectedResponseException $error) {
        expectCheckout($error->errorCode === $code && $error->statusCode === 200, 'Wrong response failure.');
        expectCheckout($error->requestId === $id && $error->rateLimit->remaining === 2, 'Lost response evidence.');
    }
}
$transport->error(403, 'forbidden');
try {
    $client->vat->validate('DE111111111');
    throw new RuntimeException('Unexpected success.');
} catch (AvatcadoException $error) {
    expectCheckout($error->statusCode === 403 && $error->requestId === 'offline-error', 'Lost HTTP metadata.');
}
remove_filter('esc_html', $record, 10);
expectCheckout(!str_contains(json_encode($escaped), 'synthetic'), 'Request ID passed to an HTML filter.');
if ($slug === 'avatcado-vat-checks-for-woocommerce') {
    expectCheckout(in_array('Could not reach Avatcado.', $escaped, true), 'Unescaped transport message.');
    expectCheckout(in_array($error->getMessage(), $escaped, true), 'Unescaped HTTP message.');
}
$transport->assertDone();
try {
    (new Client($key, $transport, cancelled: static fn(): bool => true))->vat->validate('DE111111111', requestId: $id);
    throw new RuntimeException('Ignored cancellation.');
} catch (CancelledException $error) {
    expectCheckout($error->requestId === $id && $error->errorCode === 'cancelled', 'Wrong cancellation metadata.');
}

foreach (['http://example.test', 'https://user@example.test', 'https://example.test?test'] as $url) {
    try {
        new Client($key, $transport, $url);
        throw new RuntimeException('Invalid base URL accepted.');
    } catch (InvalidArgumentException) {
    }
}
try {
    $client->webhooks->setConfig('http://example.test');
    throw new RuntimeException('Insecure webhook accepted.');
} catch (InvalidArgumentException) {
}
try {
    $client->vat->validateBatch([]);
    throw new RuntimeException('An empty batch was accepted.');
} catch (InvalidArgumentException $error) {
    expectCheckout($error->getMessage() === 'Expected a list of 1 to 50 numbers.', 'Incorrect batch limit.');
}

if ($slug === 'avatcado-vat-checks-for-woocommerce') {
    $GLOBALS['avatcado_replies'][] = responseForShopper('DE111111111');
    $client = new Client($key);
    expectCheckout($client->vat->validate('DE111111111')->data->valid, 'Missing WordPress response.');
    try {
        (new Client($key, baseUrl: 'https://example.test'))->vat->validate('DE111111111');
        throw new RuntimeException('Unsafe outbound request.');
    } catch (NetworkException $error) {
        expectCheckout($error->errorCode === 'network_error', 'Unexpected transport refusal.');
    }
    expectCheckout($GLOBALS['avatcado_calls'] === [
        ['https://api.avatcado.com/v1/validate?vat_number=DE111111111', 'GET', 0, true],
    ], 'The directory SDK did not use the bounded WordPress transport.');
}
echo 'Installed SDK and transport checks passed.' . PHP_EOL;
