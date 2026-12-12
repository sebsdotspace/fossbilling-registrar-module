<?php

declare(strict_types=1);

use Netim\TldPricing;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2) . '/library/Registrar/Adapter/Netim.php';

final class NetimPricingFixture extends TldPricing
{
    public int $lists = 0;
    public array $lookups = [];

    public function __construct(public array $rows, public array $details = [])
    {
    }

    public function __destruct()
    {
    }

    public function domainPriceList(): array
    {
        ++$this->lists;

        return $this->rows;
    }

    public function domainTldInfo(string $tld): stdClass
    {
        $this->lookups[] = $tld;

        return (object) $this->details[$tld];
    }
}

test('Netim advertises pricing and lists valid standard costs without detail requests', function (): void {
    $adapter = new Registrar_Adapter_Netim(['Username' => 'fixture', 'Password' => 'fixture']);
    expect(is_callable([$adapter, 'getTldPricing']))->toBeTrue();
    $api = new NetimPricingFixture([
        (object) ['tld' => 'CO.UK', 'StandardFee4Registration' => 10, 'Fee4Registration' => 4, 'Fee4Renewal' => 12, 'Fee4Transfer' => 0],
        (object) ['tld' => 'рф', 'Fee4Renewal' => INF, 'Fee4Transfer' => -1],
        (object) ['tld' => 'e?'],
    ]);
    $result = $api->quotes([], new NullLogger());
    expect(array_keys($result))->toBe(['.co.uk', '.xn--p1ai'])
        ->and($result['.co.uk'])->toBe([
            'currency' => 'EUR', 'price_years' => 1,
            'prices' => ['price_registration' => 10.0, 'price_renew' => 12.0, 'price_transfer' => 0.0],
        ])
        ->and(array_values($result['.xn--p1ai']['prices']))->toBe([null, null, null])
        ->and($api->lists)->toBe(1)
        ->and($api->lookups)->toBe([]);
});

test('Netim requests details once per selected available suffix', function (): void {
    $api = new NetimPricingFixture([(object) ['tld' => 'com'], (object) ['tld' => 'co.uk']], [
        'CO.UK' => [
            'FeeCurrency' => 'eur', 'PeriodCreate' => '2 – 4;3;6', 'HasEppCode' => 0,
            'DelaiRenewAfterExpiration' => 0, 'DelaiRestoreAfterDelete' => 30, 'Fee4Restore' => 42,
        ],
    ]);
    $result = $api->quotes(['.co.uk', 'CO.UK', '.missing'], new NullLogger());
    expect($api->lists)->toBe(1)
        ->and($api->lookups)->toBe(['CO.UK'])
        ->and(array_keys($result))->toBe(['.co.uk'])
        ->and($result['.co.uk']['registration'])->toBe(['years' => [2, 3, 4, 6], 'require_transfer_code' => false])
        ->and($result['.co.uk']['redemption'])->toBe([
            'currency' => 'EUR', 'renewal_grace_days' => 0, 'grace_cost' => null,
            'redemption_days' => 30, 'restore_cost' => 42.0,
        ]);
});

test('Netim requires supported transfer codes even when registration periods are unknown', function (): void {
    $api = new NetimPricingFixture([(object) ['tld' => 'com']], [
        'COM' => ['FeeCurrency' => 'EUR', 'HasEppCode' => 1, 'PeriodCreate' => '1-99999', 'DelaiRestoreAfterDelete' => 0, 'Fee4Restore' => 30],
    ]);
    $result = $api->quotes(['.com'], new NullLogger())['.com'];
    expect($result['registration'])->toBe(['years' => null, 'require_transfer_code' => true])
        ->and($result['redemption']['restore_cost'])->toBeNull();
});

test('Netim rejects ambiguous prices and invalid selections', function (): void {
    $api = new NetimPricingFixture([(object) ['tld' => 'com'], (object) ['tld' => '.COM']]);
    expect(fn () => $api->quotes(['.bad..value'], new NullLogger()))->toThrow(InvalidArgumentException::class)
        ->and($api->lists)->toBe(0)
        ->and(fn () => $api->quotes([], new NullLogger()))->toThrow(UnexpectedValueException::class);
});

test('Netim maps transfer code support to a boolean', function (array $fields, bool $expected): void {
    $api = new NetimPricingFixture([(object) ['tld' => 'com']], [
        'COM' => $fields + ['FeeCurrency' => 'EUR'],
    ]);
    $quote = $api->quotes(['.com'], new NullLogger())['.com'];
    expect($quote['registration']['require_transfer_code'])->toBe($expected);
})->with([
    'supported' => [['HasEppCode' => '1'], true],
    'unsupported' => [['HasEppCode' => '0'], false],
    'missing' => [[], false],
    'invalid' => [['HasEppCode' => 2], false],
]);
