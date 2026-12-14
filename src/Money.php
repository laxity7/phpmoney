<?php

declare(strict_types=1);

namespace Laxity7\Money;

use JsonSerializable;
use Laxity7\Money\Exceptions\InvalidArgumentException;
use Stringable;

/**
 * Class for proper handling of money in different currencies.
 *
 * Allows performing arithmetic operations with money.
 * Supports comparison operations.
 * Supports up to Currencies::MAX_SCALE decimal places; numbers resulting from operations with more decimals are rounded.
 * Supports rounding half up, half down and down (toward zero).
 *
 * The class does not allow operations with different currencies.
 *
 * Example usage:
 *
 * $money1 = new Money(1.0, 'USD');
 * $money2 = new Money(2.0, 'USD');
 *
 * $money1->isSameCurrency($money2); // true
 * $money1->isEquals($money2); // false
 * $money1->isGreaterThan($money2); // false
 * $money1->isLessThan($money2); // true
 * $money1->isGreaterThanOrEquals($money2); // false
 * $money1->isLessThanOrEquals($money2); // true
 * $money1->plus($money2); // 3 USD
 * $money2->minus($money1); // 1 USD
 *
 * When calling the getAmount() method, it returns a string with trailing insignificant zeros removed after the decimal point.
 * The toString() method returns a string in the format "amount currency", e.g., "1 USD", "0.00000001 BTC".
 */
class Money implements JsonSerializable, Stringable
{
    public const ROUND_HALF_UP = PHP_ROUND_HALF_UP;
    public const ROUND_HALF_DOWN = PHP_ROUND_HALF_DOWN;
    /** Cuts the value to the currency scale toward zero, whatever the dropped tail is (truncation). */
    public const ROUND_DOWN = 5;
    /** A float is written with the fewest significant digits that read back as the same float, at most these. */
    private const FLOAT_ROUND_TRIP_DIGITS = 17;

    /** @var numeric-string */
    private readonly string $amount;
    private readonly Currency $currency;
    /** @var int<0, 30> */
    private readonly int $scale;

    /**
     * @param int|float|numeric-string $amount Amount of money. For large or precision-critical values pass a numeric string to avoid float precision loss.
     * @param non-empty-string|Currency $currency Currency code or Currency object
     * @param Currencies<int, Currency>|null $currencies Currency registry. When null, uses the global MoneyConfig registry.
     * @param self::ROUND_HALF_UP|self::ROUND_HALF_DOWN|self::ROUND_DOWN $roundingMode How an amount with more decimals than the currency scale is rounded
     */
    final public function __construct(
        int|float|string $amount,
        string|Currency $currency,
        ?Currencies $currencies = null,
        int $roundingMode = self::ROUND_HALF_UP
    ) {
        $this->currency = $currency instanceof Currency ? $currency : new Currency($currency, $currencies);
        $this->scale = $this->currency->getDecimalCount();
        $this->amount = $this->format($amount, null, $roundingMode);
    }

    /**
     * Checks if the currency of two objects is the same: the same code at the same number of decimals.
     *
     * EUR with 2 decimals and EUR from a registry with 4 decimals are different currencies, so every
     * operation between them throws instead of cutting the amount at the other scale. Same rule as
     * Currency::equals(); the scale is the one fixed when the object was created.
     */
    final public function isSameCurrency(self $other): bool
    {
        return $this->scale === $other->scale && $this->currency->getCode() === $other->currency->getCode();
    }

    /**
     * Checks if two objects are equal.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function isEquals(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->compare($this->amount, $other->amount) === 0;
    }

    /**
     * Checks that two objects are not equal.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function isNotEquals(self $other): bool
    {
        return !$this->isEquals($other);
    }

    /**
     * Check if the current object is greater than the passed one.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function isGreaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->compare($this->amount, $other->amount) === 1;
    }

    /**
     * Check if the current object is less than the passed one.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function isLessThan(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->compare($this->amount, $other->amount) === -1;
    }

    /**
     * Check if the current object is greater than or equal to the passed one.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function isGreaterThanOrEquals(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->compare($this->amount, $other->amount) >= 0;
    }

    /**
     * Check if the current object is less than or equal to the passed one.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function isLessThanOrEquals(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->compare($this->amount, $other->amount) <= 0;
    }

    /**
     * Sum two objects.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return $this->newInstance(bcadd($this->amount, $other->amount, $this->scale));
    }

    /**
     * Sum two objects.
     * Alias for the add method.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function plus(self $other): self
    {
        return $this->add($other);
    }

    /**
     * Subtract the passed object from the current one.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return $this->newInstance(bcsub($this->amount, $other->amount, $this->scale));
    }

    /**
     * Subtract the passed object from the current one.
     * Alias for the subtract method.
     *
     * @throws InvalidArgumentException if currencies do not match
     */
    final public function minus(self $other): self
    {
        return $this->subtract($other);
    }

