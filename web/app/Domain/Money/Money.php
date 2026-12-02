<?php

declare(strict_types=1);

namespace App\Domain\Money;

use InvalidArgumentException;

/**
 * An amount of money in integer nanodollars (1 USD = 1,000,000,000).
 * Never built from a float.
 */
final readonly class Money
{
    private const NANODOLLARS_PER_DOLLAR = 1_000_000_000;

    private function __construct(public int $nanodollars) {}

    public static function fromNanodollars(int $nanodollars): self
    {
        if ($nanodollars < 0) {
            throw new InvalidArgumentException('Money cannot be negative.');
        }

        return new self($nanodollars);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function plus(Money $other): self
    {
        return new self($this->nanodollars + $other->nanodollars);
    }

    public function times(int $count): self
    {
        if ($count < 0) {
            throw new InvalidArgumentException('A money amount cannot be multiplied by a negative count.');
        }

        return new self($this->nanodollars * $count);
    }

    public function equals(Money $other): bool
    {
        return $this->nanodollars === $other->nanodollars;
    }

    /** The exact amount in dollars with 9 decimals, e.g. `0.000000002`. */
    public function toDecimalString(): string
    {
        $dollars = intdiv($this->nanodollars, self::NANODOLLARS_PER_DOLLAR);
        $fraction = $this->nanodollars % self::NANODOLLARS_PER_DOLLAR;

        return $dollars.'.'.str_pad((string) $fraction, 9, '0', STR_PAD_LEFT);
    }
}
