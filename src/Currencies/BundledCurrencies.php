<?php

declare(strict_types=1);

namespace Laxity7\Money\Currencies;

/**
 * The currency lists shipped with the library, as plain data.
 *
 * Each list is keyed by code; every entry has the shape the Currencies constructor takes, so a list can
 * be used as is, filtered, or given another scale before building a registry:
 *
 *     new Currencies(BundledCurrencies::fiat());
 *     new Currencies(array_map(static fn(array $c): array => ['scale' => 10] + $c, BundledCurrencies::crypto()));
 *
 * The default global registry (MoneyConfig) is made of these two lists.
 */
final class BundledCurrencies
{
    /**
     * ISO 4217 fiat currencies with their number of decimal places.
     *
     * @return array<non-empty-string, array{name: non-empty-string, symbol: non-empty-string, scale: int<0, 30>}>
     */
    public static function fiat(): array
    {
        /** @var array<non-empty-string, array{name: non-empty-string, symbol: non-empty-string, scale: int<0, 30>}> */
        return require __DIR__ . '/fiatCurrencies.php';
    }

    /**
     * The top 100 cryptocurrencies by market capitalisation, with 8 decimal places each.
     *
     * @return array<non-empty-string, array{name: non-empty-string, symbol: non-empty-string, scale: int<0, 30>}>
     */
    public static function crypto(): array
    {
        /** @var array<non-empty-string, array{name: non-empty-string, symbol: non-empty-string, scale: int<0, 30>}> */
        return require __DIR__ . '/top100cryptoCurrencies.php';
    }
}
