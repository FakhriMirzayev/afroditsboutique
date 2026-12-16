<?php

namespace App\Http\Requests;

use App\Enums\Relationship;
use App\Support\BusinessClock;
use App\Support\Crm\EventOccurrence;
use App\Support\Phone\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        return [

            'customer_name' => [
                'required',
                'string',
                'max:255',
            ],

            // Any common way of writing an Azerbaijani mobile number; it is
            // stored normalised as +994XXXXXXXXX (App\Support\Phone\PhoneNumber).
            'customer_phone' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! is_string($value) || ! PhoneNumber::isValid($value)) {
                        $fail('Telefon nömrəsi düzgün formatda deyil.');
                    }
                },
            ],

            'recipient_name' => [
                'nullable',
                'string',
                'max:255',
            ],

            'recipient_phone' => [
                'nullable',
                'string',
                'max:30',
            ],

            'delivery_address' => [
                'required',
                'string',
                'max:500',
            ],

            // "Today" is the shop's own date (Asia/Baku), not the server's.
            'delivery_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . BusinessClock::today()->toDateString(),
            ],

            'delivery_time' => [
                'required',
                'string',
                'max:100',
            ],

            'card_message' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'items' => [
                'required',
                'array',
                'min:1',
                'max:50',
            ],

            'items.*.id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
            ],

            'items.*.qty' => [
                'required',
                'integer',
                'min:1',
                'max:99',
            ],

            /*
             | Optional "which special day is this for?" block. Every field is
             | optional, so the old checkout payload keeps working unchanged.
             */
            'occasion' => ['nullable', 'array'],

            'occasion.event_type_id' => [
                'nullable',
                'integer',
                'required_with:occasion.month,occasion.day',
                Rule::exists('event_types', 'id')->where('is_active', true),
            ],

            'occasion.recipient_name' => ['nullable', 'string', 'max:150'],

            'occasion.relationship' => ['nullable', Rule::in(Relationship::values())],

            'occasion.month' => ['nullable', 'integer', 'between:1,12', 'required_with:occasion.day'],

            'occasion.day' => ['nullable', 'integer', 'between:1,31', 'required_with:occasion.month'],

            'occasion.is_recurring' => ['nullable', 'boolean'],

            'consents' => ['nullable', 'array'],

            'consents.event_reminders' => ['nullable', 'boolean'],

            'consents.marketing' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $month = $this->input('occasion.month');
                $day = $this->input('occasion.day');

                if ($validator->errors()->hasAny(['occasion.month', 'occasion.day']) || ! $month || ! $day) {
                    return;
                }

                // 30 February is rejected; 29 February is fine for a yearly event.
                if (! EventOccurrence::isValidDate((int) $month, (int) $day)) {
                    $validator->errors()->add('occasion.day', 'Belə tarix yoxdur.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            // Shown next to the checkout fields, so they are in Azerbaijani.
            'required' => 'Bu xananı doldurun.',
            'string' => 'Yanlış dəyər.',
            'integer' => 'Yanlış dəyər.',
            'boolean' => 'Yanlış dəyər.',
            'array' => 'Yanlış dəyər.',
            'max' => 'Mətn çox uzundur.',
            'date' => 'Tarixi seçin.',
            'items.max' => 'Bir sifarişdə ən çox 50 məhsul ola bilər.',
            'items.*.qty.min' => 'Miqdar ən azı 1 olmalıdır.',
            'items.*.qty.max' => 'Bir məhsuldan ən çox 99 ədəd sifariş etmək olar.',
            'occasion.relationship.in' => 'Siyahıdan seçin.',
            'occasion.month.between' => 'Ayı siyahıdan seçin.',
            'occasion.day.between' => 'Günü siyahıdan seçin.',
            'delivery_date.after_or_equal' => 'Çatdırılma tarixi bugündən əvvəl ola bilməz.',
            'delivery_date.date_format' => 'Çatdırılma tarixini seçin.',
            'items.required' => 'Səbət boşdur.',
            'items.min' => 'Ən azı 1 məhsul seçilməlidir.',
            'items.*.id.exists' => 'Seçilmiş məhsul artıq satışda deyil.',
            'occasion.event_type_id.exists' => 'Seçilmiş xüsusi gün növü mövcud deyil.',
            'occasion.event_type_id.required_with' => 'Xüsusi günün növünü seçin.',
            'occasion.month.required_with' => 'Tarix üçün ayı da seçin.',
            'occasion.day.required_with' => 'Tarix üçün günü də seçin.',
        ];
    }
}
