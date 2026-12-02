<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Generation\GenerationStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GenerationStatusTest extends TestCase
{
    /**
     * @return array<string, array{GenerationStatus, GenerationStatus, bool}>
     */
    public static function transitions(): array
    {
        $cases = [];
        $allowed = [
            'queued->processing',
            'queued->succeeded',
            'queued->failed',
            'processing->succeeded',
            'processing->failed',
        ];

        foreach (GenerationStatus::cases() as $from) {
            foreach (GenerationStatus::cases() as $to) {
                $name = $from->value.'->'.$to->value;
                $cases[$name] = [$from, $to, in_array($name, $allowed, true)];
            }
        }

        return $cases;
    }

    #[DataProvider('transitions')]
    public function test_only_moves_to_a_higher_rank(GenerationStatus $from, GenerationStatus $to, bool $expected): void
    {
        $this->assertSame($expected, $from->canTransitionTo($to));
    }

    public function test_final_statuses(): void
    {
        $this->assertFalse(GenerationStatus::Queued->isFinal());
        $this->assertFalse(GenerationStatus::Processing->isFinal());
        $this->assertTrue(GenerationStatus::Succeeded->isFinal());
        $this->assertTrue(GenerationStatus::Failed->isFinal());
    }
}
