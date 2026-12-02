<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\PollStuckGenerations;
use Illuminate\Console\Command;

class PollStuckGenerationsCommand extends Command
{
    protected $signature = 'generations:poll-stuck';

    protected $description = 'Poll the provider (or submit again) for generations stuck in queued or processing';

    public function handle(PollStuckGenerations $poller): int
    {
        $this->info('Stuck generations handled: '.$poller->handle());

        return self::SUCCESS;
    }
}
