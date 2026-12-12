<?php

declare(strict_types=1);

namespace Laxity7\Money\Test;

use Laxity7\Money\Currencies\Currencies;
use Laxity7\Money\Currency;
use Laxity7\Money\Exceptions\InvalidArgumentException;
use Laxity7\Money\Money;
use Laxity7\Money\Test\Stubs\MoneyConfigStub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A multiplier or divisor takes part in the operation with every digit it was given: rounding it to a
 * working scale first can turn a product just below half a unit into an exact half, or a tiny divisor
 * into zero.
 *
 * @covers Money
 */
final class MoneyExactOperandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        MoneyConfigStub::configure();
    }

    /** @return iterable<string, array{numeric-string, numeric-string, numeric-string}> */
    public static function multiplications(): iterable
    {
        yield 'just below half a satoshi' => ['1', '0.000000004999999999', '0'];
        yield 'exactly half a satoshi' => ['1', '0.000000005', '0.00000001'];
        yield 'just above half a satoshi' => ['1', '0.000000005000000000000000001', '0.00000001'];
        yield 'exponent just below half' => ['1', '4.999999999999999999e-9', '0'];
        yield 'negative just below half' => ['-1', '0.000000004999999999', '0'];
        yield 'twenty decimals multiplier' => ['3', '0.33333333333333333333', '1'];
        yield 'zero multiplier' => ['1', '0.00000000000000000000', '0'];
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     * @param numeric-string $expected
     */
    #[DataProvider('multiplications')]
    public function testMultiplierKeepsEveryDigit(string $amount, string $multiplier, string $expected): void
    {
        self::assertSame($expected, (new Money($amount, 'BTC'))->multiply($multiplier)->getAmount());
    }

    /** @return iterable<string, array{numeric-string, numeric-string, numeric-string}> */
    public static function divisions(): iterable
    {
        yield 'divisor just above two' => ['0.00000001', '2.00000000000000001', '0'];
        yield 'divisor exactly two' => ['0.00000001', '2', '0.00000001'];
        yield 'divisor just below two' => ['0.00000001', '1.99999999999999999', '0.00000001'];
        yield 'divisor past fourteen decimals' => ['1', '0.000000000000000001', '1000000000000000000'];
        yield 'negative divisor just above two' => ['0.00000001', '-2.00000000000000001', '0'];
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $divisor
     * @param numeric-string $expected
     */
    #[DataProvider('divisions')]
    public function testDivisorKeepsEveryDigit(string $amount, string $divisor, string $expected): void
    {
        self::assertSame($expected, (new Money($amount, 'BTC'))->divide($divisor)->getAmount());
    }

    public function testDivisionByAZeroWrittenWithManyDecimalsIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money('1', 'BTC'))->divide('0.00000000000000000000');
    }

    public function testRoundDownSeesTheWholeMultiplier(): void
    {
        self::assertSame('0', (new Money('1', 'BTC'))->multiply('0.000000009999999999', Money::ROUND_DOWN)->getAmount());
    }

    public function testFloatMultiplierStillMultipliesAsWritten(): void
    {
        self::assertSame('6974.42', (new Money('6109.5', 'EUR'))->multiply(1.141569)->getAmount());
        self::assertSame('0.00000001', (new Money('1', 'BTC'))->multiply(1.0E-8)->getAmount());
    }

    /** @return iterable<string, array{int<15, 30>, numeric-string}> */
    public static function scalesPastFourteen(): iterable
    {
        yield 'fifteen' => [15, '100.999999999999999'];
        yield 'eighteen' => [18, '100.999999999999999999'];
        yield 'maximum' => [Currencies::MAX_SCALE, '100.999999999999999999999999999999'];
    }

    /**
     * @param int<15, 30> $scale
     * @param numeric-string $amount
     */
    #[DataProvider('scalesPastFourteen')]
    public function testCurrencyScaleMayPassFourteen(int $scale, string $amount): void
    {
        self::assertSame($amount, self::money($amount, $scale)->getAmount());
    }

    public function testScaleAboveTheMaximumIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Currencies([['name' => 'Scratch', 'symbol' => 'XSC', 'scale' => Currencies::MAX_SCALE + 1]]); // @phpstan-ignore argument.type
    }

    public function testAmountPastFourteenDecimalsIsKeptAndSubtractedExactly(): void
    {
        $received = self::money('100.004999999999996', 15);

        self::assertSame('100.004999999999996', $received->getAmount());
        self::assertSame('0.004999999999996', $received->minus(self::money('100', 15))->getAmount());
    }

    public function testAmountPastTheScaleIsStillRoundedOnce(): void
    {
        self::assertSame('0.000000000000000002', self::money('0.0000000000000000015', 18)->getAmount());
    }

    public function testFloatAmountAtALargeScaleCarriesNoBinaryNoise(): void
    {
        self::assertSame('0.1', self::money(0.1, 18)->getAmount());
        self::assertSame('0.3', self::money(0.1 + 0.2, 16)->getAmount());
    }

    /**
     * @param int|float|numeric-string $amount
     * @param int<0, 30> $scale
     */
    private static function money(int|float|string $amount, int $scale): Money
    {
        return new Money($amount, new Currency('XSC', new Currencies([['name' => 'Scratch', 'symbol' => 'XSC', 'scale' => $scale]])));
    }
}
