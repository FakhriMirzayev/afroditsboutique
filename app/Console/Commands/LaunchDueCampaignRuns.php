<?php

namespace App\Console\Commands;

use App\Services\Campaigns\RunLauncher;
use Illuminate\Console\Command;

class LaunchDueCampaignRuns extends Command
{
    protected $signature = 'campaigns:launch-due';

    protected $description = 'Vaxtı çatan kampaniya icralarını başladır, bayramı keçənləri bağlayır.';

    public function handle(RunLauncher $launcher): int
    {
        $result = $launcher->launchDue();

        $this->info(sprintf('Başladı: %d · inteqrasiya yoxdur: %d · vaxtı keçib: %d', $result['launched'], $result['no_integration'], $result['expired']));

        return self::SUCCESS;
    }
}
