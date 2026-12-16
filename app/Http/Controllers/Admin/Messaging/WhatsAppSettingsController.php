<?php

namespace App\Http\Controllers\Admin\Messaging;

use App\Enums\MessageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Messaging\TestMessageRequest;
use App\Http\Requests\Admin\Messaging\WhatsAppSettingsRequest;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppSettings;
use App\Services\AuditLogger;
use App\Services\Messaging\ConnectionCheck;
use App\Services\Messaging\Outbox;
use App\Services\Messaging\TestMessage;
use App\Support\SchedulerHeartbeat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Admin → WhatsApp → İnteqrasiya (owner and administrator only).
 *
 * The token, App Secret and verify token are never sent to the browser: the
 * form shows their last four characters and an empty field for a new value.
 */
class WhatsAppSettingsController extends Controller
{
    private const PLAIN_FIELDS = ['phone_number_id', 'waba_id', 'app_id', 'api_version', 'rate_per_minute', 'daily_limit', 'marketing_gap_days'];

    // Changing these means the connection has to be checked again.
    private const CONNECTION_FIELDS = ['phone_number_id', 'waba_id', 'api_version', 'access_token', 'app_secret'];

    public function edit(Outbox $outbox)
    {
        $settings = WhatsAppSettings::current();

        return view('admin.whatsapp.settings', [
            'settings' => $settings,
            'webhookUrl' => url('/api/webhooks/whatsapp'),
            'heartbeat' => SchedulerHeartbeat::last(),
            'heartbeatStale' => SchedulerHeartbeat::isStale(),
            'queued' => Message::query()->where('status', MessageStatus::Queued->value)->count(),
            'failedJobs' => DB::table('failed_jobs')->count(),
            'sentToday' => $outbox->recipientsInLast24Hours(),
            'tests' => Message::query()->with('template')->where('is_test', true)->latest('id')->limit(10)->get(),
            'templates' => MessageTemplate::query()->usable()->orderBy('name')->get(),
            'newVerifyToken' => session('new_verify_token'),
        ]);
    }

    public function update(WhatsAppSettingsRequest $request, AuditLogger $audit)
    {
        $settings = WhatsAppSettings::current();
        $changes = [];

        foreach (self::PLAIN_FIELDS as $field) {
            $value = $request->input($field);
            $value = is_string($value) ? trim($value) : $value;
            $value = $value === '' ? null : $value;

            if (in_array($field, ['rate_per_minute', 'daily_limit', 'marketing_gap_days'], true)) {
                $value = (int) $value;
            }

            if ((string) $settings->getAttribute($field) !== (string) $value) {
                $changes[$field] = ['from' => $settings->getAttribute($field), 'to' => $value];
                $settings->setAttribute($field, $value);
            }
        }

        foreach (['access_token', 'app_secret'] as $secret) {
            $value = trim((string) $request->input($secret));

            if ($value !== '' && $value !== $settings->secret($secret)) {
                $settings->setAttribute($secret, $value);
                // Never the value itself.
                $changes[$secret] = ['from' => null, 'to' => 'dəyişdirildi'];
            }
        }

        $tests = $request->testNumbers();
        $currentTests = array_map(fn ($number) => $number->e164(), $settings->testNumbers());

        if ($tests !== $currentTests) {
            $changes['test_numbers'] = ['from' => count($currentTests), 'to' => count($tests)];
            $settings->setAttribute('test_numbers', $tests);
        }

        if ($changes === []) {
            return redirect()->route('admin.whatsapp.edit')->with('status', 'Dəyişiklik edilmədi.');
        }

        if (array_intersect(array_keys($changes), self::CONNECTION_FIELDS) !== []) {
            $settings->last_check_ok = null;
            $settings->last_check_error = null;
        }

        $settings->updated_by_admin_id = $request->user('admin')->getKey();
        $settings->save();

        $audit->record('whatsapp.settings_updated', $settings, changes: $changes);

        $message = $settings->last_check_ok === null && $settings->hasCredentials()
            ? 'Yadda saxlanıldı. İndi «Bağlantını yoxla» düyməsini basın.'
            : 'Yadda saxlanıldı.';

        return redirect()->route('admin.whatsapp.edit')->with('status', $message);
    }

