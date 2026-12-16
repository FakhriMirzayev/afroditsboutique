<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentStatus;
use App\Enums\CustomerStatus;
use App\Http\Controllers\Controller;
use App\Models\CustomerConsent;
use App\Models\CustomerEvent;
use App\Models\Message;
use App\Models\WhatsAppSettings;
use App\Services\Reminders\ReminderPlanner;
use Illuminate\Http\Request;

/** Special days coming up across all customers. */
class UpcomingEventsController extends Controller
{
    public const RANGES = [7 => '7 gün', 30 => '30 gün', 90 => '90 gün'];

    public function index(Request $request, ReminderPlanner $planner)
    {
        $days = (int) $request->query('days', 30);
        $days = array_key_exists($days, self::RANGES) ? $days : 30;

        $events = CustomerEvent::query()
            ->upcomingWithin($days)
            ->whereHas('customer', fn ($query) => $query->where('status', '!=', CustomerStatus::Anonymized->value))
            ->with(['customer', 'eventType'])
            ->orderBy('next_occurrence_on')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        // Customers on this page who agreed to WhatsApp reminders.
        $withReminderConsent = CustomerConsent::query()
            ->whereIn('customer_id', $events->getCollection()->pluck('customer_id')->unique())
            ->where('purpose', ConsentPurpose::EventReminders->value)
            ->where('channel', Channel::WhatsApp->value)
            ->where('status', ConsentStatus::Granted->value)
            ->pluck('customer_id')
            ->flip();

        return view('admin.crm.events.index', [
            'events' => $events,
            'days' => $days,
            'ranges' => self::RANGES,
            'withReminderConsent' => $withReminderConsent,
            'reminders' => $this->reminderStates($events->getCollection(), $withReminderConsent, $planner),
        ]);
    }

    /**
     * The WhatsApp reminder of each event's next date: its real message
     * status if one exists, otherwise when it is planned (or why not).
     *
     * @return array<int, array{label: string, tone: string, at: mixed}|null>
     */
    private function reminderStates($events, $withReminderConsent, ReminderPlanner $planner): array
    {
        $rules = $planner->usableRules();
        $ready = WhatsAppSettings::current()->isReady();
        $keys = [];

        foreach ($events as $event) {
            if ($occurrence = $event->nextOccurrence()) {
                $keys[$event->getKey()] = ReminderPlanner::key($event, $occurrence);
            }
        }

        $messages = Message::query()->whereIn('idempotency_key', array_values($keys))->get()->keyBy('idempotency_key');
        $states = [];

        foreach ($events as $event) {
            $message = isset($keys[$event->getKey()]) ? $messages->get($keys[$event->getKey()]) : null;
            $rule = $planner->ruleFor($event, $rules);

            $states[$event->getKey()] = match (true) {
                $message !== null => ['label' => $message->status->label(), 'tone' => $message->status->tone(), 'at' => $message->sent_at ?? $message->next_attempt_at],
                ! $event->reminder_enabled || ! isset($withReminderConsent[$event->customer_id]) => null,
                $rule === null => ['label' => 'qayda yoxdur', 'tone' => 'off', 'at' => null],
                ! $ready => ['label' => 'WhatsApp qoşulmayıb', 'tone' => 'off', 'at' => null],
                default => ['label' => 'planlanıb', 'tone' => 'info', 'at' => $planner->sendMoment($event, $rule)],
            };
        }

        return $states;
    }
}
