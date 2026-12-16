<?php

namespace App\Http\Requests\Admin\Campaigns;

use App\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The date of a moving holiday in one year (e.g. Ramazan bayramı 2027). */
class HolidayDateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_campaigns');
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $holiday = $this->route('holiday');

            if ($validator->errors()->isNotEmpty() || ! $holiday instanceof Holiday) {
                return;
            }

            if ($holiday->dates()->where('year', $this->year())->exists()) {
                $validator->errors()->add('date', \App\Support\Crm\Calendar::ordinal($this->year()) . ' il üçün tarix artıq yazılıb — əvvəlcə onu silin.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Tarixi seçin.',
            'date.date_format' => 'Tarixi düzgün seçin.',
            'date.after_or_equal' => 'Tarix çox köhnədir.',
            'date.before_or_equal' => 'Tarix çox uzaqdır.',
        ];
    }

    public function year(): int
    {
        return (int) substr((string) $this->input('date'), 0, 4);
    }
}
