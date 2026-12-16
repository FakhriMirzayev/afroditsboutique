<?php

namespace App\Console\Commands;

use App\Models\CustomerEvent;
use App\Support\BusinessClock;
use Illuminate\Console\Command;

/**
 * Moves every event whose next occurrence has passed on to its next date
 * (or clears it for a one-off event). Runs daily just after midnight, Baku time.
 */
class RefreshEventOccurrences extends Command
{
    protected $signature = 'crm:refresh-event-occurrences';

    protected $description = 'Keçmiş tarixi olan xüsusi günlərin növbəti tarixini yeniləyir.';

    public function handle(): int
    {
        $today = BusinessClock::today()->format('Y-m-d');
        $updated = 0;

        CustomerEvent::query()
            ->whereNotNull('next_occurrence_on')
            ->where('next_occurrence_on', '<', $today)
            ->chunkById(500, function ($events) use (&$updated) {
                foreach ($events as $event) {
                    $event->refreshNextOccurrence();

                    if ($event->isDirty('next_occurrence_on')) {
                        $event->saveQuietly();
                        $updated++;
                    }
                }
            });

        $this->info("Yenilənən event: {$updated}");

        return self::SUCCESS;
    }
}
