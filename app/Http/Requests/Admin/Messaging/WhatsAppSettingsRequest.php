<?php

namespace App\Http\Requests\Admin\Messaging;

use App\Support\Phone\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Admin → WhatsApp → İnteqrasiya. Secrets left empty keep their saved value. */
class WhatsAppSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_settings');
    }

    public function rules(): array
    {
        $numericId = ['nullable', 'string', 'max:40', 'regex:/^\d+$/'];

        return [
            'phone_number_id' => $numericId,
            'waba_id' => $numericId,
            'app_id' => $numericId,
            'access_token' => ['nullable', 'string', 'max:2000', 'regex:/^\S+$/'],
            'app_secret' => ['nullable', 'string', 'max:200', 'regex:/^\S+$/'],
            'api_version' => ['nullable', 'string', 'regex:/^v\d{1,2}\.\d$/'],
            'rate_per_minute' => ['required', 'integer', 'min:1', 'max:1000'],
            'daily_limit' => ['required', 'integer', 'min:0', 'max:10000000'],
            'marketing_gap_days' => ['required', 'integer', 'min:0', 'max:30'],
            'test_numbers' => [
                'nullable',
                'string',
                'max:1000',
                function (string $attribute, mixed $value, Closure $fail) {
                    foreach ($this->lines((string) $value) as $line) {
                        if (! PhoneNumber::isValid($line)) {
                            $fail('Test nömrəsi düzgün deyil: «' . $line . '». Azərbaycan mobil nömrəsi yazın, məs. +994 50 123 45 67.');
                        }
                    }

                    if (count($this->lines((string) $value)) > 10) {
                        $fail('Ən çox 10 test nömrəsi yazmaq olar.');
                    }
                },
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'phone_number_id' => 'Phone number ID',
            'waba_id' => 'WhatsApp Business Account ID',
            'app_id' => 'App ID',
            'access_token' => 'Access token',
            'app_secret' => 'App Secret',
            'api_version' => 'Graph API versiyası',
            'rate_per_minute' => 'Dəqiqədə mesaj',
            'daily_limit' => '24 saatlıq limit',
            'marketing_gap_days' => 'Tezlik limiti',
            'test_numbers' => 'Test nömrələri',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute yazılmalıdır.',
            'integer' => ':attribute tam ədəd olmalıdır.',
            'min' => ':attribute ən azı :min olmalıdır.',
            'max' => ':attribute çox böyükdür.',
            'phone_number_id.regex' => 'Phone number ID yalnız rəqəmlərdən ibarətdir.',
            'waba_id.regex' => 'WABA ID yalnız rəqəmlərdən ibarətdir.',
            'app_id.regex' => 'App ID yalnız rəqəmlərdən ibarətdir.',
            'access_token.regex' => 'Access token-də boşluq olmamalıdır.',
            'app_secret.regex' => 'App Secret-də boşluq olmamalıdır.',
            'api_version.regex' => 'Versiyanı «v26.0» formatında yazın.',
        ];
    }

    /** @return list<string> normalised test numbers */
    public function testNumbers(): array
    {
        $numbers = [];

        foreach ($this->lines((string) $this->input('test_numbers')) as $line) {
            $number = PhoneNumber::tryParse($line);

            if ($number) {
                $numbers[$number->e164()] = $number->e164();
            }
        }

        return array_values($numbers);
    }

    /** @return list<string> */
    private function lines(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $value) ?: []), fn ($line) => $line !== ''));
    }
}
