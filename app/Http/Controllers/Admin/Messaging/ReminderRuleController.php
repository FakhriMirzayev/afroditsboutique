<?php

namespace App\Http\Controllers\Admin\Messaging;

use App\Enums\TemplatePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Messaging\ReminderRuleRequest;
use App\Models\EventType;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\ReminderRule;
use App\Models\WhatsAppSettings;
use App\Services\AuditLogger;

/**
 * Admin → Xatırlatmalar: when customers are reminded of their special days.
 * A reminder goes only to customers with a reminder consent in force, once
 * per special day per year.
 */
class ReminderRuleController extends Controller
{
    public function index()
    {
        $admin = auth('admin')->user();

        return view('admin.reminders.index', [
            'rules' => ReminderRule::query()->with(['eventType', 'template'])->orderByRaw('event_type_id IS NOT NULL')->orderBy('event_type_id')->get(),
            'messages' => Message::query()
                ->with(['customer', 'customerEvent.eventType'])
                ->whereNotNull('customer_event_id')
                ->latest('id')
                ->limit(30)
                ->get(),
            'settings' => WhatsAppSettings::current(),
            'canSeeContact' => $admin->can('view_customer_contact'),
        ]);
    }

    public function create()
    {
        return $this->form(new ReminderRule(['days_before' => 3, 'send_time' => '10:00', 'is_active' => false]));
    }

    public function store(ReminderRuleRequest $request, AuditLogger $audit)
    {
        $rule = ReminderRule::create($request->ruleAttributes() + [
            'created_by_admin_id' => $request->user('admin')->getKey(),
            'updated_by_admin_id' => $request->user('admin')->getKey(),
        ]);

        $audit->record('reminder_rule.created', $rule, metadata: $this->describe($rule));

        return redirect()->route('admin.reminders.index')->with('status', 'Xatırlatma qaydası əlavə edildi' . ($rule->is_active ? ' və aktivdir.' : ' (söndürülüb).'));
    }

    public function edit(ReminderRule $rule)
    {
        return $this->form($rule);
    }

    public function update(ReminderRuleRequest $request, ReminderRule $rule, AuditLogger $audit)
    {
        $rule->fill($request->ruleAttributes());

        if (! $rule->isDirty()) {
            return redirect()->route('admin.reminders.index')->with('status', 'Dəyişiklik edilmədi.');
        }

        $rule->updated_by_admin_id = $request->user('admin')->getKey();
        $rule->save();

        $audit->record('reminder_rule.updated', $rule, AuditLogger::changesOf($rule, ['event_type_id', 'days_before', 'send_time', 'message_template_id', 'is_active']), $this->describe($rule));

        return redirect()->route('admin.reminders.index')->with('status', 'Xatırlatma qaydası yeniləndi.');
    }

    public function destroy(ReminderRule $rule, AuditLogger $audit)
    {
        $rule->delete();

        $audit->record('reminder_rule.deleted', $rule, metadata: $this->describe($rule));

        return redirect()->route('admin.reminders.index')->with('status', 'Xatırlatma qaydası silindi. Növbədəki xatırlatmalar başqa qayda yoxdursa göndərilməyəcək.');
    }

    private function form(ReminderRule $rule)
    {
        return view('admin.reminders.form', [
            'rule' => $rule,
            'eventTypes' => EventType::query()->ordered()->get(),
            'templates' => MessageTemplate::query()->forPurpose(TemplatePurpose::Reminder)->orderBy('name')->get(),
        ]);
    }

    /** @return array<string, mixed> */
    private function describe(ReminderRule $rule): array
    {
        return [
            'event_type_id' => $rule->event_type_id,
            'days_before' => $rule->days_before,
            'send_time' => $rule->send_time,
            'template_id' => $rule->message_template_id,
            'active' => $rule->is_active,
        ];
    }
}
