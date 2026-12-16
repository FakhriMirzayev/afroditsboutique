<?php

namespace App\Http\Requests\Admin\Crm;

use App\Enums\Channel;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Support\Phone\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding or editing a customer in the CRM. */
class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('edit_customers');
    }

    public function rules(): array
    {
        /** @var Customer|null $customer */
        $customer = $this->route('customer');

        return [
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => [
                'required',
                'string',
                'max:40',
                function (string $attribute, mixed $value, Closure $fail) use ($customer) {
                    $phone = is_string($value) ? PhoneNumber::tryParse($value) : null;

                    if ($phone === null) {
                        $fail('Mobil nömrə düzgün deyil. Məsələn: 050 123 45 67.');

                        return;
                    }

                    $taken = Customer::query()
                        ->where('phone_e164', $phone->e164())
                        ->when($customer, fn ($query) => $query->whereKeyNot($customer->getKey()))
                        ->exists();

                    if ($taken) {
                        $fail('Bu nömrə ilə müştəri artıq var.');
                    }
                },
            ],
            'whatsapp' => [
                'nullable',
                'string',
                'max:40',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && ! PhoneNumber::isValid($value)) {
                        $fail('WhatsApp nömrəsi düzgün deyil.');
                    }
                },
            ],
            'email' => ['nullable', 'email', 'max:191'],
            'address' => ['nullable', 'string', 'max:500'],
            'preferred_channel' => ['required', Rule::in(array_column(Channel::cases(), 'value'))],
            'status' => [
                Rule::requiredIf($customer !== null),
                Rule::in([CustomerStatus::Active->value, CustomerStatus::Blocked->value]),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'full_name' => 'Ad',
            'phone' => 'Mobil nömrə',
            'whatsapp' => 'WhatsApp nömrəsi',
            'email' => 'Email',
            'address' => 'Ünvan',
            'preferred_channel' => 'Əlaqə kanalı',
            'status' => 'Status',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute mütləqdir.',
            'max' => ':attribute çox uzundur.',
            'email' => 'Email ünvanı düzgün deyil.',
            'in' => ':attribute siyahıdan seçilməlidir.',
        ];
    }

    /** @return array<string, mixed> attributes for the Customer model */
    public function customerAttributes(): array
    {
        $whatsapp = $this->filled('whatsapp') ? PhoneNumber::parse($this->string('whatsapp')->toString())->e164() : null;
        $phone = PhoneNumber::parse($this->string('phone')->toString())->e164();

        $attributes = [
            'full_name' => trim($this->string('full_name')->toString()),
            'phone_e164' => $phone,
            // The same number twice is just "WhatsApp on the main number".
            'whatsapp_e164' => $whatsapp === $phone ? null : $whatsapp,
            'email' => $this->filled('email') ? trim($this->string('email')->toString()) : null,
            'address' => $this->filled('address') ? trim($this->string('address')->toString()) : null,
            'preferred_channel' => $this->string('preferred_channel')->toString(),
        ];

        if ($this->has('status')) {
            $attributes['status'] = $this->string('status')->toString();
        }

        return $attributes;
    }
}
