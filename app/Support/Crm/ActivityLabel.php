<?php

namespace App\Support\Crm;

use App\Enums\AuditActorType;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Models\AuditLog;
use Illuminate\Support\Collection;

/** Plain-language lines for the activity list on the Customer 360 page. */
final class ActivityLabel
{
    private const STATUS = [
        'pending' => 'Gözləyir',
        'confirmed' => 'Təsdiqlənib',
        'preparing' => 'Hazırlanır',
        'delivering' => 'Çatdırılır',
        'completed' => 'Tamamlandı',
        'cancelled' => 'Ləğv edildi',
    ];

    private const FIELDS = [
        'full_name' => 'ad',
        'phone_e164' => 'telefon',
        'whatsapp_e164' => 'WhatsApp nömrəsi',
        'email' => 'email',
        'address' => 'ünvan',
        'preferred_channel' => 'əlaqə kanalı',
        'status' => 'status',
    ];

    public static function describe(AuditLog $log): string
    {
        $meta = $log->metadata ?? [];
        $changes = $log->changes ?? [];
        $order = $log->subject_type === 'order' && $log->subject_id ? '№ ' . $log->subject_id : null;

        return match ($log->action) {
            'customer.created' => ($meta['source'] ?? null) === 'admin'
                ? 'Müştəri admin paneldən əlavə edildi'
                : 'İlk sifarişlə müştəri profili yarandı',
            'customer.updated' => 'Dəyişdirildi: ' . self::fieldList(array_keys($changes)),
            'customer.order_name_differs' => sprintf(
                'Sifariş %s başqa adla verildi: «%s»',
                $order ?? '',
                (string) ($meta['order_name'] ?? '')
            ),
            'order.placed' => sprintf('Sifariş %s verildi', $order ?? ''),
            'order.deleted' => sprintf('Sifariş № %s silindi', (string) ($meta['order_id'] ?? '')),
            'order.status_changed' => sprintf(
                'Sifariş %s: %s → %s',
                $order ?? '',
                self::STATUS[$changes['status']['from'] ?? ''] ?? '—',
                self::STATUS[$changes['status']['to'] ?? ''] ?? '—'
            ),
            'event.created' => 'Xüsusi gün əlavə edildi' . (($meta['source'] ?? null) === 'checkout' ? ' (sifariş formundan)' : ''),
            'event.updated' => 'Xüsusi gün dəyişdirildi',
            'event.archived' => 'Xüsusi gün arxivə göndərildi' . (! empty($meta['reason']) ? ': ' . $meta['reason'] : ''),
            'event.restored' => 'Xüsusi gün arxivdən qaytarıldı',
            'event.verified' => 'Xüsusi günün tarixi təsdiqləndi',
            'consent.granted' => self::consent($meta, 'razılıq verildi'),
            'consent.revoked' => self::consent($meta, 'razılıq geri götürüldü'),
            'note.created' => 'Qeyd əlavə edildi',
            'note.deleted' => 'Qeyd silindi',
            default => $log->action,
        };
    }

    /** "Aysel (admin)", "Müştəri", "Sistem". */
    public static function actor(AuditLog $log, Collection $adminNames): string
    {
        return match ($log->actor_type) {
            AuditActorType::Admin => (string) ($adminNames[$log->actor_id] ?? 'Admin'),
            AuditActorType::Customer => 'Müştəri',
            AuditActorType::Provider => 'WhatsApp',
            default => 'Sistem',
        };
    }

    /** @param array<string, mixed> $meta */
    private static function consent(array $meta, string $what): string
    {
        $purpose = ConsentPurpose::tryFrom((string) ($meta['purpose'] ?? ''));
        $source = ConsentSource::tryFrom((string) ($meta['source'] ?? ''));

        return ($purpose?->label() ?? 'Razılıq') . ': ' . $what . ($source ? ' — ' . mb_strtolower($source->label()) : '');
    }

    /** @param list<string> $keys */
    private static function fieldList(array $keys): string
    {
        $names = array_map(fn ($key) => self::FIELDS[$key] ?? $key, $keys);

        return $names === [] ? '—' : implode(', ', $names);
    }
}