    /**
     * Multiply the current object by the multiplier.
     *
     * @param int|float|numeric-string $multiplier Multiplier
     * @param self::ROUND_HALF_UP|self::ROUND_HALF_DOWN|self::ROUND_DOWN $roundingMode Rounding mode
     */
    final public function multiply(int|float|string $multiplier, int $roundingMode = self::ROUND_HALF_UP): self
    {
        $value = $this->round($this->exactProduct($multiplier), $roundingMode);

        return $this->newInstance($value);
    }

    /**
     * Divide the current object by the divisor.
     *
     * @param int|float|numeric-string $divisor Divisor
     * @param self::ROUND_HALF_UP|self::ROUND_HALF_DOWN|self::ROUND_DOWN $roundingMode Rounding mode
     *
     * @throws InvalidArgumentException if divisor is zero
     */
    final public function divide(int|float|string $divisor, int $roundingMode = self::ROUND_HALF_UP): self
    {
        $value = $this->round($this->roundableQuotient($this->amount, $divisor), $roundingMode);

        return $this->newInstance($value);
    }

    /**
     * Multiply the current object by the multiplier and divide by the divisor, rounding once.
     *
     * The product keeps every digit, however many decimals the factors carry, and only the quotient is
     * rounded to the currency scale. Chaining multiply() and divide() rounds the product first, which
     * can move the result across a half: 0.00000001 BTC × 0.50000000000000000000000000005
     * ÷ 1.0000000000000000000000000001 is exactly half a satoshi.
     *
     * @param int|float|numeric-string $multiplier Multiplier
     * @param int|float|numeric-string $divisor Divisor
     * @param self::ROUND_HALF_UP|self::ROUND_HALF_DOWN|self::ROUND_DOWN $roundingMode Rounding mode
     *
     * @throws InvalidArgumentException if divisor is zero
     */
    final public function multiplyAndDivide(
        int|float|string $multiplier,
        int|float|string $divisor,
        int $roundingMode = self::ROUND_HALF_UP
    ): self {
        $value = $this->round($this->roundableQuotient($this->exactProduct($multiplier), $divisor), $roundingMode);

        return $this->newInstance($value);
    }

    /**
     * Check if the current object is zero.
     */
    final public function isZero(): bool
    {
        return $this->compare($this->amount, '0') === 0;
    }

    /**
     * Check if the number is positive.
     */
    final public function isPositive(): bool
    {
        return $this->compare($this->amount, '0') === 1;
    }

    /**
     * Check if the number is negative.
     */
    final public function isNegative(): bool
    {
        return $this->compare($this->amount, '0') === -1;
    }

    /**
     * Returns the absolute value.
     */
    final public function abs(): self
    {
        if ($this->isNegative()) {
            return $this->negate();
        }

        return $this;
    }

    /**
     * Returns the negated value (positive becomes negative and vice versa).
     */
    final public function negate(): self
    {
        return $this->newInstance(bcmul($this->amount, '-1', $this->scale));
    }

