<?php

namespace App\Services\Messaging;

use App\Enums\TemplateHeader;
use App\Jobs\SendMessage;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppSettings;
use App\Services\AuditLogger;
use App\Support\BusinessClock;
use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A test message: only to a number listed as a test number on the
 * integration page, marked is_test and left out of every statistic. It is
 * sent right away (not through the per-minute dispatcher).
 */
final class TestMessage
{
    public function __construct(
        private readonly Outbox $outbox,
        private readonly Gateway $gateway,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @throws RuntimeException with a message for the admin */
    public function send(MessageTemplate $template, PhoneNumber $to, Admin $admin, ?Campaign $campaign = null): Message
    {
        $settings = WhatsAppSettings::current();

        if (! $settings->isReady()) {
            throw new RuntimeException('WhatsApp inteqrasiyası aktiv deyil — test mesajı göndərilmədi.');
        }

        if (! $settings->isTestNumber($to)) {
            throw new RuntimeException('Bu nömrə test nömrələri siyahısında deyil.');
        }

        if (! $template->isUsable()) {
            throw new RuntimeException('Şablon Meta tərəfindən təsdiqlənməyib.');
        }

        $mediaId = null;

        if ($template->header_type === TemplateHeader::Image) {
            $path = $campaign?->image_path ?: $template->header_example_path;

            if (! $path || ! Storage::disk('public')->exists($path)) {
                throw new RuntimeException('Şəkil başlığı üçün şəkil yoxdur.');
            }

            $upload = $this->gateway->uploadMedia(Storage::disk('public')->path($path), Storage::disk('public')->mimeType($path) ?: 'image/jpeg');

            if (! $upload->ok()) {
                throw new RuntimeException('Şəkil WhatsApp-a yüklənmədi: ' . $upload->error);
            }

            $mediaId = $upload->id;
        }

        $holidayDate = $campaign?->holiday?->nextDate();

        $built = $this->outbox->build($template->snapshot(), [
            'campaign' => $campaign,
            'holiday_date' => $holidayDate ?? BusinessClock::today(),
            'occurrence' => BusinessClock::today()->addDays(3),
            'examples' => true,
            'media_id' => $mediaId,
        ], $to, [
            'customer_id' => null,
            'purpose' => $template->purpose->consent(),
            'idempotency_key' => 'test:' . Str::uuid()->toString(),
            'is_test' => true,
            'created_by_admin_id' => $admin->getKey(),
        ]);

        if ($built['missing'] !== []) {
            throw new RuntimeException('Bu dəyişənlərin dəyəri yoxdur: ' . implode(', ', $built['missing']) . '.');
        }

        $message = $this->outbox->queue($built['attributes'] + ['dispatched_at' => now()]);

        $this->audit->record('message.test_sent', $message, metadata: [
            'template' => $template->name,
            'campaign_id' => $campaign?->getKey(),
            'to' => $to->masked(),
        ]);

        SendMessage::dispatch($message->getKey());

        return $message->refresh();
    }
}
