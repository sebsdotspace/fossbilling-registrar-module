<?php

declare(strict_types=1);

namespace Netim;

use Psr\Log\LoggerInterface;

require_once __DIR__ . '/FieldCatalogue.php';

class TldPricing extends APISoap
{
    public const OTE_URL = 'https://oteapi.netim.com/2.0/api-secured.wsdl';
    public const PROD_URL = 'https://api.netim.com/2.0/api-secured.wsdl';

    protected function fieldCatalogue(LoggerInterface $logger): array
    {
        return (new FieldCatalogue(PATH_DATA . '/registrar/netim'))->load($logger);
    }

    public function quotes(array $tlds, LoggerInterface $logger, bool $includeFields = false): array
    {
        $requested = [];
        foreach ($tlds as $tld) {
            $key = self::suffix($tld);
            if ($key === null) {
                throw new \InvalidArgumentException('Invalid requested TLD.');
            }
            $requested[$key] = true;
        }

        $catalogue = [];
        $invalid = 0;
        foreach ($this->domainPriceList() as $row) {
            $key = self::suffix($row->tld ?? null);
            if ($key === null) {
                ++$invalid;
                continue;
            }
            if ($requested && !isset($requested[$key])) {
                continue;
            }
            if (isset($catalogue[$key])) {
                throw new \UnexpectedValueException('Duplicate Netim TLD.');
            }
            // Netim bills reseller price list entries in EUR. Only transfer can be free.
            $catalogue[$key] = [
                'currency' => 'EUR',
                'price_years' => 1,
                'prices' => [
                    'price_registration' => self::price($row, 'Registration'),
                    'price_renew' => self::price($row, 'Renewal'),
                    'price_transfer' => self::price($row, 'Transfer'),
                ],
            ];
        }
        if ($invalid > 0) {
            $logger->warning('Netim omitted {count} invalid pricing suffixes.', ['count' => $invalid]);
        }
        if (!$requested && !$catalogue) {
            throw new \UnexpectedValueException('Empty Netim price list.');
        }

        foreach ($requested as $key => $_) {
            if (!isset($catalogue[$key])) {
                continue;
            }
            $details = $this->domainTldInfo(strtoupper(substr($key, 1)));
            if (isset($details->Tld) && self::suffix($details->Tld) !== $key) {
                throw new \UnexpectedValueException('Unexpected Netim TLD details.');
            }
            $catalogue[$key] += self::terms($details);
        }

        if (!$includeFields) {
            return $catalogue;
        }

        $fields = $this->fieldCatalogue($logger);
        foreach ($catalogue as $key => &$quote) {
            $definition = $fields[$key] ?? [];
            if (isset($definition['error'])) {
                $quote['registration']['additional_fields_blocked'] = true;
            } elseif (isset($definition['fields'])) {
                $quote['registration']['additional_fields'] = $definition['fields'];
                if (!empty($definition['missing'])) {
                    $quote['registration']['missing_translations'] = $definition['missing'];
                }
            }
        }
        unset($quote);

        return $catalogue;
    }

    private static function suffix(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (str_starts_with($value, '.')) {
            $value = substr($value, 1);
        }
        if ($value === '' || strlen($value) > 1024) {
            return null;
        }
        $ascii = idn_to_ascii($value, IDNA_USE_STD3_RULES | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        if (!$ascii || strlen($ascii) > 253 || str_ends_with($ascii, '.')) {
            return null;
        }

        return '.' . strtolower($ascii);
    }

    private static function cost(mixed $value, bool $allowZero = false): ?float
    {
        if (!is_numeric($value) || !is_finite((float) $value)) {
            return null;
        }
        $amount = (float) $value;

        return $amount > 0 || ($allowZero && $amount === 0.0) ? $amount : null;
    }

    private static function price(object $row, string $operation): ?float
    {
        return self::cost($row->{'StandardFee4' . $operation} ?? null)
            ?? self::cost($row->{'Fee4' . $operation} ?? null, $operation === 'Transfer');
    }

    private static function days(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $days = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $days === false ? null : $days;
    }

    private static function terms(object $details): array
    {
        $currency = $details->FeeCurrency ?? null;
        if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', strtoupper(trim($currency)))) {
            throw new \UnexpectedValueException('Invalid Netim fee currency.');
        }
        $days = self::days($details->DelaiRestoreAfterDelete ?? null);

        return [
            'registration' => [
                'years' => self::years($details->PeriodCreate ?? null),
                'require_transfer_code' => in_array($details->HasEppCode ?? null, [1, '1', true], true),
            ],
            'redemption' => [
                'currency' => strtoupper(trim($currency)),
                'renewal_grace_days' => self::days($details->DelaiRenewAfterExpiration ?? null),
                'grace_cost' => null,
                'redemption_days' => $days,
                'restore_cost' => $days === 0 ? null : self::cost($details->Fee4Restore ?? null, $days !== null),
            ],
        ];
    }

    private static function years(mixed $period): ?array
    {
        if (!is_string($period) || strlen($period) > 255) {
            return null;
        }
        $years = [];
        foreach (explode(';', $period) as $part) {
            if (!preg_match('/^\s*([1-9][0-9]{0,4})(?:\s*[-–]\s*([1-9][0-9]{0,4}))?\s*$/uD', $part, $match)) {
                return null;
            }
            $first = (int) $match[1];
            $last = (int) ($match[2] ?? $first);
            if ($last < $first || $last > 32767 || $last - $first >= 128) {
                return null;
            }
            for ($year = $first; $year <= $last; ++$year) {
                $years[$year] = $year;
            }
        }
        sort($years, SORT_NUMERIC);

        return strlen(implode(',', $years)) <= 255 ? $years : null;
    }
}
