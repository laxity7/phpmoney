<?php

declare(strict_types=1);

namespace Laxity7\Money\Test;

use Laxity7\Money\Money;
use Laxity7\Money\Test\Stubs\MoneyConfigStub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Contract of Money::allocate() for zero ratios: a part with ratio 0 always gets exactly zero,
 * the remainder goes only to parts with a ratio above zero (first parts first),
 * and the parts always sum to the original amount.
 *
 * @covers Money
 */
final class MoneyAllocateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        MoneyConfigStub::configure();
    }

    /**
     * @param numeric-string $amount
     * @param non-empty-string $currency
     * @param list<int> $ratios
     * @param list<string> $expected amounts as getAmount(false) returns them
     */
    #[DataProvider('zeroRatioProvider')]
    public function testZeroRatioPartGetsNothing(string $amount, string $currency, array $ratios, array $expected): void
    {
        $parts = (new Money($amount, $currency))->allocate(...$ratios);

        self::assertSame($expected, array_map(static fn(Money $part): string => $part->getAmount(false), $parts));
        foreach ($ratios as $i => $ratio) {
            if ($ratio === 0) {
                self::assertTrue($parts[$i]->isZero(), "part $i has ratio 0 but got {$parts[$i]->getAmount(false)}");
            }
        }
        self::assertSame((new Money($amount, $currency))->getAmount(false), $this->sum($parts)->getAmount(false));
    }

    /**
     * @return iterable<string, array{numeric-string, non-empty-string, list<int>, list<string>}>
     */
    public static function zeroRatioProvider(): iterable
    {
        yield 'zero ratio in the middle' => ['0.05', 'EUR', [1, 0, 1, 1], ['0.02', '0.00', '0.02', '0.01']];
        yield 'zero ratio in the middle, remainder 1' => ['10.00', 'USD', [1, 0, 1, 1], ['3.34', '0.00', '3.33', '3.33']];
        yield 'zero ratio first, nothing but remainder' => ['0.01', 'EUR', [0, 1, 1], ['0.00', '0.01', '0.00']];
        yield 'zero ratio first' => ['10.00', 'USD', [0, 1, 1, 1], ['0.00', '3.34', '3.33', '3.33']];
        yield 'zero ratio last' => ['0.02', 'EUR', [1, 1, 1, 0], ['0.01', '0.01', '0.00', '0.00']];
        yield 'several zero ratios' => ['0.05', 'EUR', [1, 0, 0, 1, 1, 0], ['0.02', '0.00', '0.00', '0.02', '0.01', '0.00']];
        yield 'weighted with zero ratios' => ['10.00', 'USD', [0, 1, 2, 0, 3], ['0.00', '1.67', '3.33', '0.00', '5.00']];
        yield 'remainder reaches past every zero ratio' => [
            '0.04',
            'EUR',
            [1, 0, 1, 0, 1, 0, 1, 0, 1],
            ['0.01', '0.00', '0.01', '0.00', '0.01', '0.00', '0.01', '0.00', '0.00'],
        ];
        yield 'crypto, remainder reaches past every zero ratio' => [
            '0.00000004',
            'BTC',
            [0, 1, 0, 1, 0, 1, 0, 1, 0, 1],
            ['0.00000000', '0.00000001', '0.00000000', '0.00000001', '0.00000000', '0.00000001', '0.00000000', '0.00000001', '0.00000000', '0.00000000'],
        ];
        yield 'all but one ratio zero' => ['0.05', 'EUR', [0, 0, 1, 0], ['0.00', '0.00', '0.05', '0.00']];
        yield 'all but one ratio zero, big ratio' => ['10.01', 'USD', [0, 7, 0], ['0.00', '10.01', '0.00']];
        yield 'negative, zero ratio in the middle' => ['-0.05', 'EUR', [1, 0, 1, 1], ['-0.02', '0.00', '-0.02', '-0.01']];
        yield 'negative, zero ratio first' => ['-10.00', 'USD', [0, 1, 1, 1], ['0.00', '-3.34', '-3.33', '-3.33']];
        yield 'negative, all but one ratio zero' => ['-0.05', 'EUR', [0, 1, 0], ['0.00', '-0.05', '0.00']];
        yield 'scale 0, zero ratios at both ends' => ['10', 'JPY', [0, 1, 1, 1, 0], ['0', '4', '3', '3', '0']];
        yield 'scale 0, zero ratio in the middle' => ['2', 'JPY', [1, 0, 1, 1], ['1', '0', '1', '0']];
        yield 'scale 0, negative' => ['-2', 'JPY', [1, 0, 1, 1], ['-1', '0', '-1', '0']];
        yield 'zero amount' => ['0.00', 'EUR', [0, 1, 0, 2], ['0.00', '0.00', '0.00', '0.00']];
    }

    /**
     * Random amounts and ratios with zeros: allocating with zero ratios must equal allocating
     * among the positive ratios only, with exact zeros put back in place of the zero ratios.
     */
    public function testZeroRatiosMatchAllocationAmongPositiveRatios(): void
    {
        mt_srand(20261210);
        $currencies = [['EUR', 2], ['JPY', 0], ['BTC', 8]];

        for ($n = 0; $n < 2000; $n++) {
            [$currency, $scale] = $currencies[mt_rand(0, count($currencies) - 1)];
            $units = (string)mt_rand(-100000, 100000);
            $amount = $scale === 0 ? $units : bcdiv($units, bcpow('10', (string)$scale), $scale);

            $ratios = [];
            $length = mt_rand(1, 8);
            for ($i = 0; $i < $length; $i++) {
                $ratios[] = mt_rand(0, 2) === 0 ? 0 : mt_rand(1, 9);
            }
            if (array_sum($ratios) === 0) {
                $ratios[mt_rand(0, $length - 1)] = mt_rand(1, 9);
            }

            $money = new Money($amount, $currency);
            $parts = $money->allocate(...$ratios);
            $positive = $money->allocate(...array_values(array_filter($ratios, static fn(int $r): bool => $r > 0)));

            $expected = [];
            $k = 0;
            foreach ($ratios as $ratio) {
                $expected[] = $ratio === 0 ? '0' : $positive[$k++]->getAmount();
            }
            $case = "$amount $currency allocate(" . implode(', ', $ratios) . ')';

            self::assertSame($expected, array_map(static fn(Money $part): string => $part->getAmount(), $parts), $case);
            self::assertSame($money->getAmount(false), $this->sum($parts)->getAmount(false), $case);
        }
    }

    /**
     * @param Money[] $parts
     */
    private function sum(array $parts): Money
    {
        $sum = array_shift($parts);
        self::assertNotNull($sum);
        foreach ($parts as $part) {
            $sum = $sum->add($part);
        }

        return $sum;
    }
}
