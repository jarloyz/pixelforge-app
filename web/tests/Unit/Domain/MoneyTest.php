<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Money\Markup;
use App\Domain\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_prints_nine_decimals(): void
    {
        $this->assertSame('0.000000000', Money::zero()->toDecimalString());
        $this->assertSame('0.000000002', Money::fromNanodollars(2)->toDecimalString());
        $this->assertSame('0.373875000', Money::fromNanodollars(373875000)->toDecimalString());
        $this->assertSame('12.000000001', Money::fromNanodollars(12000000001)->toDecimalString());
    }

    public function test_plus_and_times_use_integers(): void
    {
        $sum = Money::fromNanodollars(7)->plus(Money::fromNanodollars(5));
        $this->assertSame(12, $sum->nanodollars);
        $this->assertSame(36, $sum->times(3)->nanodollars);
        $this->assertSame(0, $sum->times(0)->nanodollars);
        $this->assertTrue($sum->equals(Money::fromNanodollars(12)));
        $this->assertFalse($sum->equals(Money::fromNanodollars(13)));
    }

    public function test_negative_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromNanodollars(-1);
    }

    public function test_negative_count_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromNanodollars(1)->times(-1);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function markupCases(): array
    {
        return [
            'zero' => [0, 0],
            'one rounds up to two' => [1, 2],
            'three' => [3, 4],
            'four is exact' => [4, 5],
            'docs maximum' => [373875000, 467343750],
            'docs succeeded example' => [305510000, 381887500],
        ];
    }

    #[DataProvider('markupCases')]
    public function test_markup_rounds_up_to_the_nanodollar(int $cost, int $price): void
    {
        $this->assertSame($price, Markup::apply(Money::fromNanodollars($cost))->nanodollars);
    }
}
