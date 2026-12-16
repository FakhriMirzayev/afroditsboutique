<?php

namespace App\Http\Controllers\Admin\Campaigns;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Campaigns\HolidayDateRequest;
use App\Models\Holiday;
use App\Models\HolidayDate;
use App\Services\AuditLogger;
use App\Services\Campaigns\CampaignControl;
use App\Support\Crm\Calendar;

/** The yearly dates of a moving holiday (Novruz, Ramazan, Qurban). */
class HolidayDateController extends Controller
{
    public function store(HolidayDateRequest $request, Holiday $holiday, AuditLogger $audit, CampaignControl $control)
    {
        $date = $holiday->dates()->create([
            'year' => $request->year(),
            'date' => (string) $request->input('date'),
            'created_by_admin_id' => $request->user('admin')->getKey(),
        ]);

        $audit->record('holiday.date_added', $holiday, metadata: ['year' => $date->year, 'date' => $date->date]);

        $control->replanHoliday($holiday, $request->user('admin'));

        return redirect()->route('admin.holidays.edit', $holiday)->with('status', Calendar::ordinal($date->year) . ' il üçün tarix yazıldı.');
    }

    public function destroy(Holiday $holiday, HolidayDate $date, AuditLogger $audit, CampaignControl $control)
    {
        $date->delete();

        $audit->record('holiday.date_removed', $holiday, metadata: ['year' => $date->year, 'date' => $date->date]);

        $control->replanHoliday($holiday, auth('admin')->user());

        return redirect()->route('admin.holidays.edit', $holiday)->with('status', Calendar::ordinal($date->year) . ' ilin tarixi silindi.');
    }
}
