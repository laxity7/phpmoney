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
 * A currency is its code and its scale: EUR with 2 decimals and EUR with 4 decimals are different
 * currencies, so no operation between them may cut one amount to the other's scale.
 *
 * @covers Money
 */
final class MoneyCurrencyScaleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        MoneyConfigStub::configure();
    }

    /**
     * Every operation that takes another Money and requires the same currency.
     *
     * @return array<string, array{non-empty-string}>
     */
    public static function binaryOperationProvider(): array
    {
        return [
            'isEquals' => ['isEquals'],
            'isNotEquals' => ['isNotEquals'],
            'isGreaterThan' => ['isGreaterThan'],
            'isLessThan' => ['isLessThan'],
            'isGreaterThanOrEquals' => ['isGreaterThanOrEquals'],
            'isLessThanOrEquals' => ['isLessThanOrEquals'],
            'add' => ['add'],
            'plus' => ['plus'],
            'subtract' => ['subtract'],
            'minus' => ['minus'],
        ];
    }

    /**
     * @param non-empty-string $operation
     */
    #[DataProvider('binaryOperationProvider')]
    public function testOperationThrowsWhenTwoDecimalsMeetFour(string $operation): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currencies must match: EUR with 2 decimals and EUR with 4 decimals.');

        self::apply($operation, self::eur('1.00', 2), self::eur('1.0050', 4));
    }

    /**
     * @param non-empty-string $operation
     */
    #[DataProvider('binaryOperationProvider')]
    public function testOperationThrowsWhenFourDecimalsMeetTwo(string $operation): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currencies must match: EUR with 4 decimals and EUR with 2 decimals.');

        self::apply($operation, self::eur('1.0050', 4), self::eur('1.00', 2));
    }

    /**
     * Amounts equal in value still belong to different currencies when the scale differs.
     *
     * @param non-empty-string $operation
     */
    #[DataProvider('binaryOperationProvider')]
    public function testOperationThrowsEvenWhenAmountsAreEqual(string $operation): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::apply($operation, self::eur('1', 2), self::eur('1', 4));
    }

    /**
     * @param non-empty-string $operation
     */
    #[DataProvider('binaryOperationProvider')]
    public function testOperationThrowsAgainstTheGlobalRegistryScale(string $operation): void
    {
        $this->expectException(InvalidArgumentException::class);

        // the global registry counts EUR at 2 decimals
        self::apply($operation, new Money('1.00', 'EUR'), self::eur('1.0050', 4));
    }

    /**
     * @param non-empty-string $operation
     */
    #[DataProvider('binaryOperationProvider')]
    public function testOperationThrowsWhenScaleIsZeroAgainstTwo(string $operation): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::apply($operation, self::eur('1', 0), self::eur('1', 2));
    }

    public function testSameScaleFromDifferentRegistriesStillWorks(): void
    {
        $global = new Money('1.25', 'EUR');
        $explicit = new Money('0.75', new Currency('EUR', new Currencies([['name' => 'Euro, another label', 'symbol' => 'EUR', 'scale' => 2]])));

        self::assertTrue($global->isSameCurrency($explicit));
        self::assertTrue($explicit->isSameCurrency($global));
        self::assertSame('2.00', $global->add($explicit)->getAmount(false));
        self::assertSame('2.00', $explicit->plus($global)->getAmount(false));
        self::assertSame('0.50', $global->subtract($explicit)->getAmount(false));
        self::assertSame('-0.50', $explicit->minus($global)->getAmount(false));
        self::assertTrue($global->isGreaterThan($explicit));
        self::assertTrue($explicit->isLessThan($global));
        self::assertTrue($global->isGreaterThanOrEquals($explicit));
        self::assertTrue($explicit->isLessThanOrEquals($global));
        self::assertFalse($global->isEquals($explicit));
        self::assertTrue($global->isNotEquals($explicit));
        self::assertTrue((new Money('0.75', 'EUR'))->isEquals($explicit));
    }

    public function testSameNonDefaultScaleWorks(): void
    {
        $a = self::eur('1.0050', 4);
        $b = self::eur('0.0001', 4);

        self::assertSame('1.0051', $a->add($b)->getAmount(false));
        self::assertSame('1.0049', $a->subtract($b)->getAmount(false));
        self::assertTrue($a->isGreaterThan($b));
        self::assertTrue($a->isEquals(self::eur('1.005', 4)));
    }

    public function testIsSameCurrencyComparesScaleInBothDirections(): void
    {
        $two = self::eur('1.00', 2);
        $four = self::eur('1.0050', 4);

        self::assertFalse($two->isSameCurrency($four));
        self::assertFalse($four->isSameCurrency($two));
        self::assertTrue($two->isSameCurrency(self::eur('5', 2)));
        self::assertTrue($four->isSameCurrency(self::eur('5', 4)));
    }

    public function testIsSameCurrencyComparesCodeAtTheSameScale(): void
    {
        self::assertFalse((new Money('1', 'EUR'))->isSameCurrency(new Money('1', 'USD')));
        self::assertFalse((new Money('1', 'USD'))->isSameCurrency(new Money('1', 'EUR')));
    }

    public function testResultsKeepTheScaleOfTheirCurrency(): void
    {
        $four = self::eur('10.0001', 4);
        $two = self::eur('10', 2);

        $derived = [
            $four->multiply('2'),
            $four->divide('3'),
            $four->negate(),
            $four->negate()->abs(),
            $four->add($four),
            ...$four->allocate(1, 2),
            ...$four->split(3),
        ];

        foreach ($derived as $result) {
            self::assertTrue($result->isSameCurrency($four));
            self::assertFalse($result->isSameCurrency($two));
        }
    }

    public function testAllocatedPartsAddBackOnlyAtTheirOwnScale(): void
    {
        $four = self::eur('10.0001', 4);
        [$first, $second] = $four->allocate(1, 1);

        self::assertTrue($first->add($second)->isEquals($four));

        $this->expectException(InvalidArgumentException::class);
        $first->add(self::eur('5', 2));
    }

    private static function apply(string $operation, Money $a, Money $b): bool|Money
    {
        return match ($operation) {
            'isEquals' => $a->isEquals($b),
            'isNotEquals' => $a->isNotEquals($b),
            'isGreaterThan' => $a->isGreaterThan($b),
            'isLessThan' => $a->isLessThan($b),
            'isGreaterThanOrEquals' => $a->isGreaterThanOrEquals($b),
            'isLessThanOrEquals' => $a->isLessThanOrEquals($b),
            'add' => $a->add($b),
            'plus' => $a->plus($b),
            'subtract' => $a->subtract($b),
            'minus' => $a->minus($b),
            default => throw new \LogicException('Unknown operation ' . $operation),
        };
    }

    /**
     * @param numeric-string $amount
     * @param int<0, 30> $scale
     */
    private static function eur(string $amount, int $scale): Money
    {
        return new Money($amount, new Currency('EUR', new Currencies([['name' => 'Euro', 'symbol' => 'EUR', 'scale' => $scale]])));
    }
}
