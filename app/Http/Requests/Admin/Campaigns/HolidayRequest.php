<?php

namespace App\Http\Requests\Admin\Campaigns;

use App\Enums\HolidayDateType;
use App\Models\Holiday;
use App\Support\Crm\EventOccurrence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class HolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_campaigns');
    }

    public function rules(): array
    {
        $holiday = $this->route('holiday');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('holidays', 'name')->ignore($holiday instanceof Holiday ? $holiday->getKey() : null)],
            'date_type' => ['required', Rule::enum(HolidayDateType::class)],
            'month' => ['nullable', 'required_if:date_type,fixed', 'integer', 'between:1,12'],
            'day' => ['nullable', 'required_if:date_type,fixed', 'integer', 'between:1,31'],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('date_type') !== HolidayDateType::Fixed->value) {
                return;
            }

            if (! EventOccurrence::isValidDate((int) $this->input('month'), (int) $this->input('day'))) {
                $validator->errors()->add('day', 'Bu ayda belə gün yoxdur.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Bayramın adını yazın.',
            'name.unique' => 'Bu adda bayram artıq var.',
            'name.max' => 'Ad çox uzundur.',
            'month.required_if' => 'Ayı seçin.',
            'day.required_if' => 'Günü seçin.',
            'note.max' => 'Qeyd çox uzundur.',
        ];
    }

    /** @return array<string, mixed> */
    public function holidayAttributes(): array
    {
        $fixed = $this->input('date_type') === HolidayDateType::Fixed->value;
        $note = trim((string) $this->input('note'));

        return [
            'name' => trim((string) $this->input('name')),
            'date_type' => HolidayDateType::from((string) $this->input('date_type')),
            'month' => $fixed ? (int) $this->input('month') : null,
            'day' => $fixed ? (int) $this->input('day') : null,
            'is_active' => $this->boolean('is_active'),
            'note' => $note === '' ? null : $note,
        ];
    }
}
