<?php

namespace App\Services\Messaging;

use App\Enums\VariableSource;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Support\BusinessClock;
use App\Support\Crm\Calendar;
use App\Support\Crm\EventOccurrence;
use Carbon\CarbonInterface;

/**
 * Finds the value of every template variable for one message, from the CRM
 * (customer, special day) or the campaign. A value that is empty falls back
 * to the template's fallback text; if there is none, the variable is
 * reported missing and the message is not sent - nothing is made up.
 */
final class TemplateValues
{
    /**
     * @param array<string, mixed> $snapshot MessageTemplate::snapshot()
     * @param array{customer?: ?Customer, campaign?: ?Campaign, holiday_date?: ?CarbonInterface, event?: ?CustomerEvent, occurrence?: ?CarbonInterface, send_at?: ?CarbonInterface, examples?: bool} $context
     * @return array{values: array<int, string>, url_suffix: ?string, missing: list<string>}
     */
    public function resolve(array $snapshot, array $context): array
    {
        $examples = (bool) ($context['examples'] ?? false);
        $values = [];
        $missing = [];

        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', (string) ($snapshot['body'] ?? ''), $matches);
        $numbers = array_values(array_unique(array_map('intval', $matches[1] ?? [])));
        sort($numbers);

        foreach ($numbers as $number) {
            $definition = ($snapshot['variables'] ?? [])[(string) $number] ?? [];
            $source = VariableSource::tryFrom((string) ($definition['source'] ?? ''));
            $example = isset($definition['example']) ? trim((string) $definition['example']) : '';
            $fallback = isset($definition['fallback']) ? trim((string) $definition['fallback']) : '';

            $value = $source ? $this->value($source, $number, $context) : null;

            if (($value === null || $value === '') && $examples) {
                $value = $example;
            }

            if ($value === null || trim($value) === '') {
                $value = $fallback;
            }

            if (trim((string) $value) === '') {
                $missing[] = '{{' . $number . '}}';

                continue;
            }

            $values[$number] = TemplateRenderer::clean((string) $value);
        }

        $urlSuffix = null;

        foreach (($snapshot['buttons'] ?? []) as $button) {
            if (($button['type'] ?? null) !== 'url' || ! str_contains((string) ($button['url'] ?? ''), '{{1}}')) {
                continue;
            }

            $base = strstr((string) $button['url'], '{{1}}', true);
            $link = $examples && empty($context['campaign'])
                ? (string) ($button['example'] ?? '')
                : (string) (($context['campaign'] ?? null)?->link() ?? '');

            $urlSuffix = $base !== '' && str_starts_with($link, $base) && strlen($link) > strlen($base)
                ? substr($link, strlen($base))
                : null;

            if ($urlSuffix === null) {
                $missing[] = 'URL';
            }
        }

        return ['values' => $values, 'url_suffix' => $urlSuffix, 'missing' => $missing];
    }

    /** @param array<string, mixed> $context */
    private function value(VariableSource $source, int $number, array $context): ?string
    {
        $customer = $context['customer'] ?? null;
        $campaign = $context['campaign'] ?? null;
        $event = $context['event'] ?? null;

        return match ($source) {
            VariableSource::CustomerName => $customer instanceof Customer ? $this->firstName($customer) : null,
            VariableSource::ShopName => (string) config('shop.name'),
            VariableSource::HolidayName => $campaign instanceof Campaign ? $campaign->holiday?->name : null,
            VariableSource::HolidayDate => $this->dayMonth($context['holiday_date'] ?? null),
            VariableSource::CampaignText => $campaign instanceof Campaign ? $campaign->variableValue($number) : null,
            VariableSource::CampaignLink => $campaign instanceof Campaign ? $campaign->link() : null,
            VariableSource::RecipientName => $event instanceof CustomerEvent ? $event->recipient_name : null,
            VariableSource::EventName => $event instanceof CustomerEvent ? $event->eventType?->name : null,
            VariableSource::EventDate => $this->dayMonth($context['occurrence'] ?? null),
            VariableSource::DaysLeft => $this->daysLeft($context['occurrence'] ?? null, $context['send_at'] ?? null),
        };
    }

    private function firstName(Customer $customer): ?string
    {
        if (filled($customer->first_name)) {
            return (string) $customer->first_name;
        }

        $first = strtok(trim((string) $customer->full_name), ' ');

        return $first === false ? null : $first;
    }

    private function dayMonth(?CarbonInterface $date): ?string
    {
        return $date ? Calendar::dayMonth((int) $date->format('j'), (int) $date->format('n')) : null;
    }

    /** Counted from the day the message goes out, not the day it was queued. */
    private function daysLeft(?CarbonInterface $date, ?CarbonInterface $sendAt): ?string
    {
        if (! $date) {
            return null;
        }

        $from = $sendAt ? $sendAt->copy()->setTimezone(BusinessClock::timezone()) : BusinessClock::today();
        $days = EventOccurrence::daysUntil($date, $from);

        return match (true) {
            $days <= 0 => 'bu gün',
            $days === 1 => 'sabah',
            default => $days . ' gün sonra',
        };
    }
}
