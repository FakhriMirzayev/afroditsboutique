<?php

namespace App\Console\Commands;

use App\Services\Campaigns\CampaignPlanner;
use Illuminate\Console\Command;

class PlanCampaigns extends Command
{
    protected $signature = 'campaigns:plan';

    protected $description = 'Aktiv kampaniyalar üçün bayramın növbəti tarixinə icra planlayır.';

    public function handle(CampaignPlanner $planner): int
    {
        $this->info('Yeni icra: ' . $planner->planAll());

        return self::SUCCESS;
    }
}
