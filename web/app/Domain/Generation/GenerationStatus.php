<?php

declare(strict_types=1);

namespace App\Domain\Generation;

/**
 * Lifecycle of a generation. A status only moves to a higher rank;
 * succeeded and failed share the top rank and are final.
 */
enum GenerationStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Processing => 1,
            self::Succeeded, self::Failed => 2,
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    public function canTransitionTo(self $next): bool
    {
        return $next->rank() > $this->rank();
    }
}
