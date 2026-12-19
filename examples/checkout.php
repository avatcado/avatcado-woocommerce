<?php

declare(strict_types=1);

use Avatcado\Client;
use Avatcado\Testing\FakeTransport;
use Avatcado\WooCommerce\Checker;
use Avatcado\WooCommerce\Configuration;

require dirname(__DIR__) . '/vendor/autoload.php';

$http = new FakeTransport();
$http->vat('DE111111111')->error(503, 'upstream_unavailable');
$policy = new Configuration(['mode' => 'remote', 'negative' => 'block']);
$check = new Checker($policy, static fn() => new Client('avat_test_fixture', $http));
foreach (['', 'DE123', 'ZZ001', 'DE111111111', 'DE999999999'] as $value) {
    $outcome = $check->check($value);
    echo $outcome->value, ' ', $policy->blocks($outcome) ? 'correct' : 'continue', PHP_EOL;
}
$http->assertDone();
