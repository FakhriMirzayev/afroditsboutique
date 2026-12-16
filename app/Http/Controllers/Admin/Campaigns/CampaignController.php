<?php

namespace App\Http\Controllers\Admin\Campaigns;

use App\Enums\AudienceType;
use App\Enums\CampaignRunStatus;
use App\Enums\CampaignStatus;
use App\Enums\TemplateHeader;
use App\Enums\TemplatePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Campaigns\CampaignRequest;
use App\Http\Requests\Admin\Messaging\TestMessageRequest;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignRun;
use App\Models\Holiday;
use App\Models\MessageTemplate;
use App\Models\Product;
use App\Models\WhatsAppSettings;
use App\Services\AuditLogger;
use App\Services\Campaigns\AudienceBuilder;
use App\Services\Campaigns\CampaignControl;
use App\Services\Campaigns\CampaignPlanner;
use App\Services\Campaigns\CampaignReadiness;
use App\Services\Campaigns\OccurrenceCalculator;
use App\Services\Messaging\TemplateRenderer;
use App\Services\Messaging\TemplateValues;
use App\Services\Messaging\TestMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Admin → Bayram kampaniyaları. Managers prepare drafts; administrators and
 * the owner activate, deactivate, delete, edit active campaigns and send
 * test messages. Nothing is sent until a campaign is active, its run's
 * time has come and WhatsApp is connected.
 */
class CampaignController extends Controller
{
    public const TABS = [
        'all' => 'Hamısı',
        'active' => 'Aktiv',
        'draft' => 'Qaralama',
        'paused' => 'Deaktiv',
        'finished' => 'Başa çatıb',
        'archived' => 'Arxiv',
    ];

    public function index(Request $request, OccurrenceCalculator $dates)
    {
        $tab = is_string($request->query('tab')) && array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'all';

        $campaigns = Campaign::query()
            ->with(['holiday', 'template'])
            ->when($tab === 'archived', fn ($query) => $query->onlyTrashed())
            ->when(! in_array($tab, ['all', 'archived'], true), fn ($query) => $query->where('status', $tab))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 WHEN 'paused' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $openRuns = CampaignRun::query()
            ->whereIn('campaign_id', $campaigns->getCollection()->modelKeys())
            ->whereIn('status', CampaignRunStatus::openValues())
            ->orderBy('holiday_date')
            ->get()
            ->groupBy('campaign_id')
            ->map(fn ($runs) => $runs->first());

        $counts = Campaign::query()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return view('admin.campaigns.index', [
            'campaigns' => $campaigns,
            'openRuns' => $openRuns,
            'nextDates' => $campaigns->getCollection()->mapWithKeys(fn (Campaign $campaign) => [
                $campaign->getKey() => $campaign->holiday ? $dates->next($campaign->holiday) : null,
            ]),
            'tab' => $tab,
            'tabs' => self::TABS,
            'counts' => $counts,
            'archivedCount' => Campaign::onlyTrashed()->count(),
            'settings' => WhatsAppSettings::current(),
        ]);
    }

    public function create(Request $request)
    {
        $campaign = new Campaign([
            'holiday_id' => $request->integer('holiday') ?: null,
            'days_before' => 1,
            'send_time' => '10:00',
            'repeats_yearly' => true,
            'audience_type' => AudienceType::AllMarketing,
        ]);

        return $this->form($campaign);
    }

    public function store(CampaignRequest $request, AuditLogger $audit)
    {
        $admin = $request->user('admin');

        $campaign = new Campaign($request->campaignAttributes() + [
            'status' => CampaignStatus::Draft,
            'created_by_admin_id' => $admin->getKey(),
            'updated_by_admin_id' => $admin->getKey(),
        ]);

        $this->storeImage($request, $campaign);
        $campaign->save();

        $audit->record('campaign.created', $campaign, metadata: ['name' => $campaign->name]);

        return redirect()
            ->route($campaign->audience_type === AudienceType::Selected ? 'admin.campaigns.customers.index' : 'admin.campaigns.show', $campaign)
            ->with('status', $campaign->audience_type === AudienceType::Selected
                ? 'Kampaniya qaralama kimi yadda saxlanıldı. İndi auditoriyaya müştəri seçin.'
                : 'Kampaniya qaralama kimi yadda saxlanıldı. Yoxlayın və hazır olanda aktivləşdirin.');
    }

