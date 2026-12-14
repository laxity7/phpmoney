<?php

declare(strict_types=1);

namespace Laxity7\Money\Test;

use Laxity7\Money\Currencies\AggregateCurrencies;
use Laxity7\Money\Currencies\Currencies;
use Laxity7\Money\Exceptions\InvalidArgumentException;
use Laxity7\Money\Money;
use Laxity7\Money\MoneyConfig;
use Laxity7\Money\Test\Stubs\CryptoCurrenciesStub;
use Laxity7\Money\Test\Stubs\FiatCurrenciesStub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Contract of Money::multiplyAndDivide(): amount × multiplier ÷ divisor with the product kept exact,
 * every digit of both factors taking part, and only the quotient rounded once to the currency scale.
 * Chaining multiply() and divide() rounds twice and can land on the other side of a half.
 *
 * @covers Money
 */
final class MoneyMultiplyAndDivideTest extends TestCase
{
    /** A unit at the widest scale, standing in for a scratch value that is rounded only when displayed. */
    private const SCRATCH = 'XSC';
    private const MODES = [Money::ROUND_HALF_UP, Money::ROUND_HALF_DOWN, Money::ROUND_DOWN];

    protected function setUp(): void
    {
        parent::setUp();
        MoneyConfig::configure(new AggregateCurrencies(
            new FiatCurrenciesStub(),
            new CryptoCurrenciesStub(),
            new Currencies([['name' => 'Scratch', 'symbol' => self::SCRATCH, 'scale' => Currencies::MAX_SCALE]]),
        ));
    }

    /**
     * @return iterable<string, array{non-empty-string, numeric-string, numeric-string, numeric-string, string, string, string}>
     */
    public static function roundingModes(): iterable
    {
        // [currency, amount, multiplier, divisor, expected half-up, expected half-down, expected down]
        yield 'exact half from a product past the scale cap' => [
            'BTC', '0.00000001', '0.50000000000000000000000000005', '1.0000000000000000000000000001', '0.00000001', '0', '0',
        ];
        yield 'exact half' => ['EUR', '1', '1', '200', '0.01', '0', '0'];
        yield 'exact half from the multiplier' => ['EUR', '3', '0.5', '300', '0.01', '0', '0'];
        yield 'just below half' => ['EUR', '1', '1', '200.0000001', '0', '0', '0'];
        yield 'just above half' => ['EUR', '1', '1', '199.9999999', '0.01', '0.01', '0'];
        yield 'repeating' => ['EUR', '10', '2', '3', '6.67', '6.67', '6.66'];
        yield 'exact, no rounding' => ['EUR', '10.25', '4', '2', '20.5', '20.5', '20.5'];
        yield 'negative amount, exact half' => ['EUR', '-1', '1', '200', '-0.01', '0', '0'];
        yield 'negative multiplier' => ['EUR', '1', '-3', '200', '-0.02', '-0.01', '-0.01'];
        yield 'negative divisor' => ['EUR', '10', '2', '-3', '-6.67', '-6.67', '-6.66'];
        yield 'two negatives' => ['EUR', '-10', '2', '-3', '6.67', '6.67', '6.66'];
        yield 'three negatives' => ['EUR', '-10', '-2', '-3', '-6.67', '-6.67', '-6.66'];
        yield 'negative becomes zero' => ['EUR', '-1', '0.001', '1', '0', '0', '0'];
        yield 'scale 0 exact half' => ['JPY', '5', '1', '2', '3', '2', '2'];
        yield 'scale 0 negative exact half' => ['JPY', '-5', '3', '6', '-3', '-2', '-2'];
        yield 'zero amount' => ['EUR', '0', '1.23', '4.56', '0', '0', '0'];
        yield 'zero multiplier' => ['EUR', '12.34', '0', '7', '0', '0', '0'];
        yield 'widest scale repeating' => [
            self::SCRATCH, '1', '2', '3',
            '0.666666666666666666666666666667', '0.666666666666666666666666666667', '0.666666666666666666666666666666',
        ];
        yield 'widest scale exact half' => [
            self::SCRATCH, '0.000000000000000000000000000001', '1', '2', '0.000000000000000000000000000001', '0', '0',
        ];
        yield 'widest scale negative repeating' => [
            self::SCRATCH, '-1', '2', '3',
            '-0.666666666666666666666666666667', '-0.666666666666666666666666666667', '-0.666666666666666666666666666666',
        ];
    }

