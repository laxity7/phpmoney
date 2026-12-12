<?php

declare(strict_types=1);

namespace Laxity7\Money\Test;

use Laxity7\Money\Currencies\Currencies;
use Laxity7\Money\Currency;
use Laxity7\Money\Exceptions\UnacceptableCurrencyException;
use Laxity7\Money\Exceptions\UnknownCurrencyException;
use Laxity7\Money\Test\Stubs\MoneyConfigStub;
use PHPUnit\Framework\TestCase;

final class CurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        MoneyConfigStub::configure(checkAcceptable: true);
    }

    public function testIsAcceptable(): void
    {
        $currency = new Currency('USD');
        self::assertTrue($currency->isAcceptable());

        $currency = new Currency('BTC');
        self::assertTrue($currency->isAcceptable());
    }

    public function testGetDecimalCount(): void
    {
        $currency = new Currency('USD');
        self::assertEquals(2, $currency->getDecimalCount());

        $currency = new Currency('BTC');
        self::assertEquals(8, $currency->getDecimalCount());

        $this->expectException(UnacceptableCurrencyException::class);
        $currency = new Currency('123');
        $currency->getDecimalCount();
    }

    public function testEqualsReturnsTrueWhenCurrencyIsTheSame(): void
    {
        $currency1 = new Currency('USD');
        $currency2 = new Currency('USD');

        self::assertTrue($currency1->equals($currency2));
    }

    public function testequalsReturnsFalseWhenCurrencyIsNotTheSame(): void
    {
        $currency1 = new Currency('USD');
        $currency2 = new Currency('EUR');

        self::assertFalse($currency1->equals($currency2));
    }

    public function testtoStringReturnsCurrencyCode(): void
    {
        $currency = new Currency('USD');

        self::assertEquals('USD', $currency->__toString());
        self::assertEquals('USD', $currency);
    }

    public function testjsonSerializeReturnsCurrencyCode(): void
    {
        $currency = new Currency('USD');

        self::assertEquals('USD', $currency->jsonSerialize());
    }

    public function testConstructThrowsExceptionWhenCurrencyCodeIsEmpty(): void
    {
        $this->expectException(UnknownCurrencyException::class);
        /** @phpstan-ignore-next-line */
        $currency = new Currency('');
    }

    public function testConstructThrowsExceptionWhenCurrencyCodeIsWrong(): void
    {
        $this->expectException(UnacceptableCurrencyException::class);
        $currency = new Currency('x');
    }

    public function testGetName(): void
    {
        $currency = new Currency('USD');
        self::assertEquals('US Dollar', $currency->getName());
    }

    public function testEqualsReturnsFalseWhenScaleDiffers(): void
    {
        $two = new Currency('EUR', self::registry('EUR', 2));
        $four = new Currency('EUR', self::registry('EUR', 4));

        self::assertFalse($two->equals($four));
        self::assertFalse($four->equals($two));
        self::assertFalse((new Currency('EUR'))->equals($four));
        self::assertFalse($four->equals(new Currency('EUR')));
    }

    public function testEqualsReturnsTrueForSameCodeAndScaleFromDifferentRegistries(): void
    {
        $global = new Currency('EUR');
        $explicit = new Currency('EUR', new Currencies([['name' => 'Another label', 'symbol' => 'EUR', 'scale' => 2]]));

        self::assertTrue($global->equals($explicit));
        self::assertTrue($explicit->equals($global));
    }

    public function testEqualsComparesCodeOfCurrenciesTheRegistryDoesNotKnow(): void
    {
        $registry = self::registry('EUR', 2);

        self::assertTrue((new Currency('XYZ', $registry))->equals(new Currency('XYZ', $registry)));
        self::assertFalse((new Currency('XYZ', $registry))->equals(new Currency('ABC', $registry)));
    }

    public function testEqualsReturnsFalseWhenOnlyOneRegistryKnowsTheCode(): void
    {
        $known = new Currency('EUR', self::registry('EUR', 2));
        $unknown = new Currency('EUR', self::registry('USD', 2));

        self::assertFalse($known->equals($unknown));
        self::assertFalse($unknown->equals($known));
    }

    /**
     * @param non-empty-string $code
     * @param int<0, 30> $scale
     */
    private static function registry(string $code, int $scale): Currencies
    {
        return new Currencies([['name' => $code, 'symbol' => $code, 'scale' => $scale]]);
    }
}
