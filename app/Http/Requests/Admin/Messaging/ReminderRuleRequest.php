<?php

namespace App\Http\Requests\Admin\Messaging;

use App\Enums\TemplatePurpose;
use App\Models\MessageTemplate;
use App\Models\ReminderRule;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** A reminder rule: one per special-day type, plus at most one for all types. */
class ReminderRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_reminder_rules');
    }

    public function rules(): array
    {
        $rule = $this->route('rule');

        return [
            'event_type_id' => [
                'nullable',
                'integer',
                'exists:event_types,id',
                function (string $attribute, mixed $value, Closure $fail) use ($rule) {
                    $taken = ReminderRule::query()
                        ->when($value, fn ($query) => $query->where('event_type_id', (int) $value), fn ($query) => $query->whereNull('event_type_id'))
                        ->when($rule instanceof ReminderRule, fn ($query) => $query->whereKeyNot($rule->getKey()))
                        ->exists();

                    if ($taken) {
                        $fail('Bu xüsusi gün növü üçün qayda artıq var — onu düzəldin.');
                    }
                },
            ],
            'days_before' => ['required', 'integer', 'min:0', 'max:' . ReminderRule::MAX_DAYS_BEFORE],
            'send_time' => ['required', 'date_format:H:i'],
            'message_template_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) {
                    $template = MessageTemplate::query()->find((int) $value);

                    if (! $template || $template->purpose !== TemplatePurpose::Reminder) {
                        $fail('Xatırlatma üçün yazılmış şablon seçin.');
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->boolean('is_active')) {
                return;
            }

            $template = MessageTemplate::query()->find((int) $this->input('message_template_id'));

            if (! $template || ! $template->isUsable()) {
                $validator->errors()->add('is_active', 'Qaydanı aktiv etmək üçün Meta-nın təsdiqlədiyi şablon lazımdır. Hələlik söndürülmüş saxlayın.');
            } elseif (! $template->hasAllSources()) {
                $validator->errors()->add('is_active', 'Şablonun dəyişənlərinin mənbəyi seçilməyib («Şablonlar» bölməsində).');
            }
        });
    }

    public function messages(): array
    {
        return [
            'days_before.required' => 'Neçə gün əvvəl göndəriləcəyini yazın.',
            'days_before.min' => 'Gün sayı mənfi ola bilməz.',
            'days_before.max' => 'Ən çox ' . ReminderRule::MAX_DAYS_BEFORE . ' gün əvvəl.',
            'send_time.required' => 'Göndəriş saatını seçin.',
            'send_time.date_format' => 'Saatı SS:DD formatında yazın (məs. 10:00).',
            'message_template_id.required' => 'Şablon seçin.',
            'event_type_id.exists' => 'Xüsusi gün növü tapılmadı.',
        ];
    }

    /** @return array<string, mixed> */
    public function ruleAttributes(): array
    {
        return [
            'event_type_id' => $this->input('event_type_id') ? (int) $this->input('event_type_id') : null,
            'days_before' => (int) $this->input('days_before'),
            'send_time' => (string) $this->input('send_time'),
            'message_template_id' => (int) $this->input('message_template_id'),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
