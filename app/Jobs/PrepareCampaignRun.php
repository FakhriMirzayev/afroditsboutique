<?php

namespace App\Jobs;

use App\Services\Campaigns\RunPreparer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Turns a run's audience into message rows, in chunks. A large audience is
 * prepared over several short jobs (each continues after the last customer
 * of the previous one), so no single job runs long on shared hosting.
 */
class PrepareCampaignRun implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    public function __construct(
        public readonly int $runId,
        public readonly int $afterCustomerId = 0,
    ) {
    }

    public function handle(RunPreparer $preparer): void
    {
        $preparer->prepare($this->runId, $this->afterCustomerId);
    }
}
