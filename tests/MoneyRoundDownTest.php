<?php

declare(strict_types=1);

namespace Laxity7\Money\Test;

use Laxity7\Money\Money;
use Laxity7\Money\Test\Stubs\MoneyConfigStub;
use PHPUnit\Framework\TestCase;

/**
 * Contract of Money::ROUND_DOWN: the value is cut to the currency scale toward zero (truncation),
 * whatever the dropped tail is; a negative result that becomes zero carries no sign.
 * The mode applies to multiply(), divide() and to the constructor.
 *
 * @covers Money
 */
final class MoneyRoundDownTest extends TestCase
{
    private const SEED = 20261210;
    private const PAIRS = 2000;
    private const REF_SCALE = 40;

    protected function setUp(): void
    {
        parent::setUp();
        MoneyConfigStub::configure();
    }

    /**
     * @return iterable<string, array{non-empty-string, numeric-string, numeric-string, string}>
     */
    public static function multiplyProvider(): iterable
    {
        // [currency, amount, multiplier, expected]
        yield 'tail above half' => ['EUR', '1', '0.0151', '0.01'];
        yield 'tail just below a unit' => ['EUR', '1', '0.0099', '0'];
        yield 'exact half' => ['EUR', '1', '0.005', '0'];
        yield 'repeating' => ['EUR', '10', '0.33333', '3.33'];
        yield 'crm 19232.78*1.019007' => ['EUR', '19232.78', '1.019007', '19598.33'];
        yield 'crm 6109.5*1.141569' => ['EUR', '6109.5', '1.141569', '6974.41'];
        yield 'exact, no rounding' => ['EUR', '10.25', '2', '20.5'];
        yield 'negative toward zero' => ['EUR', '-1', '0.0151', '-0.01'];
        yield 'negative multiplier' => ['EUR', '1', '-0.0199', '-0.01'];
        yield 'negative becomes zero' => ['EUR', '-1', '0.0099', '0'];
        yield 'negative both' => ['EUR', '-1', '-0.0199', '0.01'];
        yield 'scale 0' => ['JPY', '5', '0.5', '2'];
        yield 'scale 0 negative' => ['JPY', '-5', '0.5', '-2'];
        yield 'btc tail' => ['BTC', '0.00000001', '0.99999999', '0'];
        yield 'eth tail beyond 15 digits' => ['ETH', '0.000000001', '1.999999999999', '0.000000001'];
        yield 'zero' => ['EUR', '0', '0.123', '0'];
    }

    /**
     * @dataProvider multiplyProvider
     * @param non-empty-string $currency
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     */
    public function testMultiply(string $currency, string $amount, string $multiplier, string $expected): void
    {
        self::assertSame($expected, (new Money($amount, $currency))->multiply($multiplier, Money::ROUND_DOWN)->getAmount());
    }

    /**
     * @return iterable<string, array{non-empty-string, numeric-string, numeric-string, string}>
     */
    public static function divideProvider(): iterable
    {
        // [currency, amount, divisor, expected]
        yield 'repeating 20/3' => ['EUR', '20', '3', '6.66'];
        yield 'short result 1/8' => ['EUR', '1', '8', '0.12'];
        yield 'exact half 1/200' => ['EUR', '1', '200', '0'];
        yield 'inexact quotient just above half' => ['EUR', '1', '199.99999999999999', '0'];
        yield 'exact 100/8' => ['EUR', '100', '8', '12.5'];
        yield 'negative 20/3' => ['EUR', '-20', '3', '-6.66'];
        yield 'negative divisor' => ['EUR', '20', '-3', '-6.66'];
        yield 'negative becomes zero' => ['EUR', '1', '-199', '0'];
        yield 'scale 0' => ['JPY', '5', '2', '2'];
        yield 'btc 2/3' => ['BTC', '2', '3', '0.66666666'];
        yield 'zero' => ['EUR', '0', '7', '0'];
    }

    /**
     * @dataProvider divideProvider
     * @param non-empty-string $currency
     * @param numeric-string $amount
     * @param numeric-string $divisor
     */
    public function testDivide(string $currency, string $amount, string $divisor, string $expected): void
    {
        self::assertSame($expected, (new Money($amount, $currency))->divide($divisor, Money::ROUND_DOWN)->getAmount());
    }

    /**
     * @return iterable<string, array{int|float|numeric-string, non-empty-string, string}>
     */
    public static function constructorProvider(): iterable
    {
        // [amount, currency, expected with getAmount(false)]
        yield 'tail above half' => ['10.009', 'EUR', '10.00'];
        yield 'tail just below a unit' => ['1.999999', 'EUR', '1.99'];
        yield 'exact half' => ['0.125', 'EUR', '0.12'];
        yield 'short' => ['10.5', 'EUR', '10.50'];
        yield 'negative' => ['-10.009', 'EUR', '-10.00'];
        yield 'negative becomes zero' => ['-0.004', 'EUR', '0.00'];
        yield 'long string' => ['12345678901234567890.129', 'EUR', '12345678901234567890.12'];
        yield 'scientific' => ['1.59E-2', 'EUR', '0.01'];
        yield 'integer' => [5, 'EUR', '5.00'];
        yield 'float' => [10.009, 'EUR', '10.00'];
        yield 'float binary below' => [1.005, 'EUR', '1.00'];
        yield 'negative float' => [-10.009, 'EUR', '-10.00'];
        yield 'scale 0' => ['5.9', 'JPY', '5'];
        yield 'crypto scale 8' => ['1.123456789', 'BTC', '1.12345678'];
    }

