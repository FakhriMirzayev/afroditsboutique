<?php

namespace App\Console\Commands;

use App\Services\Messaging\Outbox;
use Illuminate\Console\Command;

class DispatchDueMessages extends Command
{
    protected $signature = 'messages:dispatch';

    protected $description = 'Vaxtı çatan WhatsApp mesajlarını dəqiqəlik və 24 saatlıq limit daxilində növbəyə verir.';

    public function handle(Outbox $outbox): int
    {
        $this->info('Növbəyə verildi: ' . $outbox->dispatchDue());

        return self::SUCCESS;
    }
}