    /**
     * Distributes the amount according to the given ratios without losing a minimum unit.
     *
     * The remainder (if any) is assigned one minimum unit at a time to the first parts with a positive ratio.
     * A part with ratio 0 is always exactly zero.
     * The sum of the returned parts always equals the original amount.
     *
     * Example: allocate(1, 1, 1) on $10.00 USD → [$3.34, $3.33, $3.33]
     *
     * @param int ...$ratios
     * @return self[]
     * @throws InvalidArgumentException if no ratios given, any ratio is negative, or all ratios are zero
     */
    final public function allocate(int ...$ratios): array
    {
        if (count($ratios) === 0) {
            throw new InvalidArgumentException('At least one ratio is required.');
        }
        foreach ($ratios as $ratio) {
            if ($ratio < 0) {
                throw new InvalidArgumentException('Ratios must not be negative.');
            }
        }

        $total = '0';
        foreach ($ratios as $ratio) {
            $total = bcadd($total, (string)$ratio, 0);
        }
        if (bccomp($total, '0', 0) === 0) {
            throw new InvalidArgumentException('Ratios must not all be zero.');
        }

        /** @var numeric-string $unit */
        $unit = $this->scale === 0 ? '1' : '0.' . str_repeat('0', $this->scale - 1) . '1'; // @phpstan-ignore varTag.nativeType
        $isNegative = $this->isNegative();
        /** @var numeric-string $signedUnit */
        $signedUnit = $isNegative ? '-' . $unit : $unit;

        $shares = [];
        $allocated = bcadd('0', '0', $this->scale);

        foreach ($ratios as $ratio) {
            // truncate toward zero to avoid over-allocation
            $share = bcadd(
                bcdiv(bcmul($this->amount, (string)$ratio, $this->scale + 4), $total, $this->scale + 4),
                '0',
                $this->scale
            );
            $shares[] = $share;
            $allocated = bcadd($allocated, $share, $this->scale);
        }

        $remainder = bcsub($this->amount, $allocated, $this->scale);
        $direction = $isNegative ? -1 : 1;
        // a part with ratio 0 must stay exactly zero, so only parts with a positive ratio take the remainder
        $recipients = array_keys(array_filter($ratios, static fn(int $ratio): bool => $ratio > 0));
        $count = count($recipients);
        $i = 0;

        while (bccomp($remainder, '0', $this->scale) === $direction) {
            $index = $recipients[$i % $count];
            $shares[$index] = bcadd($shares[$index], $signedUnit, $this->scale);
            $remainder = bcsub($remainder, $signedUnit, $this->scale);
            $i++;
        }

        /** @var array<int, numeric-string> $shares */
        return array_map(fn(string $amount) => $this->newInstance($amount), $shares);
    }

    /**
     * Splits the amount into $n equal parts without losing a minimum unit.
     *
     * Shorthand for allocate(1, 1, ..., 1).
     *
     * @return self[]
     * @throws InvalidArgumentException if $n is not positive
     */
    final public function split(int $n): array
    {
        if ($n <= 0) {
            throw new InvalidArgumentException('Split count must be greater than zero.');
        }

        return $this->allocate(...array_fill(0, $n, 1));
    }

    /**
     * Get amount.
     * @return numeric-string
     */
    final public function getAmount(bool $trimZero = true): string
    {
        if (!$trimZero) {
            return $this->amount;
        }

        if ($this->isZero()) {
            return '0';
        }

        if (!str_contains($this->amount, '.')) {
            return $this->amount;
        }

        $amount = rtrim(rtrim($this->amount, '0'), '.');

        /** @var numeric-string */
        return $amount;
    }

    /**
     * Get a currency.
     */
    final public function getCurrency(): Currency
    {
        return $this->currency;
    }

    /**
     * Get an object as a string in the format "amount currency".
     */
    final public function toString(bool $trimZero = true): string
    {
        return $this->getAmount($trimZero) . ' ' . $this->getCurrency()->getCode();
    }

    final public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @return array{amount: string, currency: non-empty-string}
     */
    final public function jsonSerialize(): array
    {
        return [
            'amount' => $this->getAmount(),
            'currency' => $this->getCurrency()->getCode(),
        ];
    }

    /**
     * @throws InvalidArgumentException if currencies do not match
     */
    private function assertSameCurrency(self $other): void
    {
        if (!$this->isSameCurrency($other)) {
            throw new InvalidArgumentException(sprintf(
                'Currencies must match: %s with %d decimals and %s with %d decimals.',
                $this->currency->getCode(),
                $this->scale,
                $other->currency->getCode(),
                $other->scale
            ));
        }
    }

    /**
     * Rounds a numeric string to the given scale using half-up rounding (BCMath-safe, no float cast).
     *
     * @param numeric-string $number
     * @return numeric-string
     */
    private function bcRound(string $number, int $scale): string
    {
        if ($this->fractionLength($number) <= $scale) {
            /** @var numeric-string */
            return bcadd($number, '0', $scale);
        }

        $isNegative = $number[0] === '-';
        /** @var numeric-string $rounder */
        $rounder = '0.' . str_repeat('0', $scale) . '5'; // @phpstan-ignore varTag.nativeType

        /** @var numeric-string $result */
        $result = $isNegative
            ? bcsub($number, $rounder, $scale)
            : bcadd($number, $rounder, $scale);

        return $result;
    }

