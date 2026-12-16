<?php

namespace App\Console\Commands;

use App\Services\Reminders\ReminderPlanner;
use Illuminate\Console\Command;

class PlanReminders extends Command
{
    protected $signature = 'reminders:plan';

    protected $description = 'Yaxın 24 saatda vaxtı çatan xüsusi gün xatırlatmalarını növbəyə qoyur.';

    public function handle(ReminderPlanner $planner): int
    {
        $result = $planner->plan();

        $this->info(sprintf('Növbəyə qoyuldu: %d · ötürüldü: %d', $result['queued'], $result['skipped']));

        return self::SUCCESS;
    }
}
