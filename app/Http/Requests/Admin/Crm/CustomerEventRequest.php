<?php

namespace App\Http\Requests\Admin\Crm;

use App\Enums\Relationship;
use App\Support\Crm\EventOccurrence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A special day entered or corrected by an admin in the CRM. */
class CustomerEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_events');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_recurring' => $this->boolean('is_recurring'),
            'reminder_enabled' => $this->boolean('reminder_enabled'),
            'marketing_enabled' => $this->boolean('marketing_enabled'),
        ]);
    }

    public function rules(): array
    {
        return [
            'event_type_id' => ['required', 'integer', Rule::exists('event_types', 'id')->where('is_active', true)],
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'relationship' => ['nullable', Rule::in(Relationship::values())],
            'event_day' => ['required', 'integer', 'between:1,31'],
            'event_month' => ['required', 'integer', 'between:1,12'],
            'is_recurring' => ['boolean'],
            'event_year' => ['nullable', 'integer', 'between:1900,2200', 'required_if:is_recurring,false'],
            'reminder_enabled' => ['boolean'],
            'marketing_enabled' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['event_day', 'event_month', 'event_year'])) {
                    return;
                }

                $year = $this->boolean('is_recurring') ? null : (int) $this->input('event_year');

                if (! EventOccurrence::isValidDate((int) $this->input('event_month'), (int) $this->input('event_day'), $year)) {
                    $validator->errors()->add('event_day', 'Belə tarix yoxdur.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'event_type_id' => 'Münasibət',
            'recipient_name' => 'Ad',
            'relationship' => 'Yaxınlıq',
            'event_day' => 'Gün',
            'event_month' => 'Ay',
            'event_year' => 'İl',
            'notes' => 'Qeyd',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute mütləqdir.',
            'event_year.required_if' => 'Bir dəfəlik tarix üçün ili yazın.',
            'between' => ':attribute düzgün deyil.',
            'exists' => ':attribute siyahıdan seçilməlidir.',
            'in' => ':attribute siyahıdan seçilməlidir.',
            'max' => ':attribute çox uzundur.',
            'integer' => ':attribute rəqəm olmalıdır.',
        ];
    }
}