    /**
     * Rounds a numeric string to the currency scale using the given mode (BCMath-safe, no float cast).
     *
     * Rounding is decided on the whole dropped tail: the value is compared with an exact half of one unit
     * at the target scale. The half modes round to the nearest unit; they differ only on an exact half:
     * ROUND_HALF_UP rounds away from zero, ROUND_HALF_DOWN rounds toward zero (symmetric for negatives).
     * ROUND_DOWN always cuts toward zero.
     *
     * @param numeric-string $value
     * @param self::ROUND_HALF_UP|self::ROUND_HALF_DOWN|self::ROUND_DOWN $roundingMode
     * @return numeric-string
     */
    private function round(string $value, int $roundingMode): string
    {
        return $this->roundToScale($value, $this->scale, $roundingMode);
    }

    /**
     * @param numeric-string $value
     * @param self::ROUND_HALF_UP|self::ROUND_HALF_DOWN|self::ROUND_DOWN $roundingMode
     * @return numeric-string
     */
    private function roundToScale(string $value, int $scale, int $roundingMode): string
    {
        $valueScale = max($this->fractionLength($value), $scale + 1);

        // Truncate toward zero at the target scale; the remainder is the part beyond it.
        $truncated = bcadd($value, '0', $scale);

        if ($roundingMode === self::ROUND_DOWN) {
            return $truncated;
        }

        $remainder = bcsub($value, $truncated, $valueScale);

        // Half of one unit at the target scale (e.g. "0.005" for scale 2, "0.5" for scale 0).
        /** @var numeric-string $half */
        $half = '0.' . str_repeat('0', $scale) . '5'; // @phpstan-ignore varTag.nativeType

        $cmp = bccomp(ltrim($remainder, '-'), $half, $valueScale);
        $roundAwayFromZero = $cmp === 1 || ($cmp === 0 && $roundingMode === self::ROUND_HALF_UP);

        if ($roundAwayFromZero) {
            /** @var numeric-string $unit */
            $unit = $scale === 0 ? '1' : '0.' . str_repeat('0', $scale - 1) . '1'; // @phpstan-ignore varTag.nativeType
            $truncated = $value[0] === '-'
                ? bcsub($truncated, $unit, $scale)
                : bcadd($truncated, $unit, $scale);
        }

        /** @var numeric-string */
        return $truncated;
    }

    /**
     * The amount times the multiplier with every digit of both: a multiplier rounded first could turn a
     * product just below half a unit into an exact half.
     *
     * @param int|float|numeric-string $multiplier
     * @return numeric-string
     */
    private function exactProduct(int|float|string $multiplier): string
    {
        $exactMultiplier = $this->plainNumber($multiplier);

        return bcmul($this->amount, $exactMultiplier, $this->scale + $this->fractionLength($exactMultiplier));
    }

