<?php

namespace App\Http\Controllers\Admin\Campaigns;

use App\Enums\CampaignRunStatus;
use App\Enums\MessageStatus;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRun;
use App\Models\WhatsAppSettings;
use App\Services\Campaigns\CampaignControl;
use Illuminate\Http\Request;

/** One yearly run of a campaign: its results, every recipient, pause / resume / cancel. */
class CampaignRunController extends Controller
{
    public function show(Request $request, Campaign $campaign, CampaignRun $run)
    {
        $status = MessageStatus::tryFrom(is_string($request->query('status')) ? $request->query('status') : '');

        if ($run->isOpen()) {
            $run->refreshCounts();
        }

        $messages = $run->messages()
            ->with('customer')
            ->where('is_test', false)
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.campaigns.run', [
            'campaign' => $campaign,
            'run' => $run->load(['pausedBy', 'cancelledBy']),
            'messages' => $messages,
            'status' => $status,
            'canSeeContact' => $request->user('admin')->can('view_customer_contact'),
            'settings' => WhatsAppSettings::current(),
        ]);
    }

    public function pause(Request $request, Campaign $campaign, CampaignRun $run, CampaignControl $control)
    {
        $paused = $control->pauseRun($run, 'admin', null, $request->user('admin'));

        return redirect()->route('admin.campaigns.runs.show', [$campaign, $run])->with(
            $paused ? 'status' : 'error',
            $paused ? 'Göndəriş dayandırıldı. Növbədəki mesajlar gözləyir.' : 'Bu icra dayandırıla bilməz (' . $run->status->label() . ').'
        );
    }

    public function resume(Request $request, Campaign $campaign, CampaignRun $run, CampaignControl $control)
    {
        if (! $campaign->isActive()) {
            return redirect()->route('admin.campaigns.runs.show', [$campaign, $run])->with('error', 'Kampaniya aktiv deyil — əvvəlcə kampaniyanı aktivləşdirin.');
        }

        if (! WhatsAppSettings::current()->isReady()) {
            return redirect()->route('admin.campaigns.runs.show', [$campaign, $run])->with('error', 'WhatsApp inteqrasiyası aktiv deyil — davam etmək üçün əvvəlcə inteqrasiyanı qoşun.');
        }

        $outcome = $control->resumeRun($run, $request->user('admin'));

        $messages = [
            'resumed' => ['status', 'Göndəriş davam edir.'],
            'scheduled' => ['status', 'İcra yenidən planlandı və bir dəqiqə ərzində başlayacaq.'],
            'expired' => ['error', 'Bayram günü bitib — göndəriş davam etdirilə bilməz, mesajlar «vaxtı keçib» oldu.'],
            'not_paused' => ['error', 'Bu icra dayandırılmayıb.'],
        ];

        [$key, $text] = $messages[$outcome];

        return redirect()->route('admin.campaigns.runs.show', [$campaign, $run])->with($key, $text);
    }

    public function cancel(Request $request, Campaign $campaign, CampaignRun $run, CampaignControl $control)
    {
        $cancelled = $control->cancelRun($run, 'admin', $request->user('admin'));

        return redirect()->route('admin.campaigns.runs.show', [$campaign, $run])->with(
            $cancelled ? 'status' : 'error',
            $cancelled ? 'İcra ləğv edildi: göndərilməmiş mesajlar ləğv olundu. Bu bayram üçün bu kampaniya daha göndərməyəcək.' : 'Bu icra artıq bitib.'
        );
    }
}
