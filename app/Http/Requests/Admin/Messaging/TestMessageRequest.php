<?php

namespace App\Http\Requests\Admin\Messaging;

use App\Models\MessageTemplate;
use App\Models\WhatsAppSettings;
use App\Support\Phone\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** A test message: only to a saved test number, only with an approved template. */
class TestMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $admin = $this->user('admin');

        return (bool) ($admin?->can('manage_settings') || $admin?->can('send_campaigns'));
    }

    public function rules(): array
    {
        return [
            'to' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    $number = PhoneNumber::tryParse(is_string($value) ? $value : null);

                    if (! $number || ! WhatsAppSettings::current()->isTestNumber($number)) {
                        $fail('Test mesajı yalnız inteqrasiya səhifəsində yazılmış test nömrələrinə göndərilir.');
                    }
                },
            ],
            'template_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) {
                    $template = MessageTemplate::query()->find((int) $value);

                    if (! $template || ! $template->isUsable()) {
                        $fail('Meta-nın təsdiqlədiyi şablon seçin.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'to.required' => 'Test nömrəsini seçin.',
        ];
    }

    public function number(): PhoneNumber
    {
        return PhoneNumber::parse((string) $this->input('to'));
    }
}