    /**
     * The quotient cut at scale+1 digits, with a sticky digit past them when the division is not exact,
     * so that rounding it to the scale gives the exact quotient's result.
     *
     * Every digit of the divisor takes part: a divisor rounded first could become zero or an exact factor.
     *
     * @param numeric-string $dividend
     * @param int|float|numeric-string $divisor
     * @return numeric-string
     *
     * @throws InvalidArgumentException if divisor is zero
     */
    private function roundableQuotient(string $dividend, int|float|string $divisor): string
    {
        $exactDivisor = $this->plainNumber($divisor);

        if (bccomp($exactDivisor, '0', $this->fractionLength($exactDivisor)) === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        $quotient = bcdiv($dividend, $exactDivisor, $this->scale + 1);

        return $this->markInexactQuotient($quotient, $dividend, $exactDivisor);
    }

    /**
     * bcdiv() truncates, so a quotient cut at scale+1 digits may look like an exact half while the real
     * quotient is slightly larger in magnitude. If the division is not exact, appends a sticky digit
     * one place further so the tail is never mistaken for zero.
     *
     * @param numeric-string $quotient Quotient truncated at scale+1 digits
     * @param numeric-string $dividend
     * @param numeric-string $divisor
     * @return numeric-string
     */
    private function markInexactQuotient(string $quotient, string $dividend, string $divisor): string
    {
        // A dividend with more decimals than the restored product would be cut by a narrower comparison.
        $checkScale = max($this->scale + 1 + $this->fractionLength($divisor), $this->fractionLength($dividend));
        $restored = bcmul($quotient, $divisor, $checkScale);

        if (bccomp($restored, $dividend, $checkScale) === 0) {
            return $quotient;
        }

        // Value is not representable in scale+1 digits: the true tail is non-zero.
        /** @var numeric-string $sticky */
        $sticky = '0.' . str_repeat('0', $this->scale + 1) . '1'; // @phpstan-ignore varTag.nativeType

        /** @var numeric-string */
        return $this->isSignDifferent($dividend, $divisor)
            ? bcsub($quotient, $sticky, $this->scale + 2)
            : bcadd($quotient, $sticky, $this->scale + 2);
    }

    /**
     * @param numeric-string $dividend
     * @param numeric-string $divisor
     */
    private function isSignDifferent(string $dividend, string $divisor): bool
    {
        return $divisor[0] === '-' xor $dividend[0] === '-';
    }

    private function fractionLength(string $number): int
    {
        $dotPos = strpos($number, '.');

        return $dotPos === false ? 0 : strlen($number) - $dotPos - 1;
    }

    /**
     * Formats a value to a numeric string with the given scale, rounded once from every digit given.
     *
     * @param int|float|numeric-string $amount
     * @param self::ROUND_HALF_UP|self::ROUND_HALF_DOWN|self::ROUND_DOWN $roundingMode
     * @return numeric-string
     */
    private function format(int|float|string $amount, ?int $scale = null, int $roundingMode = self::ROUND_HALF_UP): string
    {
        $scale ??= $this->scale;
        $number = $this->plainNumber($amount);

        return $roundingMode === self::ROUND_HALF_UP
            ? $this->bcRound($number, $scale)
            : $this->roundToScale($number, $scale, $roundingMode);
    }

    /**
     * The value as a plain decimal string with every digit it carries: an integer losslessly (a float
     * cast would corrupt values above 2^53), a float in the fewest digits that read back as it, so no
     * binary noise reaches a large scale, and a numeric string as written.
     *
     * @param int|float|numeric-string $value
     * @return numeric-string
     */
    private function plainNumber(int|float|string $value): string
    {
        if (is_int($value)) {
            return (string)$value;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Amount must be a finite number.');
            }

            return $this->expandExponent($this->shortestFloat($value));
        }

        $value = trim($value);
        if (!is_numeric($value)) {
            throw new InvalidArgumentException('Amount must be numeric.');
        }

        // Scientific notation in string form (e.g., "1.5E+10") is expanded without a float round trip.
        return stripos($value, 'e') !== false ? $this->expandExponent($value) : $value;
    }

    /** @return numeric-string the float in scientific notation with the fewest digits that read back as it */
    private function shortestFloat(float $value): string
    {
        for ($digits = 1; $digits < self::FLOAT_ROUND_TRIP_DIGITS; $digits++) {
            $printed = sprintf('%.' . ($digits - 1) . 'e', $value);
            if ((float)$printed === $value) {
                /** @var numeric-string */
                return $printed;
            }
        }

        /** @var numeric-string */
        return sprintf('%.' . (self::FLOAT_ROUND_TRIP_DIGITS - 1) . 'e', $value);
    }

    /**
     * Converts a numeric string in scientific notation to plain decimal notation using string shifts only.
     *
     * @return numeric-string
     */
    private function expandExponent(string $number): string
    {
        [$mantissa, $exponent] = explode('e', strtolower($number), 2);
        $exponent = (int)$exponent;

        $sign = '';
        if ($mantissa !== '' && ($mantissa[0] === '-' || $mantissa[0] === '+')) {
            $sign = $mantissa[0] === '-' ? '-' : '';
            $mantissa = substr($mantissa, 1);
        }

        $parts = explode('.', $mantissa, 2);
        $digits = $parts[0] . ($parts[1] ?? '');
        $pointPos = strlen($parts[0]) + $exponent;

        if ($pointPos <= 0) {
            $result = '0.' . str_repeat('0', -$pointPos) . $digits;
        } elseif ($pointPos >= strlen($digits)) {
            $result = $digits . str_repeat('0', $pointPos - strlen($digits));
        } else {
            $result = substr($digits, 0, $pointPos) . '.' . substr($digits, $pointPos);
        }

        $result = ltrim($result, '0');
        if ($result === '' || $result[0] === '.') {
            $result = '0' . $result;
        }

        /** @var numeric-string $numeric */
        $numeric = $sign . $result; // @phpstan-ignore varTag.nativeType

        return $numeric;
    }

    /**
     * @param numeric-string $amount
     */
    private function newInstance(string $amount): self
    {
        return new self($amount, $this->currency);
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $other
     */
    private function compare(string $amount, string $other): int
    {
        return bccomp($amount, $other, $this->scale);
    }
}
