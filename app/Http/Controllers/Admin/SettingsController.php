<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\AuditLogger;

/** Admin → Parametrlər: contact details and delivery terms shown on the storefront. */
class SettingsController extends Controller
{
    /** Form field => settings key. */
    private const FIELDS = [
        'phone' => 'phone',
        'whatsapp' => 'whatsapp',
        'instagram' => 'instagram',
        'address' => 'address',
        'working_hours' => 'working_hours',
        'announcement' => 'announcement',
        'delivery_fee' => 'delivery.fee',
        'delivery_free_threshold' => 'delivery.free_threshold',
        'delivery_time_slots' => 'delivery.time_slots',
        'delivery_note' => 'delivery.note',
        'first_order_enabled' => 'first_order.enabled',
        'first_order_percent' => 'first_order.percent',
        'first_order_min_total' => 'first_order.min_total',
    ];

    public function edit()
    {
        $values = [];

        foreach (self::FIELDS as $field => $key) {
            $value = Setting::get($key);
            $values[$field] = match ($field) {
                'delivery_time_slots' => implode("\n", is_array($value) ? $value : []),
                'first_order_enabled' => (bool) $value,
                default => $value,
            };
        }

        $lastChange = Setting::query()->with('updatedBy')->latest('updated_at')->first();

        return view('admin.settings.edit', compact('values', 'lastChange'));
    }

    public function update(UpdateSettingsRequest $request, AuditLogger $audit)
    {
        $admin = $request->user('admin');
        $changes = [];

        foreach (self::FIELDS as $field => $key) {
            $old = Setting::get($key);
            $new = $request->settingValue($field);

            if ($this->normalise($old) === $this->normalise($new)) {
                continue;
            }

            Setting::put($key, $new, $admin);
            $changes[$key] = ['from' => $old, 'to' => $new];
        }

        if ($changes === []) {
            return redirect()->route('admin.settings.edit')->with('status', 'Dəyişiklik edilmədi.');
        }

        $audit->record('settings.updated', changes: $changes);

        return redirect()->route('admin.settings.edit')->with('status', 'Parametrlər yadda saxlanıldı. Saytda dərhal görünür.');
    }

    private function normalise(mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        return is_numeric($value) ? (string) (float) $value : json_encode($value);
    }
}
