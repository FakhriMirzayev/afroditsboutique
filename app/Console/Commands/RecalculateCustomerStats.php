<?php

namespace App\Console\Commands;

use App\Services\Crm\CustomerStatsService;
use Illuminate\Console\Command;

class RecalculateCustomerStats extends Command
{
    protected $signature = 'crm:recalculate-customer-stats';

    protected $description = 'Bütün müştərilərin sifariş statistikasını sifarişlərdən yenidən hesablayır.';

    public function handle(CustomerStatsService $stats): int
    {
        $count = $stats->recalculateAll();

        $this->info("Yenidən hesablanan müştəri: {$count}");

        return self::SUCCESS;
    }
}