    public function show(
        Campaign $campaign,
        AudienceBuilder $audience,
        CampaignReadiness $readiness,
        OccurrenceCalculator $dates,
        TemplateValues $values,
        TemplateRenderer $renderer,
    ) {
        $campaign->load(['holiday', 'template', 'product', 'createdBy', 'activatedBy', 'updatedBy']);

        $nextDate = $campaign->holiday ? $dates->next($campaign->holiday) : null;
        $eligible = $campaign->trashed() ? null : $audience->count($campaign);
        $runs = $campaign->runs()->orderByDesc('holiday_date')->get();

        foreach ($runs as $run) {
            if ($run->isOpen()) {
                $run->refreshCounts();
            }
        }

        $preview = null;

        if ($campaign->template) {
            $resolved = $values->resolve($campaign->template->snapshot(), [
                'campaign' => $campaign,
                'holiday_date' => $nextDate,
                'examples' => true,
            ]);
            $preview = $renderer->preview($campaign->template->snapshot(), $resolved['values'], $resolved['url_suffix']);
        }

        $runIds = $runs->modelKeys();

        $activity = AuditLog::query()
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('subject_type', 'campaign')->where('subject_id', $campaign->getKey()))
                ->when($runIds !== [], fn ($query) => $query->orWhere(fn ($query) => $query->where('subject_type', 'campaign_run')->whereIn('subject_id', $runIds))))
            ->latest('id')
            ->limit(30)
            ->get();

        return view('admin.campaigns.show', [
            'campaign' => $campaign,
            'nextDate' => $nextDate,
            'sendAt' => $nextDate ? $dates->sendMoment($nextDate, (int) $campaign->days_before, (string) $campaign->send_time) : null,
            'eligible' => $eligible,
            'runs' => $runs,
            'openRun' => $runs->first(fn (CampaignRun $run) => $run->isOpen()),
            'preview' => $preview,
            'blockers' => $campaign->trashed() || $campaign->isActive() ? [] : $readiness->blockers($campaign),
            'warnings' => $campaign->trashed() ? [] : $readiness->warnings($campaign, $eligible),
            'activity' => $activity,
            'adminNames' => Admin::query()->whereIn('id', $activity->where('actor_type', \App\Enums\AuditActorType::Admin)->pluck('actor_id')->filter()->unique())->pluck('name', 'id'),
            'settings' => WhatsAppSettings::current(),
            'selectedCount' => $campaign->selectedCustomers()->count(),
        ]);
    }

    public function edit(Campaign $campaign)
    {
        if ($redirect = $this->editDenied($campaign)) {
            return $redirect;
        }

        return $this->form($campaign);
    }

    public function update(CampaignRequest $request, Campaign $campaign, AuditLogger $audit, CampaignReadiness $readiness, CampaignPlanner $planner)
    {
        if ($redirect = $this->editDenied($campaign)) {
            return $redirect;
        }

        $originalImage = $campaign->image_path;
        $campaign->fill($request->campaignAttributes());
        $campaign->unsetRelations();

        // An active campaign must stay sendable (checked before any file is touched).
        if ($campaign->isActive()) {
            $campaign->image_path = $request->hasFile('image') ? 'pending-upload' : ($request->boolean('remove_image') ? null : $originalImage);
            $problems = $readiness->blockers($campaign);
            $campaign->image_path = $originalImage;

            if ($problems !== []) {
                return back()->withInput()->withErrors(['campaign' => $problems]);
            }
        }

        $imageChanged = $this->storeImage($request, $campaign);

        if (! $campaign->isDirty() && ! $imageChanged) {
            return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Dəyişiklik edilmədi.');
        }

        $changed = array_keys($campaign->getDirty());
        $campaign->updated_by_admin_id = $request->user('admin')->getKey();
        $campaign->save();

        $audit->record('campaign.updated', $campaign, metadata: ['name' => $campaign->name, 'fields' => $changed]);

        if ($campaign->isActive()) {
            // A run that has not started follows the new date and time.
            $planner->planCampaign($campaign->fresh('holiday'));
        }

        return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Kampaniya yeniləndi.');
    }

    public function activate(Request $request, Campaign $campaign, CampaignControl $control)
    {
        abort_if($campaign->trashed(), 404);

        if ($campaign->isActive()) {
            return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Kampaniya artıq aktivdir.');
        }

        $problems = $control->activate($campaign, $request->user('admin'));

        if ($problems !== []) {
            return redirect()->route('admin.campaigns.show', $campaign)->with('error', 'Kampaniyanı aktivləşdirmək olmur — «Aktivləşdirmək üçün» siyahısına baxın.');
        }

        $message = WhatsAppSettings::current()->isReady()
            ? 'Kampaniya aktivdir. Göndəriş planlaşdırılmış vaxtda başlayacaq.'
            : 'Kampaniya aktivdir və planlanıb, amma WhatsApp qoşulmayıb — qoşulmasa, mesaj göndərilməyəcək.';

        return redirect()->route('admin.campaigns.show', $campaign)->with('status', $message);
    }

    public function deactivate(Request $request, Campaign $campaign, CampaignControl $control)
    {
        abort_if($campaign->trashed(), 404);

        if (! $campaign->isActive()) {
            return redirect()->route('admin.campaigns.show', $campaign);
        }

        $control->deactivate($campaign, $request->user('admin'));

        return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Kampaniya deaktiv edildi: gözləyən göndərişlər ləğv olundu. Bayram keçməmiş yenidən aktivləşdirsəniz, göndərilməyənlər davam edəcək.');
    }

    public function destroy(Request $request, Campaign $campaign, CampaignControl $control)
    {
        abort_if($campaign->trashed(), 404);

        $control->archive($campaign, $request->user('admin'));

        return redirect()->route('admin.campaigns.index')->with('status', '«' . $campaign->name . '» silindi (arxivə köçdü). Göndəriş tarixçəsi «Arxiv» bölməsində qalır.');
    }

    public function test(TestMessageRequest $request, Campaign $campaign, TestMessage $tests)
    {
        abort_if($campaign->trashed(), 404);

        if (! $campaign->template) {
            return redirect()->route('admin.campaigns.show', $campaign)->with('error', 'Kampaniyaya şablon seçilməyib.');
        }

        try {
            $message = $tests->send($campaign->template, $request->number(), $request->user('admin'), $campaign);
        } catch (RuntimeException $e) {
            return redirect()->route('admin.campaigns.show', $campaign)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.campaigns.show', $campaign)->with(
            $message->status === \App\Enums\MessageStatus::Failed ? 'error' : 'status',
            'Test mesajı: ' . $message->status->label() . ($message->problem() ? ' — ' . $message->problem() : '') . '.'
        );
    }

    /** Managers edit drafts only; an archived campaign is history. */
    private function editDenied(Campaign $campaign)
    {
        abort_if($campaign->trashed(), 404);

        if (! $campaign->isDraft() && ! auth('admin')->user()->can('send_campaigns')) {
            return redirect()->route('admin.campaigns.show', $campaign)->with('error', 'Aktivləşdirilmiş kampaniyanı yalnız administrator və ya sahibkar dəyişə bilər.');
        }

        return null;
    }

    private function form(Campaign $campaign)
    {
        $templates = MessageTemplate::query()->forPurpose(TemplatePurpose::Campaign)->orderBy('name')->get();

        return view('admin.campaigns.form', [
            'campaign' => $campaign,
            'holidays' => Holiday::query()->orderByDesc('is_active')->orderBy('name')->get(),
            'templates' => $templates,
            'templateData' => $templates->mapWithKeys(fn (MessageTemplate $template) => [$template->getKey() => [
                'usable' => $template->isUsable(),
                'status' => $template->status->label(),
                'image' => $template->header_type === TemplateHeader::Image,
                'dynamicUrl' => $template->hasDynamicUrl() ? (string) strstr((string) $template->urlButton()['url'], '{{1}}', true) : null,
                'texts' => collect($template->variableNumbers())
                    ->filter(fn (int $number) => $template->variableSource($number) === \App\Enums\VariableSource::CampaignText)
                    ->values()
                    ->all(),
                'link' => collect($template->variableNumbers())
                    ->contains(fn (int $number) => $template->variableSource($number) === \App\Enums\VariableSource::CampaignLink),
                'body' => (string) $template->body,
            ]]),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'slug', 'is_active']),
            'audiences' => AudienceType::cases(),
        ]);
    }

    /** @return bool whether the image changed */
    private function storeImage(CampaignRequest $request, Campaign $campaign): bool
    {
        if ($request->hasFile('image')) {
            if ($campaign->image_path) {
                Storage::disk('public')->delete($campaign->image_path);
            }

            $campaign->image_path = $request->file('image')->store('campaigns', 'public');

            return true;
        }

        if ($request->boolean('remove_image') && $campaign->image_path) {
            Storage::disk('public')->delete($campaign->image_path);
            $campaign->image_path = null;

            return true;
        }

        return false;
    }
}
