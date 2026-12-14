# PHP Money

PHP library to make working with money with fiat and cryptocurrencies safer and easier!

[![License](https://img.shields.io/github/license/laxity7/phpmoney.svg)](https://github.com/laxity7/phpmoney/blob/master/LICENSE)
[![Latest Stable Version](https://img.shields.io/packagist/v/laxity7/phpmoney.svg)](https://packagist.org/packages/laxity7/phpmoney)
[![Total Downloads](https://img.shields.io/packagist/dt/laxity7/phpmoney.svg)](https://packagist.org/packages/laxity7/phpmoney)

## Install

Install via composer

```shell
composer require laxity7/phpmoney
```

## Requirements

This library requires the [BCMath PHP extension](https://www.php.net/manual/en/book.bc.php).

Version 1.0.0 requires PHP 8.1+. For older version of PHP, use version 0.0.1 of this library, which requires PHP 7.4.

## Features

- Fiat and cryptocurrency support
- JSON Serialization
- String representation
- Transparent calculation logic upon availability
- Money formatting
- Currency repositories (ISO currencies and TOP100 cryptocurrencies included)

## Usage

Basic usage example:

```php
use Laxity7\Money\Money;
use Laxity7\Money\Currency;

$tenEur = new Money(10.50, 'EUR');
//$tenEur = new Money(10.50, new Currency('EUR')); // the same as above
$twentyOneEur = $tenEur->add($tenEur);
echo $twentyOneEur->getAmount(); // 21
echo $twentyOneEur->getCurrency(); // EUR
echo $twentyOneEur; // 21 EUR
echo json_encode($twentyOneEur); // {"amount":"21","currency":"EUR"}

$btc = new Money(0.00000001, 'BTC');
$eth = new Money(1.01, 'USDT');
$sum = $btc->add($eth); // throws \Laxity7\Money\Exceptions\InvalidArgumentException
```

Configuration example:

```php
use Laxity7\Money\Money;
use Laxity7\Money\MoneyConfig;
use Laxity7\Money\Currencies\Currencies;

// You can configure your own currencies only once. You can't change it later.
// Scale is the number of decimal places in the currency (e.g. 2 for USD, 8 for BTC). Max is 30.
MoneyConfig::configure(
    new Currencies([
        ['name' => 'US Dollar', 'symbol' => 'USD', 'scale' => 2],
        ['name' => 'Euro', 'symbol' => 'EUR', 'scale' => 4],
        ['name' => 'MyCoin', 'symbol' => 'MC', 'scale' => 8],
    ])
);


//...
$tenEur = new Money(10.50, 'USD'); // ok
$tenMyCoin = new Money(10.50, 'MyCoin'); // ok
$tenBtc = new Money(10.50, 'BTC'); // throws \Laxity7\Money\Exceptions\UnacceptableCurrencyException
```

Bundled currency lists:

The fiat (ISO 4217) and top-100 crypto lists the default registry is built from are available as plain
data, keyed by code, in the shape the `Currencies` constructor takes. Use them to build your own registry,
for example with another scale for every coin:

```php
use Laxity7\Money\Currencies\AggregateCurrencies;
use Laxity7\Money\Currencies\BundledCurrencies;
use Laxity7\Money\Currencies\Currencies;
use Laxity7\Money\MoneyConfig;

BundledCurrencies::fiat()['EUR']; // ['name' => 'Euro', 'symbol' => 'EUR', 'scale' => 2]
BundledCurrencies::crypto()['BTC']; // ['name' => 'Bitcoin', 'symbol' => 'BTC', 'scale' => 8]

MoneyConfig::configure(
    new AggregateCurrencies(
        new Currencies(BundledCurrencies::fiat()),
        new Currencies(array_map(static fn(array $c): array => ['scale' => 10] + $c, BundledCurrencies::crypto())),
    )
);
```

Currency identity:

A currency is its code and its scale. The same code counted at another number of decimals is a different
currency: `Currency::equals()` and `Money::isSameCurrency()` return `false`, and every operation between
the two (`add`, `subtract`, `isEquals`, `isGreaterThan`, ...) throws
`\Laxity7\Money\Exceptions\InvalidArgumentException` instead of cutting one amount to the other's scale.
The currency name does not count.

```php
use Laxity7\Money\Currencies\Currencies;
use Laxity7\Money\Currency;
use Laxity7\Money\Money;

$eur4 = new Currency('EUR', new Currencies([['name' => 'Euro', 'symbol' => 'EUR', 'scale' => 4]]));

(new Money('1.00', 'EUR'))->add(new Money('1.0050', $eur4)); // throws InvalidArgumentException
(new Money('1.00', 'EUR'))->isSameCurrency(new Money('1.0050', $eur4)); // false
```

Rounding:

An amount with more decimals than the currency scale is rounded on creation, and the results of
`multiply()`, `divide()` and `multiplyAndDivide()` are rounded to the currency scale. The multiplier
and the divisor take part with every digit given, and the result is rounded once. The mode decides how:

- `Money::ROUND_HALF_UP` (default) — to the nearest unit, an exact half away from zero: `1.005` → `1.01`, `-1.005` → `-1.01`;
- `Money::ROUND_HALF_DOWN` — to the nearest unit, an exact half toward zero: `1.005` → `1.00`;
- `Money::ROUND_DOWN` — always toward zero (truncation): `1.009` → `1.00`, `-1.009` → `-1.00`.

```php
use Laxity7\Money\Money;

echo (new Money('10.009', 'EUR'))->getAmount(); // 10.01
echo (new Money('10.009', 'EUR', roundingMode: Money::ROUND_DOWN))->getAmount(); // 10
echo (new Money('20', 'EUR'))->divide(3, Money::ROUND_DOWN)->getAmount(); // 6.66
```

`multiplyAndDivide()` multiplies and divides with a single rounding: the product keeps every digit, and
only the quotient is rounded. Chaining `multiply()` and `divide()` rounds the product first, which can
move the result across a half:

```php
use Laxity7\Money\Money;

$satoshi = new Money('0.00000001', 'BTC');
$rate = '0.50000000000000000000000000005';
$divisor = '1.0000000000000000000000000001'; // the exact result is half a satoshi

echo $satoshi->multiply($rate, Money::ROUND_HALF_DOWN)->divide($divisor, Money::ROUND_HALF_DOWN)->getAmount(); // 0.00000001
echo $satoshi->multiplyAndDivide($rate, $divisor, Money::ROUND_HALF_DOWN)->getAmount(); // 0
echo (new Money('10', 'EUR'))->multiplyAndDivide(2, 3)->getAmount(); // 6.67
```

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.
