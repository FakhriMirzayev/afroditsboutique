<?php

namespace App\Console\Commands;

use App\Models\WhatsAppSettings;
use App\Services\Messaging\ConnectionCheck;
use Illuminate\Console\Command;

class CheckWhatsApp extends Command
{
    protected $signature = 'whatsapp:check';

    protected $description = 'WhatsApp Cloud API bağlantısını yoxlayır (telefon nömrəsi və biznes hesabı Meta-dan oxunur).';

    public function handle(ConnectionCheck $check): int
    {
        $result = $check->run(WhatsAppSettings::current());

        $result['ok'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
