<?php

namespace App\Http\Requests\Admin\Campaigns;

use App\Enums\AudienceType;
use App\Enums\TemplatePurpose;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\Product;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A holiday campaign. A draft may be incomplete (no template yet); what is
 * needed to send is checked when it is activated (CampaignReadiness).
 */
class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_campaigns');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'holiday_id' => ['required', 'integer', 'exists:holidays,id'],
            'message_template_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) {
                    $template = MessageTemplate::query()->find((int) $value);

                    if (! $template || $template->purpose !== TemplatePurpose::Campaign) {
                        $fail('Kampaniya üçün yazılmış şablon seçin.');
                    }
                },
            ],
            'variables' => ['nullable', 'array'],
            'variables.*' => ['nullable', 'string', 'max:200'],
            'product_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! Product::query()->whereKey((int) $value)->exists()) {
                        $fail('Məhsul tapılmadı.');
                    }
                },
            ],
            'link_url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'remove_image' => ['nullable', 'boolean'],
            'days_before' => ['required', 'integer', 'min:0', 'max:' . Campaign::MAX_DAYS_BEFORE],
            'send_time' => ['required', 'date_format:H:i'],
            'repeats_yearly' => ['nullable', 'boolean'],
            'audience_type' => ['required', Rule::enum(AudienceType::class)],
            'filters.from' => ['nullable', 'required_if:audience_type,ordered_between', 'date_format:Y-m-d'],
            'filters.to' => ['nullable', 'required_if:audience_type,ordered_between', 'date_format:Y-m-d', 'after_or_equal:filters.from'],
            'filters.holiday_id' => ['nullable', 'integer', 'exists:holidays,id'],
            'filters.window_days' => ['nullable', 'integer', 'min:0', 'max:14'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->filled('product_id') && $this->filled('link_url')) {
                $validator->errors()->add('link_url', 'Ya məhsul seçin, ya da link yazın — ikisi birlikdə yox.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'name' => 'Ad',
            'holiday_id' => 'Bayram',
            'days_before' => 'Neçə gün əvvəl',
            'send_time' => 'Saat',
            'audience_type' => 'Auditoriya',
            'link_url' => 'Link',
            'filters.from' => 'Başlanğıc tarixi',
            'filters.to' => 'Son tarix',
            'filters.window_days' => 'Gün sayı',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute yazılmalıdır.',
            'required_if' => ':attribute seçilməlidir.',
            'max' => ':attribute çox böyükdür.',
            'min' => ':attribute mənfi ola bilməz.',
            'integer' => ':attribute tam ədəd olmalıdır.',
            'url' => 'Linki tam yazın (https:// ilə).',
            'date_format' => ':attribute düzgün deyil.',
            'send_time.date_format' => 'Saatı SS:DD formatında yazın (məs. 10:00).',
            'filters.to.after_or_equal' => 'Son tarix başlanğıcdan əvvəl ola bilməz.',
            'image.mimes' => 'Şəkil JPG və ya PNG olmalıdır.',
            'image.max' => 'Şəkil 5 MB-dan böyük olmamalıdır.',
            'exists' => ':attribute tapılmadı.',
            'variables.*.max' => 'Kampaniya mətni çox uzundur (ən çox 200 simvol).',
        ];
    }

    /** @return array<string, mixed> */
    public function campaignAttributes(): array
    {
        $type = AudienceType::from((string) $this->input('audience_type'));
        $filters = match ($type) {
            AudienceType::OrderedBetween => [
                'from' => (string) $this->input('filters.from'),
                'to' => (string) $this->input('filters.to'),
            ],
            AudienceType::OrderedForHoliday => [
                'holiday_id' => $this->input('filters.holiday_id') ? (int) $this->input('filters.holiday_id') : null,
                'window_days' => $this->input('filters.window_days') !== null && $this->input('filters.window_days') !== ''
                    ? (int) $this->input('filters.window_days')
                    : (int) config('messaging.campaigns.holiday_order_window_days', 3),
            ],
            default => null,
        };

        $variables = [];

        foreach ((array) $this->input('variables', []) as $number => $value) {
            if (is_numeric($number) && is_string($value) && trim($value) !== '') {
                $variables[(string) (int) $number] = trim(preg_replace('/\s+/u', ' ', $value));
            }
        }

        return [
            'name' => trim((string) $this->input('name')),
            'holiday_id' => (int) $this->input('holiday_id'),
            'message_template_id' => $this->input('message_template_id') ? (int) $this->input('message_template_id') : null,
            'variables' => $variables ?: null,
            'product_id' => $this->input('product_id') ? (int) $this->input('product_id') : null,
            'link_url' => $this->filled('link_url') ? trim((string) $this->input('link_url')) : null,
            'days_before' => (int) $this->input('days_before'),
            'send_time' => (string) $this->input('send_time'),
            'repeats_yearly' => $this->boolean('repeats_yearly'),
            'audience_type' => $type,
            'audience_filters' => $filters,
        ];
    }
}