    /**
     * @param non-empty-string $currency
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     * @param numeric-string $divisor
     */
    #[DataProvider('roundingModes')]
    public function testRoundsTheExactQuotientOnceInEveryMode(
        string $currency,
        string $amount,
        string $multiplier,
        string $divisor,
        string $halfUp,
        string $halfDown,
        string $down
    ): void {
        $money = new Money($amount, $currency);

        self::assertSame($halfUp, $money->multiplyAndDivide($multiplier, $divisor)->getAmount(), 'default mode');
        self::assertSame($halfUp, $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_HALF_UP)->getAmount(), 'half up');
        self::assertSame($halfDown, $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_HALF_DOWN)->getAmount(), 'half down');
        self::assertSame($down, $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_DOWN)->getAmount(), 'down');
    }

    public function testKeepsAProductPastTheScaleCapExactAtTheWidestScale(): void
    {
        $quotient = (new Money('0.00000001', self::SCRATCH))
            ->multiplyAndDivide('0.50000000000000000000000000005', '1.0000000000000000000000000001', Money::ROUND_DOWN);

        self::assertSame('0.000000005', $quotient->getAmount());
    }

    public function testRoundsOnceWhereChainingRoundsTwice(): void
    {
        $money = new Money('0.00000001', 'BTC');
        $multiplier = '0.50000000000000000000000000005';
        $divisor = '1.0000000000000000000000000001';

        self::assertSame('0.00000001', $money->multiply($multiplier, Money::ROUND_HALF_DOWN)->divide($divisor, Money::ROUND_HALF_DOWN)->getAmount());
        self::assertSame('0', $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_HALF_DOWN)->getAmount());
    }

    /** @return iterable<string, array{non-empty-string, numeric-string, numeric-string}> */
    public static function multiplications(): iterable
    {
        yield 'exact half' => ['EUR', '1', '0.005'];
        yield 'repeating' => ['EUR', '10', '0.33333'];
        yield 'negative' => ['EUR', '-1', '0.015'];
        yield 'past the scale cap' => [self::SCRATCH, '0.000000000000000000000000000001', '0.5000000000000000000000000000000000001'];
        yield 'scale 0' => ['JPY', '5', '0.5'];
    }

    /**
     * @param non-empty-string $currency
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     */
    #[DataProvider('multiplications')]
    public function testDivisorOneRoundsAsMultiply(string $currency, string $amount, string $multiplier): void
    {
        $money = new Money($amount, $currency);

        foreach (self::MODES as $mode) {
            self::assertSame(
                $money->multiply($multiplier, $mode)->getAmount(false),
                $money->multiplyAndDivide($multiplier, 1, $mode)->getAmount(false),
                "mode $mode"
            );
        }
    }

    /** @return iterable<string, array{non-empty-string, numeric-string, numeric-string}> */
    public static function divisions(): iterable
    {
        yield 'exact half' => ['EUR', '1', '200'];
        yield 'repeating' => ['EUR', '10', '3'];
        yield 'negative divisor' => ['EUR', '1', '-200'];
        yield 'divisor past the scale cap' => ['BTC', '0.00000001', '1.9999999999999999999999999999999999999'];
        yield 'scale 0' => ['JPY', '5', '2'];
    }

    /**
     * @param non-empty-string $currency
     * @param numeric-string $amount
     * @param numeric-string $divisor
     */
    #[DataProvider('divisions')]
    public function testMultiplierOneRoundsAsDivide(string $currency, string $amount, string $divisor): void
    {
        $money = new Money($amount, $currency);

        foreach (self::MODES as $mode) {
            self::assertSame(
                $money->divide($divisor, $mode)->getAmount(false),
                $money->multiplyAndDivide(1, $divisor, $mode)->getAmount(false),
                "mode $mode"
            );
        }
    }

    /** @return iterable<string, array{int|float|numeric-string}> */
    public static function zeroDivisors(): iterable
    {
        yield 'int zero' => [0];
        yield 'float zero' => [0.0];
        yield 'negative float zero' => [-0.0];
        yield 'string zero' => ['0'];
        yield 'negative string zero' => ['-0'];
        yield 'zero with more decimals than the scale cap' => ['0.0000000000000000000000000000000000000'];
        yield 'zero in an exponent' => ['0e5'];
    }

    /** @param int|float|numeric-string $divisor */
    #[DataProvider('zeroDivisors')]
    public function testZeroDivisorIsRefused(int|float|string $divisor): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Division by zero.');

        (new Money('1', 'EUR'))->multiplyAndDivide('2', $divisor);
    }

    public function testZeroDivisorIsRefusedEvenForAZeroProduct(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Division by zero.');

        (new Money('0', 'EUR'))->multiplyAndDivide(0, 0);
    }

    /** @return iterable<string, array{non-empty-string, numeric-string, numeric-string, numeric-string, string, string}> */
    public static function extremeFactors(): iterable
    {
        // [currency, amount, multiplier, divisor, expected half-up, expected half-down]
        yield 'huge multiplier' => [
            'EUR', '12345678901234567890.12', '98765432109876543210.987654321', '7',
            '174189473052888278894501273725275937899.49', '174189473052888278894501273725275937899.49',
        ];
        yield 'huge multiplier over a tiny divisor' => [
            'EUR', '-12345678901234567890.12', '98765432109876543210.987654321', '0.0000000000000000000000000000000000003',
            '-4064421037900726507538363053589771884321482904028400000000000000000000000000',
            '-4064421037900726507538363053589771884321482904028400000000000000000000000000',
        ];
        yield 'huge divisor, exact half' => [
            'BTC', '1', '5000000000000000000000000000000', '1000000000000000000000000000000000000000', '0.00000001', '0',
        ];
        yield 'tiny factors cancel out' => [
            self::SCRATCH, '1', '0.0000000000000000000000000000000000000001', '0.0000000000000000000000000000000000000002', '0.5', '0.5',
        ];
        yield 'tiny multiplier below the widest scale' => [
            self::SCRATCH, '1', '0.000000000000000000000000000000000000001', '1', '0', '0',
        ];
    }

    /**
     * @param non-empty-string $currency
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     * @param numeric-string $divisor
     */
    #[DataProvider('extremeFactors')]
    public function testHandlesHugeAndTinyFactors(
        string $currency,
        string $amount,
        string $multiplier,
        string $divisor,
        string $halfUp,
        string $halfDown
    ): void {
        $money = new Money($amount, $currency);

        self::assertSame($halfUp, $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_HALF_UP)->getAmount(), 'half up');
        self::assertSame($halfDown, $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_HALF_DOWN)->getAmount(), 'half down');
    }

    /** @return iterable<string, array{numeric-string, numeric-string, string, string}> */
    public static function factorsPastTheScaleCap(): iterable
    {
        // [multiplier, divisor, expected half-up, expected half-down]
        yield 'multiplier just above half' => ['0.5000000000000000000000000000000000001', '1', '0.00000001', '0.00000001'];
        yield 'multiplier just below half' => ['0.4999999999999999999999999999999999999', '1', '0', '0'];
        yield 'divisor just above two' => ['1', '2.0000000000000000000000000000000000001', '0', '0'];
        yield 'divisor just below two' => ['1', '1.9999999999999999999999999999999999999', '0.00000001', '0.00000001'];
        yield 'both past the cap, exact half' => [
            '0.0000000000000000000000000000000000001', '0.0000000000000000000000000000000000002', '0.00000001', '0',
        ];
    }

    /**
     * @param numeric-string $multiplier
     * @param numeric-string $divisor
     */
    #[DataProvider('factorsPastTheScaleCap')]
    public function testFactorsKeepEveryDigitPastTheScaleCap(string $multiplier, string $divisor, string $halfUp, string $halfDown): void
    {
        $money = new Money('0.00000001', 'BTC');

        self::assertSame($halfUp, $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_HALF_UP)->getAmount(), 'half up');
        self::assertSame($halfDown, $money->multiplyAndDivide($multiplier, $divisor, Money::ROUND_HALF_DOWN)->getAmount(), 'half down');
    }

    public function testProductTailPastTheQuotientDigitsDecidesTheHalf(): void
    {
        $quotient = (new Money('1', 'BTC'))->multiplyAndDivide('0.0000000050000000000000000000000000001', '1', Money::ROUND_HALF_DOWN);

        self::assertSame('0.00000001', $quotient->getAmount());
    }

    public function testIntFactors(): void
    {
        self::assertSame('4.29', (new Money('10', 'EUR'))->multiplyAndDivide(3, 7)->getAmount());
        self::assertSame('1', (new Money('1', 'EUR'))->multiplyAndDivide(PHP_INT_MAX, PHP_INT_MAX)->getAmount());
        self::assertSame('-9223372036854775808', (new Money('1', 'EUR'))->multiplyAndDivide(PHP_INT_MIN, 1)->getAmount());
    }

    public function testFloatFactorsTakePartAsWritten(): void
    {
        self::assertSame('6974.42', (new Money('6109.5', 'EUR'))->multiplyAndDivide(1.141569, 1.0)->getAmount());
        self::assertSame('0.00000001', (new Money('1', 'BTC'))->multiplyAndDivide(1.0E-8, 2.0)->getAmount());
        self::assertSame('0', (new Money('1', 'BTC'))->multiplyAndDivide(1.0E-8, 2.0, Money::ROUND_HALF_DOWN)->getAmount());
    }

    public function testStringFactorsInExponentFormAreExpandedExactly(): void
    {
        self::assertSame('0', (new Money('1', 'BTC'))->multiplyAndDivide('1E-8', '2', Money::ROUND_HALF_DOWN)->getAmount());
        self::assertSame('0.00000001', (new Money('1', 'BTC'))->multiplyAndDivide('1E-8', '2')->getAmount());
    }

    /** @return iterable<string, array{float|string}> */
    public static function malformedFactors(): iterable
    {
        yield 'text' => ['abc'];
        yield 'two points' => ['1.2.3'];
        yield 'empty' => [''];
        yield 'infinite' => [INF];
        yield 'negative infinite' => [-INF];
        yield 'not a number' => [NAN];
    }

    #[DataProvider('malformedFactors')]
    public function testMalformedMultiplierIsRefused(float|string $multiplier): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money('1', 'EUR'))->multiplyAndDivide($multiplier, '1'); // @phpstan-ignore argument.type
    }

    #[DataProvider('malformedFactors')]
    public function testMalformedDivisorIsRefused(float|string $divisor): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money('1', 'EUR'))->multiplyAndDivide('1', $divisor); // @phpstan-ignore argument.type
    }

    /** @return iterable<string, array{non-empty-string, numeric-string, numeric-string, string}> */
    public static function resultScales(): iterable
    {
        // [currency, amount, multiplier, expected amount with every decimal of the scale]
        yield 'scale 2' => ['EUR', '10', '2', '6.67'];
        yield 'scale 0' => ['JPY', '10', '2', '7'];
        yield 'scale 8' => ['BTC', '10', '2', '6.66666667'];
        yield 'widest scale' => [self::SCRATCH, '10', '2', '6.666666666666666666666666666667'];
        yield 'zero at scale 2' => ['EUR', '0', '2', '0.00'];
        yield 'negative rounded to zero at scale 2' => ['EUR', '-0.01', '0.1', '0.00'];
    }

    /**
     * @param non-empty-string $currency
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     */
    #[DataProvider('resultScales')]
    public function testResultIsWrittenAtTheCurrencyScale(string $currency, string $amount, string $multiplier, string $expected): void
    {
        self::assertSame($expected, (new Money($amount, $currency))->multiplyAndDivide($multiplier, '3')->getAmount(false));
    }

    public function testResultKeepsTheCurrency(): void
    {
        $money = new Money('10', 'BTC');

        self::assertTrue($money->isSameCurrency($money->multiplyAndDivide(2, 3)));
    }

    public function testOriginalIsLeftUnchanged(): void
    {
        $money = new Money('10', 'EUR');

        $result = $money->multiplyAndDivide(2, 3);

        self::assertNotSame($money, $result);
        self::assertSame('10.00', $money->getAmount(false));
    }
}
