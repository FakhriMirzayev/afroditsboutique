<?php

namespace App\Http\Controllers\Admin\Messaging;

use App\Enums\TemplateCategory;
use App\Enums\TemplateHeader;
use App\Enums\TemplatePurpose;
use App\Enums\TemplateStatus;
use App\Enums\VariableSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Messaging\TemplateRequest;
use App\Models\MessageTemplate;
use App\Models\WhatsAppSettings;
use App\Services\AuditLogger;
use App\Services\Messaging\TemplateSync;
use App\Services\Messaging\WhatsAppClient;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Admin → WhatsApp → Şablonlar: the templates Meta reviews. A new template
 * is a draft until it is sent to Meta; Meta's decision arrives by webhook
 * (or «Meta-dan yenilə»). Only approved templates can be used for sending.
 */
class TemplateController extends Controller
{
    public function index()
    {
        $templates = MessageTemplate::query()
            ->withCount(['campaigns', 'reminderRules'])
            ->orderByRaw("CASE status WHEN 'approved' THEN 0 WHEN 'pending' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get();

        return view('admin.whatsapp.templates.index', [
            'templates' => $templates,
            'canReachMeta' => WhatsAppSettings::current()->hasCredentials(),
        ]);
    }

    public function create()
    {
        return $this->form(new MessageTemplate([
            'language' => 'az',
            'category' => TemplateCategory::Marketing,
            'purpose' => TemplatePurpose::Campaign,
            'header_type' => TemplateHeader::None,
        ]));
    }

    public function store(TemplateRequest $request, AuditLogger $audit)
    {
        $template = new MessageTemplate($request->templateAttributes() + [
            'status' => TemplateStatus::Draft,
            'created_by_admin_id' => $request->user('admin')->getKey(),
        ]);

        $this->storeHeaderImage($request, $template);
        $template->save();

        $audit->record('template.created', $template, metadata: ['name' => $template->name, 'language' => $template->language]);

        return redirect()
            ->route('admin.templates.edit', $template)
            ->with('status', 'Şablon qaralama kimi yadda saxlanıldı. Yoxlayın və «Meta-ya göndər» düyməsini basın.');
    }

    public function edit(MessageTemplate $template)
    {
        return $this->form($template);
    }

    public function update(TemplateRequest $request, MessageTemplate $template, AuditLogger $audit)
    {
        $template->fill($request->templateAttributes());

        if ($request->contentEditable()) {
            $this->storeHeaderImage($request, $template);

            if ($template->header_type !== TemplateHeader::Image && $template->header_example_path) {
                Storage::disk('public')->delete($template->header_example_path);
                $template->header_example_path = null;
            }
        }

        if (! $template->isDirty()) {
            return redirect()->route('admin.templates.edit', $template)->with('status', 'Dəyişiklik edilmədi.');
        }

        $changed = array_keys($template->getDirty());
        $template->save();

        $audit->record('template.updated', $template, metadata: ['name' => $template->name, 'fields' => $changed]);

        return redirect()->route('admin.templates.edit', $template)->with('status', 'Şablon yadda saxlanıldı.');
    }

    public function destroy(MessageTemplate $template, AuditLogger $audit)
    {
        if ($template->campaigns()->withTrashed()->exists() || $template->reminderRules()->exists()) {
            return redirect()->route('admin.templates.index')->with('error', 'Bu şablon kampaniyada və ya xatırlatma qaydasında istifadə olunur — silinmir.');
        }

        if ($template->header_example_path) {
            Storage::disk('public')->delete($template->header_example_path);
        }

        $template->delete();

        $audit->record('template.deleted', $template, metadata: ['name' => $template->name, 'language' => $template->language]);

        return redirect()->route('admin.templates.index')->with('status', 'Şablon paneldən silindi. Meta-dakı nüsxəsi WhatsApp Manager-dədir.');
    }

    /** Sends a draft (or rejected and corrected) template to Meta for review. */
    public function submit(MessageTemplate $template, TemplateSync $sync, WhatsAppClient $client)
    {
        if (! WhatsAppSettings::current()->hasCredentials()) {
            return redirect()->route('admin.templates.edit', $template)->with('error', 'Əvvəlcə WhatsApp inteqrasiyasının məlumatlarını daxil edin.');
        }

        if (! $template->isEditable()) {
            return redirect()->route('admin.templates.edit', $template)->with('error', 'Bu şablon artıq Meta-dadır (status: ' . $template->status->label() . ').');
        }

        if (! $template->hasAllSources()) {
            return redirect()->route('admin.templates.edit', $template)->with('error', 'Əvvəlcə hər dəyişən üçün mənbə seçin.');
        }

        try {
            $sync->submit($template, $client);
        } catch (RuntimeException $e) {
            return redirect()->route('admin.templates.edit', $template)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.templates.edit', $template)->with('status', 'Şablon Meta-ya göndərildi: ' . $template->status->label() . '. Nəticə adətən bir neçə dəqiqə ilə 24 saat arasında gəlir.');
    }

    /** Reads the templates that exist in WhatsApp Manager. */
    public function sync(TemplateSync $sync, WhatsAppClient $client)
    {
        if (! WhatsAppSettings::current()->hasCredentials()) {
            return redirect()->route('admin.templates.index')->with('error', 'Əvvəlcə WhatsApp inteqrasiyasının məlumatlarını daxil edin.');
        }

        try {
            $result = $sync->pull($client);
        } catch (RuntimeException $e) {
            return redirect()->route('admin.templates.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.templates.index')->with('status', sprintf(
            'Meta-dan oxundu: %d yeni, %d yeniləndi%s.',
            $result['created'],
            $result['updated'],
            $result['skipped'] > 0 ? ', ' . $result['skipped'] . ' şablon bu panel üçün uyğun deyil (video/sənəd başlığı və s.)' : ''
        ));
    }

    private function form(MessageTemplate $template)
    {
        return view('admin.whatsapp.templates.form', [
            'template' => $template,
            'languages' => MessageTemplate::LANGUAGES,
            'categories' => TemplateCategory::cases(),
            'purposes' => TemplatePurpose::cases(),
            'headers' => TemplateHeader::cases(),
            'sources' => [
                TemplatePurpose::Campaign->value => array_map(fn (VariableSource $source) => ['value' => $source->value, 'label' => $source->label()], VariableSource::for(TemplatePurpose::Campaign)),
                TemplatePurpose::Reminder->value => array_map(fn (VariableSource $source) => ['value' => $source->value, 'label' => $source->label()], VariableSource::for(TemplatePurpose::Reminder)),
            ],
            'canReachMeta' => WhatsAppSettings::current()->hasCredentials(),
            'siteUrl' => rtrim(url('/'), '/') . '/',
        ]);
    }

    private function storeHeaderImage(TemplateRequest $request, MessageTemplate $template): void
    {
        if (! $request->hasFile('header_image') || $template->header_type !== TemplateHeader::Image) {
            return;
        }

        if ($template->header_example_path) {
            Storage::disk('public')->delete($template->header_example_path);
        }

        $template->header_example_path = $request->file('header_image')->store('whatsapp/templates', 'public');
    }
}
