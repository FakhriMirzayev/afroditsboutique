<?php

namespace App\Http\Controllers\Admin\Campaigns;

use App\Enums\HolidayDateType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Campaigns\HolidayRequest;
use App\Models\Holiday;
use App\Services\AuditLogger;
use App\Services\Campaigns\CampaignControl;
use App\Services\Campaigns\OccurrenceCalculator;
use App\Support\BusinessClock;

/**
 * Admin → Bayramlar. No holiday exists until an admin adds it; the usual
 * ones are offered as one-click suggestions and start switched off.
 */
class HolidayController extends Controller
{
    public function index(OccurrenceCalculator $dates)
    {
        $holidays = Holiday::query()
            ->withCount(['campaigns', 'campaigns as active_campaigns_count' => fn ($query) => $query->where('status', 'active')])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $next = $holidays->mapWithKeys(fn (Holiday $holiday) => [$holiday->getKey() => $dates->next($holiday)]);
        $taken = $holidays->pluck('suggestion_key')->filter()->all();

        return view('admin.holidays.index', [
            'holidays' => $holidays,
            'next' => $next,
            'suggestions' => array_values(array_filter(
                (array) config('messaging.holiday_suggestions', []),
                fn (array $suggestion) => ! in_array($suggestion['key'], $taken, true)
                    && ! $holidays->contains(fn (Holiday $holiday) => mb_strtolower($holiday->name) === mb_strtolower($suggestion['name']))
            )),
            'today' => BusinessClock::today(),
        ]);
    }

    public function create()
    {
        return view('admin.holidays.form', ['holiday' => new Holiday(['date_type' => HolidayDateType::Fixed, 'is_active' => true])]);
    }

    public function store(HolidayRequest $request, AuditLogger $audit)
    {
        $holiday = Holiday::create($request->holidayAttributes() + ['created_by_admin_id' => $request->user('admin')->getKey()]);

        $audit->record('holiday.created', $holiday, metadata: ['name' => $holiday->name]);

        return redirect()
            ->route($holiday->isFixed() ? 'admin.holidays.index' : 'admin.holidays.edit', $holiday->isFixed() ? [] : $holiday)
            ->with('status', $holiday->isFixed() ? 'Bayram əlavə edildi.' : 'Bayram əlavə edildi. İndi bu il üçün tarixini yazın.');
    }

    /** One of the suggested holidays, added switched off. */
    public function addSuggestion(string $key, AuditLogger $audit)
    {
        $suggestion = collect((array) config('messaging.holiday_suggestions', []))->firstWhere('key', $key);

        abort_if($suggestion === null, 404);

        if (Holiday::query()->where('suggestion_key', $key)->orWhere('name', $suggestion['name'])->exists()) {
            return redirect()->route('admin.holidays.index')->with('status', 'Bu bayram artıq siyahıdadır.');
        }

        $fixed = ! empty($suggestion['month']) && ! empty($suggestion['day']);

        $holiday = Holiday::create([
            'name' => $suggestion['name'],
            'date_type' => $fixed ? HolidayDateType::Fixed : HolidayDateType::Variable,
            'month' => $fixed ? (int) $suggestion['month'] : null,
            'day' => $fixed ? (int) $suggestion['day'] : null,
            'is_active' => false,
            'suggestion_key' => $key,
            'created_by_admin_id' => auth('admin')->id(),
        ]);

        $audit->record('holiday.created', $holiday, metadata: ['name' => $holiday->name, 'suggestion' => $key]);

        return redirect()
            ->route('admin.holidays.edit', $holiday)
            ->with('status', '«' . $holiday->name . '» deaktiv halda əlavə edildi.' . ($fixed ? ' Yoxlayın və aktivləşdirin.' : ' Bu il üçün tarixini yazın və aktivləşdirin.'));
    }

    public function edit(Holiday $holiday, OccurrenceCalculator $dates)
    {
        $holiday->load('dates');

        return view('admin.holidays.form', [
            'holiday' => $holiday,
            'nextDate' => $dates->next($holiday),
            'campaigns' => $holiday->campaigns()->orderBy('name')->get(),
        ]);
    }

    public function update(HolidayRequest $request, Holiday $holiday, AuditLogger $audit, CampaignControl $control)
    {
        $holiday->fill($request->holidayAttributes());

        if (! $holiday->isDirty()) {
            return redirect()->route('admin.holidays.edit', $holiday)->with('status', 'Dəyişiklik edilmədi.');
        }

        $dateChanged = $holiday->isDirty(['date_type', 'month', 'day']);
        $holiday->save();

        $audit->record('holiday.updated', $holiday, AuditLogger::changesOf($holiday, ['name', 'date_type', 'month', 'day', 'is_active', 'note']));

        if ($dateChanged) {
            $control->replanHoliday($holiday, $request->user('admin'));
        }

        return redirect()->route('admin.holidays.edit', $holiday)->with('status', 'Bayram yeniləndi.');
    }

    public function destroy(Holiday $holiday, AuditLogger $audit)
    {
        if ($holiday->campaigns()->withTrashed()->exists()) {
            return redirect()->route('admin.holidays.edit', $holiday)->with('error', 'Bu bayramın kampaniyaları var (arxivdəkilər də daxil) — silinmir. Lazım deyilsə, deaktiv edin.');
        }

        $holiday->delete();

        $audit->record('holiday.deleted', $holiday, metadata: ['name' => $holiday->name]);

        return redirect()->route('admin.holidays.index')->with('status', 'Bayram silindi.');
    }
}