    /**
     * @dataProvider constructorProvider
     * @param int|float|numeric-string $amount
     * @param non-empty-string $currency
     */
    public function testConstructor(int|float|string $amount, string $currency, string $expected): void
    {
        self::assertSame($expected, (new Money($amount, $currency, roundingMode: Money::ROUND_DOWN))->getAmount(false));
    }

    public function testConstructorKeepsHalfUpByDefault(): void
    {
        self::assertSame('10.01', (new Money('10.009', 'EUR'))->getAmount(false));
        self::assertSame('10.01', (new Money('10.009', 'EUR', roundingMode: Money::ROUND_HALF_UP))->getAmount(false));
        self::assertSame('1.01', (new Money(1.005, 'EUR'))->getAmount(false));
    }

    public function testConstructorHalfDown(): void
    {
        self::assertSame('0.12', (new Money('0.125', 'EUR', roundingMode: Money::ROUND_HALF_DOWN))->getAmount(false));
        self::assertSame('0.13', (new Money('0.1251', 'EUR', roundingMode: Money::ROUND_HALF_DOWN))->getAmount(false));
        self::assertSame('-0.12', (new Money('-0.125', 'EUR', roundingMode: Money::ROUND_HALF_DOWN))->getAmount(false));
    }

    public function testResultsOfOperationsKeepTheirOwnRounding(): void
    {
        $money = new Money('10.009', 'EUR', roundingMode: Money::ROUND_DOWN);

        self::assertSame('10.00', $money->getAmount(false));
        self::assertSame('20.00', $money->plus(new Money('10', 'EUR'))->getAmount(false));
        self::assertSame('3.34', $money->multiply('0.3335')->getAmount(false), 'later operations default to half-up');
    }

    /**
     * @return iterable<string, array{non-empty-string, int}>
     */
    public static function randomScaleProvider(): iterable
    {
        yield 'EUR scale 2' => ['EUR', 2];
        yield 'JPY scale 0' => ['JPY', 0];
        yield 'BTC scale 8' => ['BTC', 8];
    }

    /**
     * @dataProvider randomScaleProvider
     * @param non-empty-string $currency
     */
    public function testMatchesBcmathTruncation(string $currency, int $scale): void
    {
        mt_srand(self::SEED + $scale);

        for ($i = 0; $i < self::PAIRS; $i++) {
            $amount = self::randomDecimal($scale + mt_rand(0, 6), 10);
            $factor = self::randomDecimal(mt_rand(0, 8), 3);

            self::assertSame(
                self::truncate($amount, $scale),
                (new Money($amount, $currency, roundingMode: Money::ROUND_DOWN))->getAmount(),
                "new Money($amount, $currency)"
            );

            $exact = new Money($amount, $currency, roundingMode: Money::ROUND_DOWN);
            self::assertSame(
                self::truncate(bcmul($exact->getAmount(false), $factor, self::REF_SCALE), $scale),
                $exact->multiply($factor, Money::ROUND_DOWN)->getAmount(),
                "$amount * $factor ($currency)"
            );

            if (bccomp($factor, '0', 10) !== 0) {
                self::assertSame(
                    self::truncate(bcdiv($exact->getAmount(false), $factor, self::REF_SCALE), $scale),
                    $exact->divide($factor, Money::ROUND_DOWN)->getAmount(),
                    "$amount / $factor ($currency)"
                );
            }
        }
    }

    /**
     * @return numeric-string
     */
    private static function randomDecimal(int $fractionDigits, int $maxIntDigits): string
    {
        $int = '';
        for ($i = mt_rand(0, $maxIntDigits); $i > 0; $i--) {
            $int .= (string)mt_rand(0, 9);
        }
        $int = ltrim($int, '0');
        $int = $int === '' ? '0' : $int;

        $frac = '';
        for ($i = 0; $i < $fractionDigits; $i++) {
            $frac .= (string)mt_rand(0, 9);
        }

        $sign = mt_rand(0, 3) === 0 ? '-' : '';

        /** @var numeric-string $result */
        $result = $sign . $int . ($frac !== '' ? '.' . $frac : ''); // @phpstan-ignore varTag.nativeType

        return $result;
    }

    /**
     * Pure bcmath reference: bcadd() cuts toward zero.
     *
     * @param numeric-string $value
     */
    private static function truncate(string $value, int $scale): string
    {
        $number = bcadd($value, '0', $scale);

        if (str_contains($number, '.')) {
            $number = rtrim(rtrim($number, '0'), '.');
        }

        return $number === '-0' || $number === '' ? '0' : $number;
    }
}
