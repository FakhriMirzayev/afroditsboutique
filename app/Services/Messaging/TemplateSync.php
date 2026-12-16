<?php

namespace App\Services\Messaging;

use App\Enums\TemplateCategory;
use App\Enums\TemplateHeader;
use App\Enums\TemplatePurpose;
use App\Enums\TemplateStatus;
use App\Models\MessageTemplate;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Keeps local templates and Meta's in step: sends a new template to Meta for
 * review, pulls the templates that exist in WhatsApp Manager, and applies the
 * status changes Meta reports (webhook or send errors).
 */
final class TemplateSync
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Sends a draft template to Meta for review.
     *
     * @throws RuntimeException with a message for the admin
     */
    public function submit(MessageTemplate $template, WhatsAppClient $client): void
    {
        $handle = null;

        if ($template->header_type === TemplateHeader::Image) {
            $path = $template->header_example_path;

            if (! $path || ! Storage::disk('public')->exists($path)) {
                throw new RuntimeException('Şəkil başlığı üçün nümunə şəkil yükləyin.');
            }

            try {
                $upload = $client->uploadExampleImage(
                    Storage::disk('public')->get($path),
                    basename($path),
                    Storage::disk('public')->mimeType($path) ?: 'image/jpeg',
                );
            } catch (ConnectionException $e) {
                throw new RuntimeException('Meta ilə əlaqə qurulmadı: ' . $e->getMessage());
            }

            if ($upload['handle'] === null) {
                throw new RuntimeException('Nümunə şəkil Meta-ya yüklənmədi: ' . $upload['error']);
            }

            $handle = $upload['handle'];
        }

        $components = $this->components($template, $handle);
        // A template Meta already knows (rejected and corrected) is edited, not created again.
        $editing = filled($template->meta_template_id);

        try {
            $response = $editing
                ? $client->editTemplate((string) $template->meta_template_id, [
                    'category' => $template->category->metaValue(),
                    'components' => $components,
                ])
                : $client->createTemplate([
                    'name' => $template->name,
                    'language' => $template->language,
                    'category' => $template->category->metaValue(),
                    'components' => $components,
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Meta ilə əlaqə qurulmadı: ' . $e->getMessage());
        }

        $accepted = $editing
            ? $response->successful() && $response->json('success') === true
            : $response->successful() && is_string($response->json('id'));

        if (! $accepted) {
            throw new RuntimeException('Meta şablonu qəbul etmədi: ' . ApiError::fromResponse($response)->summary());
        }

        $category = TemplateCategory::tryFrom(strtolower((string) $response->json('category')));

        $template->forceFill([
            'meta_template_id' => $editing ? $template->meta_template_id : (string) $response->json('id'),
            'status' => $editing ? TemplateStatus::Pending : TemplateStatus::fromMeta((string) $response->json('status')),
            'category' => $category ?? $template->category,
            'rejection_reason' => null,
            'submitted_at' => now(),
            'status_updated_at' => now(),
        ])->save();

        $this->audit->record('template.submitted', $template, metadata: [
            'name' => $template->name,
            'language' => $template->language,
            'status' => $template->status->value,
        ]);
    }

    /**
     * Reads every template of the WhatsApp Business Account and updates the
     * local copies (new ones are added without variable sources).
     *
     * @return array{created: int, updated: int, skipped: int}
     * @throws RuntimeException
     */
    public function pull(WhatsAppClient $client): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $after = null;
        $pages = 0;

        do {
            try {
                $response = $client->templates($after);
            } catch (ConnectionException $e) {
                throw new RuntimeException('Meta ilə əlaqə qurulmadı: ' . $e->getMessage());
            }

            if (! $response->successful()) {
                throw new RuntimeException('Şablonlar oxunmadı: ' . ApiError::fromResponse($response)->summary());
            }

            foreach ((array) $response->json('data', []) as $data) {
                $outcome = is_array($data) ? $this->upsert($data) : 'skipped';
                $result[$outcome]++;
            }

            $after = $response->json('paging.next') ? $response->json('paging.cursors.after') : null;
        } while (is_string($after) && $after !== '' && ++$pages < 20);

        $this->audit->record('template.synced', metadata: $result);

        return $result;
    }

    /** message_template_status_update webhook. @param array<string, mixed> $value */
    public function applyStatusUpdate(array $value): void
    {
        $template = $this->find(
            isset($value['message_template_id']) ? (string) $value['message_template_id'] : null,
            isset($value['message_template_name']) ? (string) $value['message_template_name'] : null,
            isset($value['message_template_language']) ? (string) $value['message_template_language'] : null,
        );

        if (! $template) {
            return;
        }

        $status = TemplateStatus::fromMeta((string) ($value['event'] ?? ''));
        $reason = isset($value['reason']) && is_string($value['reason']) && strtoupper($value['reason']) !== 'NONE' ? $value['reason'] : null;

        $this->setStatus($template, $status, $reason, AuditActor::provider());
    }

    /** A send failed because of the template (132015 paused, 132016 disabled). */
    public function applyErrorCode(MessageTemplate $template, int $code): void
    {
        $status = match ($code) {
            132015 => TemplateStatus::Paused,
            132016 => TemplateStatus::Disabled,
            132001 => TemplateStatus::Other,
            default => null,
        };

        if ($status !== null) {
            $this->setStatus($template, $status, 'Göndəriş xətası ' . $code, AuditActor::system());
        }
    }

    /**
     * The components Meta reviews: header, body with examples, footer, buttons.
     *
     * @return list<array<string, mixed>>
     */
    public function components(MessageTemplate $template, ?string $headerHandle = null): array
    {
        $components = [];

        if ($template->header_type === TemplateHeader::Text && filled($template->header_text)) {
            $components[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $template->header_text];
        } elseif ($template->header_type === TemplateHeader::Image) {
            $components[] = ['type' => 'HEADER', 'format' => 'IMAGE', 'example' => ['header_handle' => [$headerHandle]]];
        }

        $body = ['type' => 'BODY', 'text' => (string) $template->body];
        $numbers = $template->variableNumbers();

        if ($numbers !== []) {
            $body['example'] = ['body_text' => [array_map(fn (int $number) => (string) $template->variable($number)['example'], $numbers)]];
        }

        $components[] = $body;

        if (filled($template->footer)) {
            $components[] = ['type' => 'FOOTER', 'text' => $template->footer];
        }

        $buttons = [];

        foreach ($template->buttonList() as $button) {
            if (($button['type'] ?? null) === 'url') {
                $url = ['type' => 'URL', 'text' => (string) $button['text'], 'url' => (string) $button['url']];

                if (str_contains((string) $button['url'], '{{1}}')) {
                    $url['example'] = [(string) ($button['example'] ?? '')];
                }

                $buttons[] = $url;
            } elseif (in_array($button['type'] ?? null, ['opt_out', 'quick_reply'], true)) {
                $buttons[] = ['type' => 'QUICK_REPLY', 'text' => (string) $button['text']];
            }
        }

        if ($buttons !== []) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => $buttons];
        }

        return $components;
    }

    /** @param array<string, mixed> $data one template from the Graph API */
    private function upsert(array $data): string
    {
        $name = (string) ($data['name'] ?? '');
        $language = (string) ($data['language'] ?? '');

        if ($name === '' || $language === '') {
            return 'skipped';
        }

        $content = $this->fromMeta((array) ($data['components'] ?? []));

        if ($content === null) {
            return 'skipped';
        }

        $template = MessageTemplate::query()->where('name', $name)->where('language', $language)->first();
        $status = TemplateStatus::fromMeta((string) ($data['status'] ?? ''));
        $category = TemplateCategory::tryFrom(strtolower((string) ($data['category'] ?? ''))) ?? TemplateCategory::Marketing;
        $rejection = $status === TemplateStatus::Rejected && is_string($data['rejected_reason'] ?? null) && strtoupper($data['rejected_reason']) !== 'NONE'
            ? $data['rejected_reason']
            : null;

        if ($template) {
            // Keep the variable sources an admin chose; take Meta's examples.
            $variables = [];

            foreach (MessageTemplate::variablesIn($content['body']) as $number) {
                $variables[(string) $number] = [
                    'source' => $template->variable($number)['source'],
                    'example' => $content['examples'][$number] ?? $template->variable($number)['example'],
                    'fallback' => $template->variable($number)['fallback'],
                ];
            }

            $template->forceFill([
                'meta_template_id' => isset($data['id']) ? (string) $data['id'] : $template->meta_template_id,
                'status' => $status,
                'category' => $category,
                'header_type' => $content['header_type'],
                'header_text' => $content['header_text'],
                'body' => $content['body'],
                'footer' => $content['footer'],
                'buttons' => $content['buttons'],
                'variables' => $variables,
                'rejection_reason' => $rejection,
                'status_updated_at' => $template->status !== $status ? now() : $template->status_updated_at,
            ])->save();

            return 'updated';
        }

        $variables = [];

        foreach (MessageTemplate::variablesIn($content['body']) as $number) {
            $variables[(string) $number] = ['source' => null, 'example' => $content['examples'][$number] ?? null, 'fallback' => null];
        }

        MessageTemplate::create([
            'name' => $name,
            'language' => $language,
            'category' => $category,
            'purpose' => $category === TemplateCategory::Utility ? TemplatePurpose::Reminder : TemplatePurpose::Campaign,
            'status' => $status,
            'meta_template_id' => isset($data['id']) ? (string) $data['id'] : null,
            'header_type' => $content['header_type'],
            'header_text' => $content['header_text'],
            'body' => $content['body'],
            'footer' => $content['footer'],
            'buttons' => $content['buttons'],
            'variables' => $variables,
            'rejection_reason' => $rejection,
            'status_updated_at' => now(),
        ]);

        return 'created';
    }

    /**
     * Local fields from Meta's components; null for templates this shop
     * cannot send (video/document headers, copy-code buttons, ...).
     *
     * @param array<int, mixed> $components
     * @return array{header_type: TemplateHeader, header_text: ?string, body: string, footer: ?string, buttons: list<array<string, string>>, examples: array<int, string>}|null
     */
    private function fromMeta(array $components): ?array
    {
        $result = ['header_type' => TemplateHeader::None, 'header_text' => null, 'body' => '', 'footer' => null, 'buttons' => [], 'examples' => []];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            switch (strtoupper((string) ($component['type'] ?? ''))) {
                case 'HEADER':
                    $format = strtoupper((string) ($component['format'] ?? ''));

                    if ($format === 'TEXT' && ! str_contains((string) ($component['text'] ?? ''), '{{')) {
                        $result['header_type'] = TemplateHeader::Text;
                        $result['header_text'] = mb_substr((string) $component['text'], 0, 60);
                    } elseif ($format === 'IMAGE') {
                        $result['header_type'] = TemplateHeader::Image;
                    } else {
                        return null;
                    }
                    break;

                case 'BODY':
                    $result['body'] = (string) ($component['text'] ?? '');

                    foreach (array_values((array) ($component['example']['body_text'][0] ?? [])) as $index => $example) {
                        $result['examples'][$index + 1] = (string) $example;
                    }
                    break;

                case 'FOOTER':
                    $result['footer'] = mb_substr((string) ($component['text'] ?? ''), 0, 60);
                    break;

                case 'BUTTONS':
                    foreach ((array) ($component['buttons'] ?? []) as $button) {
                        $type = strtoupper((string) ($button['type'] ?? ''));
                        $text = (string) ($button['text'] ?? '');

                        if ($type === 'URL') {
                            $result['buttons'][] = ['type' => 'url', 'text' => $text, 'url' => (string) ($button['url'] ?? ''), 'example' => (string) ($button['example'][0] ?? '')];
                        } elseif ($type === 'QUICK_REPLY') {
                            $optOut = (bool) preg_match('/stop|dayan|imtina|unsubscribe|opt.?out|abunə/iu', $text);
                            $result['buttons'][] = ['type' => $optOut ? 'opt_out' : 'quick_reply', 'text' => $text];
                        } elseif ($type === 'PHONE_NUMBER') {
                            $result['buttons'][] = ['type' => 'phone', 'text' => $text, 'phone' => (string) ($button['phone_number'] ?? '')];
                        } else {
                            return null;
                        }
                    }
                    break;
            }
        }

        return $result['body'] === '' ? null : $result;
    }

    private function find(?string $metaId, ?string $name, ?string $language): ?MessageTemplate
    {
        if ($metaId) {
            $template = MessageTemplate::query()->where('meta_template_id', $metaId)->first();

            if ($template) {
                return $template;
            }
        }

        return $name && $language
            ? MessageTemplate::query()->where('name', $name)->where('language', $language)->first()
            : null;
    }

    private function setStatus(MessageTemplate $template, TemplateStatus $status, ?string $reason, AuditActor $actor): void
    {
        if ($template->status === $status && $template->rejection_reason === $reason) {
            return;
        }

        $from = $template->status?->value;

        $template->forceFill([
            'status' => $status,
            'rejection_reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
            'status_updated_at' => now(),
        ])->save();

        $this->audit->record('template.status_changed', $template, changes: ['status' => ['from' => $from, 'to' => $status->value]], metadata: ['name' => $template->name, 'reason' => $reason], actor: $actor);
    }
}
