<?php

namespace App\Services\Campaigns;

use App\Enums\AudienceType;
use App\Enums\TemplateHeader;
use App\Enums\TemplatePurpose;
use App\Enums\VariableSource;
use App\Models\Campaign;
use App\Models\WhatsAppSettings;

/**
 * What stops a campaign from being activated (blockers) and what the admin
 * should know before it sends (warnings). Shown on the campaign page.
 */
final class CampaignReadiness
{
    public function __construct(
        private readonly AudienceBuilder $audience,
        private readonly OccurrenceCalculator $dates,
    ) {
    }

    /** @return list<string> */
    public function blockers(Campaign $campaign): array
    {
        $problems = [];
        $holiday = $campaign->holiday;
        $template = $campaign->template;

        if (! $holiday) {
            $problems[] = 'Bayram seçilməyib.';
        } elseif (! $holiday->is_active) {
            $problems[] = '«' . $holiday->name . '» bayramı deaktivdir — «Bayramlar» bölməsində aktivləşdirin.';
        }

        if (! $template) {
            $problems[] = 'Şablon seçilməyib.';
        } else {
            if ($template->purpose !== TemplatePurpose::Campaign) {
                $problems[] = 'Seçilmiş şablon kampaniya üçün deyil.';
            }

            if (! $template->isUsable()) {
                $problems[] = 'Şablon Meta tərəfindən təsdiqlənməyib (status: ' . $template->status->label() . ').';
            }

            if (! $template->hasAllSources()) {
                $problems[] = 'Şablonun dəyişənlərinin mənbəyi təyin edilməyib («Şablonlar» bölməsində).';
            }

            foreach ($template->variableNumbers() as $number) {
                $source = $template->variableSource($number);

                if ($source === VariableSource::CampaignText && $campaign->variableValue($number) === null && $template->variable($number)['fallback'] === null) {
                    $problems[] = '{{' . $number . '}} üçün kampaniya mətni yazılmayıb.';
                }

                if ($source === VariableSource::CampaignLink && $campaign->link() === null) {
                    $problems[] = '{{' . $number . '}} üçün link lazımdır: məhsul seçin və ya ünvan yazın.';
                }
            }

            if ($template->hasDynamicUrl()) {
                $base = (string) strstr((string) $template->urlButton()['url'], '{{1}}', true);
                $link = $campaign->link();

                if ($link === null) {
                    $problems[] = 'Şablonun «' . $template->urlButton()['text'] . '» düyməsi üçün link lazımdır: məhsul seçin və ya ünvan yazın.';
                } elseif (! str_starts_with($link, $base) || strlen($link) <= strlen($base)) {
                    $problems[] = 'Link şablonun düyməsindəki ünvanla başlamalıdır: ' . $base . '…';
                }
            }

            if ($template->header_type === TemplateHeader::Image && ! $campaign->image_path) {
                $problems[] = 'Şablonda şəkil başlığı var — kampaniyanın şəklini yükləyin.';
            }
        }

        if ($campaign->audience_type === AudienceType::OrderedBetween && (! $campaign->filter('from') || ! $campaign->filter('to'))) {
            $problems[] = 'Sifariş tarix aralığını seçin.';
        }

        if ($campaign->audience_type === AudienceType::Selected && $campaign->selectedCustomers()->count() === 0) {
            $problems[] = 'Auditoriyaya hələ müştəri seçilməyib.';
        }

        return $problems;
    }

    /** @return list<string> */
    public function warnings(Campaign $campaign, ?int $eligible = null): array
    {
        $warnings = [];
        $settings = WhatsAppSettings::current();

        if (! $settings->isReady()) {
            $warnings[] = 'WhatsApp inteqrasiyası aktiv deyil — kampaniya planlanır, amma mesaj göndərilmir və heç biri göndərilmiş kimi yazılmır.';
        }

        if ($campaign->holiday && ! $campaign->holiday->isFixed() && $this->dates->next($campaign->holiday) === null) {
            $warnings[] = '«' . $campaign->holiday->name . '» üçün növbəti tarix daxil edilməyib — tarix yazılmayana qədər kampaniya işləmir.';
        }

        $eligible ??= $this->audience->count($campaign);

        if ($eligible === 0) {
            $warnings[] = 'Hazırda bu auditoriyada kampaniya razılığı olan müştəri yoxdur.';
        } elseif ((int) $settings->daily_limit > 0 && $eligible > (int) $settings->daily_limit) {
            $warnings[] = sprintf(
                'Uyğun müştəri sayı (%d) WhatsApp-ın 24 saatlıq limitindən (%d) çoxdur: limit dolanda qalan mesajlar növbəti günə qalır və bayram bitəndə «vaxtı keçib» olur. Göndərişi bir neçə günə bölmək üçün «neçə gün əvvəl» sahəsini artırın və ya auditoriyanı kiçildin.',
                $eligible,
                (int) $settings->daily_limit,
            );
        }

        return $warnings;
    }
}
