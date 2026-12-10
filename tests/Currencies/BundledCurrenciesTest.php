<?php

declare(strict_types=1);

namespace Laxity7\Money\Test\Currencies;

use Laxity7\Money\Currencies\BundledCurrencies;
use Laxity7\Money\Currencies\Currencies;
use Laxity7\Money\Currency;
use Laxity7\Money\Money;
use Laxity7\Money\MoneyConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Laxity7\Money\Currencies\BundledCurrencies
 */
final class BundledCurrenciesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        MoneyConfig::reset();
    }

    /**
     * @return array<string, array{'fiat'|'crypto'}>
     */
    public static function listProvider(): array
    {
        return [
            'fiat' => ['fiat'],
            'crypto' => ['crypto'],
        ];
    }

    /**
     * @param 'fiat'|'crypto' $name
     */
    #[DataProvider('listProvider')]
    public function testEveryEntryHasTheShapeTheRegistryTakesAndIsKeyedByItsCode(string $name): void
    {
        $list = $name === 'fiat' ? BundledCurrencies::fiat() : BundledCurrencies::crypto();

        self::assertNotEmpty($list);

        foreach ($list as $code => $currency) {
            self::assertIsString($code);
            self::assertIsArray($currency);
            self::assertSame(['name', 'symbol', 'scale'], array_keys($currency));
            self::assertIsString($currency['name']);
            self::assertNotSame('', $currency['name']);
            self::assertSame($code, $currency['symbol']);
            self::assertMatchesRegularExpression('/^[A-Z0-9]+$/', $code);
            self::assertIsInt($currency['scale']);
            self::assertGreaterThanOrEqual(0, $currency['scale']);
            self::assertLessThanOrEqual(14, $currency['scale']);
        }
    }

    public function testFiatHoldsIsoCurrenciesWithTheirOwnScale(): void
    {
        $fiat = BundledCurrencies::fiat();

        self::assertSame(['name' => 'Euro', 'symbol' => 'EUR', 'scale' => 2], $fiat['EUR']);
        self::assertSame(2, $fiat['USD']['scale']);
        self::assertSame(0, $fiat['JPY']['scale']);
        self::assertArrayNotHasKey('BTC', $fiat);
    }

    public function testCryptoHoldsCoinsAtEightDecimals(): void
    {
        $crypto = BundledCurrencies::crypto();

        self::assertSame(8, $crypto['BTC']['scale']);
        self::assertSame(8, $crypto['USDT']['scale']);
        self::assertArrayNotHasKey('EUR', $crypto);
        self::assertSame([8], array_values(array_unique(array_column($crypto, 'scale'))));
    }

    public function testListsDoNotOverlap(): void
    {
        self::assertSame([], array_intersect_key(BundledCurrencies::fiat(), BundledCurrencies::crypto()));
    }

    public function testDefaultRegistryIsMadeOfTheBundledLists(): void
    {
        $expected = array_merge(array_keys(BundledCurrencies::fiat()), array_keys(BundledCurrencies::crypto()));
        $codes = array_map(
            static fn(Currency $currency): string => $currency->getCode(),
            iterator_to_array(MoneyConfig::getCurrencies(), false)
        );

        self::assertSame($expected, $codes);
        self::assertSame(2, (new Currency('EUR'))->getDecimalCount());
        self::assertSame(8, (new Currency('BTC'))->getDecimalCount());
    }

    public function testEachCallReturnsAFreshCopy(): void
    {
        $fiat = BundledCurrencies::fiat();
        $fiat['EUR']['scale'] = 4;
        unset($fiat['USD']);

        self::assertSame(2, BundledCurrencies::fiat()['EUR']['scale']);
        self::assertArrayHasKey('USD', BundledCurrencies::fiat());
    }

    public function testListCanBeRescaledIntoARegistry(): void
    {
        $registry = new Currencies(array_map(
            static fn(array $currency): array => ['scale' => 10] + $currency,
            BundledCurrencies::crypto()
        ));

        $usdt = new Money('1.0123456789', new Currency('USDT', $registry));

        self::assertSame('1.0123456789', $usdt->getAmount(false));
        self::assertSame('Tether USDt', $usdt->getCurrency()->getName());
        self::assertFalse($usdt->isSameCurrency(new Money('1', 'USDT')));
    }
}
