<?php

namespace App\Models;

use App\Enums\TemplateCategory;
use App\Enums\TemplateHeader;
use App\Enums\TemplatePurpose;
use App\Enums\TemplateStatus;
use App\Enums\VariableSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Local copy of a WhatsApp message template. Business-initiated messages can
 * only use templates Meta approved, so the fixed text lives here and at Meta;
 * a message only fills in the variables {{1}}, {{2}} ...
 *
 * buttons:   [{"type": "url", "text": "...", "url": "https://.../{{1}}"},
 *             {"type": "opt_out", "text": "..."}]
 * variables: {"1": {"source": "customer_name", "example": "Aysel", "fallback": null}}
 */
class MessageTemplate extends Model
{
    public const LANGUAGES = [
        'az' => 'Azərbaycan dili',
        'ru' => 'Rus dili',
        'en' => 'İngilis dili',
        'tr' => 'Türk dili',
    ];

    protected $fillable = [
        'name',
        'language',
        'category',
        'purpose',
        'status',
        'meta_template_id',
        'header_type',
        'header_text',
        'header_example_path',
        'body',
        'footer',
        'buttons',
        'variables',
        'rejection_reason',
        'submitted_at',
        'status_updated_at',
        'created_by_admin_id',
    ];

    protected $casts = [
        'category' => TemplateCategory::class,
        'purpose' => TemplatePurpose::class,
        'status' => TemplateStatus::class,
        'header_type' => TemplateHeader::class,
        'buttons' => 'array',
        'variables' => 'array',
        'submitted_at' => 'datetime',
        'status_updated_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
        'header_type' => 'none',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function reminderRules(): HasMany
    {
        return $this->hasMany(ReminderRule::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereIn('status', TemplateStatus::usableValues());
    }

    public function scopeForPurpose(Builder $query, TemplatePurpose $purpose): Builder
    {
        return $query->where('purpose', $purpose->value);
    }

    public function isUsable(): bool
    {
        return $this->status instanceof TemplateStatus && $this->status->isUsable();
    }

    /** The text can be changed (not yet approved by Meta). */
    public function isEditable(): bool
    {
        return $this->status instanceof TemplateStatus && $this->status->isEditable();
    }

    /** "salam_8_mart · az" */
    public function displayName(): string
    {
        return $this->name . ' · ' . $this->language;
    }

    /** @return list<int> the variable numbers used in the body, in order */
    public function variableNumbers(): array
    {
        return self::variablesIn((string) $this->body);
    }

    /** @return list<int> */
    public static function variablesIn(string $text): array
    {
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $text, $matches);

        $numbers = array_values(array_unique(array_map('intval', $matches[1] ?? [])));
        sort($numbers);

        return $numbers;
    }

    /** @return array{source: ?string, example: ?string, fallback: ?string} */
    public function variable(int $number): array
    {
        $variable = (is_array($this->variables) ? $this->variables : [])[(string) $number] ?? [];

        return [
            'source' => isset($variable['source']) && is_string($variable['source']) ? $variable['source'] : null,
            'example' => isset($variable['example']) && is_scalar($variable['example']) ? (string) $variable['example'] : null,
            'fallback' => isset($variable['fallback']) && is_scalar($variable['fallback']) && (string) $variable['fallback'] !== '' ? (string) $variable['fallback'] : null,
        ];
    }

    public function variableSource(int $number): ?VariableSource
    {
        return VariableSource::tryFrom((string) $this->variable($number)['source']);
    }

    /**
     * Every variable has a source this template's purpose allows. Templates
     * pulled from WhatsApp Manager start without sources.
     */
    public function hasAllSources(): bool
    {
        $allowed = $this->purpose instanceof TemplatePurpose ? VariableSource::for($this->purpose) : [];

        foreach ($this->variableNumbers() as $number) {
            if (! in_array($this->variableSource($number), $allowed, true)) {
                return false;
            }
        }

        $button = $this->urlButton();

        return ! ($button && $this->hasDynamicUrl() && $this->purpose !== TemplatePurpose::Campaign);
    }

    /** @return array{text: string, url: string}|null */
    public function urlButton(): ?array
    {
        foreach ($this->buttonList() as $button) {
            if (($button['type'] ?? null) === 'url' && ! empty($button['url'])) {
                return ['text' => (string) ($button['text'] ?? ''), 'url' => (string) $button['url']];
            }
        }

        return null;
    }

    /** The URL ends in {{1}}: each message completes it (campaign link). */
    public function hasDynamicUrl(): bool
    {
        return (bool) preg_match('/\{\{\s*1\s*\}\}$/', (string) ($this->urlButton()['url'] ?? ''));
    }

    /** @return array{text: string}|null */
    public function optOutButton(): ?array
    {
        foreach ($this->buttonList() as $button) {
            if (($button['type'] ?? null) === 'opt_out' && ! empty($button['text'])) {
                return ['text' => (string) $button['text']];
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function buttonList(): array
    {
        return array_values(array_filter(is_array($this->buttons) ? $this->buttons : [], 'is_array'));
    }

    /**
     * Everything needed to send with this template, frozen at one moment
     * (a campaign run keeps it, so later edits do not change a running send).
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'id' => $this->getKey(),
            'name' => $this->name,
            'language' => $this->language,
            'category' => $this->category?->value,
            'purpose' => $this->purpose?->value,
            'header_type' => $this->header_type?->value ?? 'none',
            'header_text' => $this->header_text,
            'body' => (string) $this->body,
            'footer' => $this->footer,
            'buttons' => $this->buttonList(),
            'variables' => is_array($this->variables) ? $this->variables : [],
        ];
    }

    public function headerExampleUrl(): ?string
    {
        return $this->header_example_path ? Storage::disk('public')->url($this->header_example_path) : null;
    }
}
