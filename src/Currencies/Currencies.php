<?php

declare(strict_types=1);

namespace Laxity7\Money\Currencies;

use Laxity7\Money\Currency;
use Laxity7\Money\Exceptions\InvalidArgumentException;
use Laxity7\Money\Exceptions\UnknownCurrencyException;
use Traversable;

/**
 * Provides a list of currencies.
 * @template-implements \Laxity7\Money\Currencies<int, Currency>
 */
final class Currencies implements \Laxity7\Money\Currencies
{
    /** The most decimal places a currency may have. */
    public const MAX_SCALE = 30;

    /** @var array<non-empty-string, array{name: non-empty-string, symbol: non-empty-string, scale: int<0, 30>}> */
    private readonly array $currencies;

    /** @param array{name: non-empty-string, symbol: non-empty-string, scale: int<0, 30>}[] $currencies */
    public function __construct(array $currencies)
    {
        if (count($currencies) === 0) {
            throw new InvalidArgumentException('No currencies provided');
        }

        $list = [];
        foreach ($currencies as $currency) {
            if (!is_string($currency['name'] ?? null) || !is_string($currency['symbol'] ?? null) || !is_int($currency['scale'] ?? null)) {
                throw new InvalidArgumentException('Invalid currency data');
            }
            if ($currency['scale'] < 0) {
                throw new InvalidArgumentException('Currency scale must not be negative.');
            }
            if ($currency['scale'] > self::MAX_SCALE) {
                throw new InvalidArgumentException('Currency scale is too large. Maximum is ' . self::MAX_SCALE);
            }

            $list[$currency['symbol']] = $currency;
        }

        $this->currencies = $list;
    }

    public function contains(Currency $currency): bool
    {
        return isset($this->currencies[$currency->getCode()]);
    }

    public function getIterator(): Traversable
    {
        return new \ArrayIterator(
            array_map(
                fn(string $code) => new Currency($code, $this),
                array_keys($this->currencies)
            )
        );
    }

    public function getDecimalCount(Currency $currency): int
    {
        if (!isset($this->currencies[$currency->getCode()])) {
            throw new UnknownCurrencyException('Cannot find currency ' . $currency->getCode());
        }

        return $this->currencies[$currency->getCode()]['scale'];
    }

    public function getName(Currency $currency): string
    {
        if (!isset($this->currencies[$currency->getCode()])) {
            throw new UnknownCurrencyException('Cannot find currency ' . $currency->getCode());
        }

        return $this->currencies[$currency->getCode()]['name'];
    }
}
