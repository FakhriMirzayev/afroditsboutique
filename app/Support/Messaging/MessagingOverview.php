<?php

namespace App\Support\Messaging;

use App\Enums\CampaignRunStatus;
use App\Enums\CampaignStatus;
use App\Enums\HolidayDateType;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\CampaignRun;
use App\Models\ReminderRule;
use App\Models\WhatsAppSettings;
use App\Services\Campaigns\OccurrenceCalculator;
use App\Support\Crm\Calendar;
use App\Support\SchedulerHeartbeat;
use Illuminate\Database\QueryException;

/**
 * The WhatsApp state for the "Bu gün" screen: is it connected, what goes
 * out next, and what needs an administrator's attention.
 */
final class MessagingOverview
{
    public function __construct(private readonly OccurrenceCalculator $dates)
    {
    }

    /** @return array<string, mixed>|null null when the admin may not see any of it */
    public function for(Admin $admin): ?array
    {
        $canCampaigns = $admin->can('manage_campaigns');
        $canSettings = $admin->can('manage_settings');
        $canReminders = $admin->can('manage_reminder_rules');

        if (! $canCampaigns && ! $canSettings && ! $canReminders) {
            return null;
        }

        /*
         | An install whose migrations did not finish is missing these
         | tables. The panel then says so instead of showing an error page:
         | everything else on the screen still works.
         */
        try {
            return $this->overview($canCampaigns, $canSettings, $canReminders);
        } catch (QueryException $e) {
            if (! $this->tableMissing($e)) {
                throw $e;
            }

            return [
                'settings' => null,
                'canSettings' => $canSettings,
                'canCampaigns' => $canCampaigns,
                'nextRun' => null,
                'sendingRuns' => collect(),
                'warnings' => [[
                    'text' => 'Verilənlər bazası tam qurulmayıb: WhatsApp və kampaniya cədvəlləri yoxdur. Terminalda layihənin qovluğunda «php artisan migrate --force», sonra «php artisan optimize» işlədin.',
                    'url' => null,
                ]],
            ];
        }
    }

    /** @return array<string, mixed> */
    private function overview(bool $canCampaigns, bool $canSettings, bool $canReminders): array
    {
        $settings = WhatsAppSettings::current();

        return [
            'settings' => $settings,
            'canSettings' => $canSettings,
            'canCampaigns' => $canCampaigns,
            'nextRun' => $canCampaigns
                ? CampaignRun::query()->with('campaign')->where('status', CampaignRunStatus::Scheduled->value)->orderBy('scheduled_at')->first()
                : null,
            'sendingRuns' => $canCampaigns
                ? CampaignRun::query()->with('campaign')->whereIn('status', [CampaignRunStatus::Preparing->value, CampaignRunStatus::Sending->value])->get()
                : collect(),
            'warnings' => $this->warnings($settings, $canCampaigns, $canSettings, $canReminders),
        ];
    }

    /** "Base table or view not found" from any database driver. */
    private function tableMissing(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['42S02', 'HY000'], true)
            && (bool) preg_match('/(no such table|doesn\'t exist|does not exist|not found)/i', $e->getMessage());
    }

    /** @return list<array{text: string, url: ?string}> */
    private function warnings(WhatsAppSettings $settings, bool $campaigns, bool $integration, bool $reminders): array
    {
        $warnings = [];

        if (SchedulerHeartbeat::isStale()) {
            $last = SchedulerHeartbeat::last();
            $warnings[] = [
                'text' => 'Cron işləmir' . ($last ? ' (son dəfə ' . Calendar::dateTime($last) . ')' : '') . ': planlaşdırılmış göndərişlər getmir.',
                'url' => $integration ? route('admin.whatsapp.edit') : null,
            ];
        }

        if ($settings->suspended_at !== null) {
            $warnings[] = [
                'text' => 'WhatsApp göndərişi Meta xətasına görə dayandırılıb: ' . $settings->suspended_reason,
                'url' => $integration ? route('admin.whatsapp.edit') : null,
            ];
        }

        if ($campaigns) {
            CampaignRun::query()
                ->with('campaign')
                ->whereIn('status', [CampaignRunStatus::Paused->value, CampaignRunStatus::NoIntegration->value])
                ->where('deadline_at', '>', now())
                ->orderBy('scheduled_at')
                ->limit(5)
                ->get()
                ->each(function (CampaignRun $run) use (&$warnings) {
                    $warnings[] = [
                        'text' => '«' . ($run->campaign?->name ?? 'Kampaniya') . '»: ' . ($run->status === CampaignRunStatus::NoIntegration
                            ? 'göndəriş vaxtı gəldi, amma WhatsApp qoşulmayıb'
                            : 'dayandırılıb — ' . mb_strtolower((string) $run->pauseReasonLabel())),
                        'url' => $run->campaign ? route('admin.campaigns.show', $run->campaign) : null,
                    ];
                });

            Campaign::query()
                ->with('holiday')
                ->where('status', CampaignStatus::Active->value)
                ->whereHas('holiday', fn ($query) => $query->where('date_type', HolidayDateType::Variable->value))
                ->get()
                ->filter(fn (Campaign $campaign) => $campaign->holiday && $this->dates->next($campaign->holiday) === null)
                ->each(function (Campaign $campaign) use (&$warnings) {
                    $warnings[] = [
                        'text' => '«' . $campaign->holiday->name . '» üçün növbəti tarix daxil edilməyib — «' . $campaign->name . '» işləmir.',
                        'url' => route('admin.holidays.edit', $campaign->holiday),
                    ];
                });
        }

        if ($reminders) {
            $broken = ReminderRule::query()->active()->with('template')->get()
                ->filter(fn (ReminderRule $rule) => ! $rule->template || ! $rule->template->isUsable());

            if ($broken->isNotEmpty()) {
                $warnings[] = [
                    'text' => 'Aktiv xatırlatma qaydasının şablonu istifadəyə yararsızdır (təsdiqlənməyib və ya Meta dayandırıb).',
                    'url' => route('admin.reminders.index'),
                ];
            }
        }

        return $warnings;
    }
}
