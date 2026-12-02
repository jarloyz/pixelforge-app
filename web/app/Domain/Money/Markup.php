<?php

declare(strict_types=1);

namespace App\Domain\Money;

/**
 * The price charged to the user: provider cost + 25%, rounded up to the nanodollar.
 */
final class Markup
{
    public static function apply(Money $cost): Money
    {
        // cost * 5/4, rounded up: (n * 5 + 3) / 4 with integer division.
        return Money::fromNanodollars(intdiv($cost->nanodollars * 5 + 3, 4));
    }
}
