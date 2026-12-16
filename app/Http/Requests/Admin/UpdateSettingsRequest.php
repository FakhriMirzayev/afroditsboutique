<?php

namespace App\Http\Requests\Admin;

use App\Support\ShopInfo;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Admin → Parametrlər: the shop details shown on the storefront. */
class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_settings');
    }

    public function rules(): array
    {
        $phone = [
            'nullable',
            'string',
            'max:30',
            'regex:/^[0-9+()\s.\-]+$/',
            function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && ShopInfo::internationalDigits($value) === null) {
                    $fail('Nömrəni tam yazın, məsələn: +994 50 123 45 67.');
                }
            },
        ];

        return [
            'phone' => $phone,
            'whatsapp' => $phone,
            'instagram' => [
                'nullable',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && ShopInfo::instagramHandleFrom($value) === null) {
                        $fail('Instagram üçün istifadəçi adını (məs. @adınız) və ya profil linkini yazın.');
                    }
                },
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'working_hours' => ['nullable', 'string', 'max:500'],
            'announcement' => ['nullable', 'string', 'max:160'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'delivery_free_threshold' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'delivery_time_slots' => ['nullable', 'string', 'max:1000'],
            'delivery_note' => ['nullable', 'string', 'max:1000'],
            'first_order_enabled' => ['nullable', 'boolean'],
            'first_order_percent' => ['nullable', 'integer', 'min:1', 'max:90', 'required_if_accepted:first_order_enabled'],
            'first_order_min_total' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'phone' => 'Telefon',
            'whatsapp' => 'WhatsApp',
            'instagram' => 'Instagram',
            'address' => 'Ünvan',
            'working_hours' => 'İş saatları',
            'announcement' => 'Elan',
            'delivery_fee' => 'Çatdırılma haqqı',
            'delivery_free_threshold' => 'Pulsuz çatdırılma həddi',
            'delivery_time_slots' => 'Çatdırılma saatları',
            'delivery_note' => 'Çatdırılma şərtləri',
            'first_order_percent' => 'Endirim faizi',
            'first_order_min_total' => 'Minimum sifariş məbləği',
        ];
    }

    public function messages(): array
    {
        return [
            'max' => ':attribute çox uzundur (ən çox :max simvol).',
            'numeric' => ':attribute rəqəm olmalıdır.',
            'min' => ':attribute mənfi ola bilməz.',
            'delivery_fee.max' => 'Çatdırılma haqqı çox böyükdür.',
            'delivery_free_threshold.max' => 'Pulsuz çatdırılma həddi çox böyükdür.',
            'regex' => ':attribute yalnız rəqəm, boşluq, +, ( ) və - ola bilər.',
            'first_order_percent.required_if_accepted' => 'Endirimi aktiv etmək üçün faizi yazın (məs. 15).',
            'first_order_percent.min' => 'Endirim faizi ən azı 1 olmalıdır.',
            'first_order_percent.max' => 'Endirim faizi 90-dan çox ola bilməz.',
        ];
    }

    /** The value to store for a form field; empty means "not set". */
    public function settingValue(string $field): mixed
    {
        $value = $this->input($field);

        if ($field === 'delivery_time_slots') {
            $lines = preg_split('/\R/', (string) $value) ?: [];
            $slots = array_values(array_filter(array_map(fn ($line) => mb_substr(trim($line), 0, 60), $lines), fn ($line) => $line !== ''));

            return array_slice(array_values(array_unique($slots)), 0, 12);
        }

        if ($field === 'delivery_fee' || $field === 'delivery_free_threshold' || $field === 'first_order_min_total') {
            return $value === null || $value === '' ? null : round((float) $value, 2);
        }

        if ($field === 'first_order_enabled') {
            return $this->boolean($field);
        }

        if ($field === 'first_order_percent') {
            return $value === null || $value === '' ? null : (int) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim(str_replace("\r\n", "\n", $value));

        return $value === '' ? null : $value;
    }
}