    public function check(ConnectionCheck $check)
    {
        $result = $check->run(WhatsAppSettings::current());

        return redirect()->route('admin.whatsapp.edit')->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    /** Switches sending on or off. On needs a successful connection check. */
    public function toggle(Request $request, AuditLogger $audit)
    {
        $settings = WhatsAppSettings::current();
        $enable = $request->boolean('enable');

        if ($enable && (! $settings->hasCredentials() || $settings->last_check_ok !== true)) {
            return redirect()->route('admin.whatsapp.edit')->with('error', 'Göndərişi aktiv etmək üçün əvvəlcə məlumatları yazın və «Bağlantını yoxla» uğurlu olsun.');
        }

        if (! $settings->exists || $settings->is_enabled === $enable) {
            return redirect()->route('admin.whatsapp.edit');
        }

        $settings->forceFill(['is_enabled' => $enable, 'updated_by_admin_id' => $request->user('admin')->getKey()])->save();

        $audit->record($enable ? 'whatsapp.enabled' : 'whatsapp.disabled', $settings);

        return redirect()->route('admin.whatsapp.edit')->with('status', $enable
            ? 'Göndəriş aktivdir. Mesajlar cron vasitəsilə növbə ilə göndəriləcək.'
            : 'Göndəriş söndürüldü. Növbədəki mesajlar gözləyir, heç biri göndərilmir.');
    }

    /** A new webhook verify token, shown once for pasting into Meta. */
    public function verifyToken(Request $request, AuditLogger $audit)
    {
        $settings = WhatsAppSettings::current();
        $token = Str::random(40);

        $settings->forceFill(['verify_token' => $token, 'updated_by_admin_id' => $request->user('admin')->getKey()])->save();

        $audit->record('whatsapp.verify_token_generated', $settings);

        return redirect()->route('admin.whatsapp.edit')
            ->with('status', 'Yeni verify token yaradıldı. Onu indi Meta tətbiqinin webhook ayarına köçürün — sonra yalnız son 4 simvolu görünəcək.')
            ->with('new_verify_token', $token);
    }

    public function test(TestMessageRequest $request, TestMessage $tests)
    {
        try {
            $message = $tests->send(
                MessageTemplate::query()->findOrFail((int) $request->input('template_id')),
                $request->number(),
                $request->user('admin'),
            );
        } catch (RuntimeException $e) {
            return redirect()->route('admin.whatsapp.edit')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.whatsapp.edit')->with(
            $message->status === MessageStatus::Failed ? 'error' : 'status',
            'Test mesajı: ' . $message->status->label() . ($message->problem() ? ' — ' . $message->problem() : '') . '.'
        );
    }

    /** Removes the credentials and switches sending off. */
    public function disconnect(Request $request, AuditLogger $audit)
    {
        $settings = WhatsAppSettings::current();

        if (! $settings->exists) {
            return redirect()->route('admin.whatsapp.edit');
        }

        $settings->forceFill([
            'is_enabled' => false,
            'phone_number_id' => null,
            'waba_id' => null,
            'app_id' => null,
            'access_token' => null,
            'app_secret' => null,
            'verify_token' => null,
            'display_phone_number' => null,
            'verified_name' => null,
            'quality_rating' => null,
            'last_checked_at' => null,
            'last_check_ok' => null,
            'last_check_error' => null,
            'suspended_at' => null,
            'suspended_reason' => null,
            'updated_by_admin_id' => $request->user('admin')->getKey(),
        ])->save();

        $audit->record('whatsapp.disconnected', $settings);

        return redirect()->route('admin.whatsapp.edit')->with('status', 'İnteqrasiya ayrıldı: məlumatlar silindi, göndəriş söndürüldü.');
    }
}
