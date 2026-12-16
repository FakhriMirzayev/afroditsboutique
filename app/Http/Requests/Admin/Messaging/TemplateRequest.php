<?php

namespace App\Http\Requests\Admin\Messaging;

use App\Enums\TemplateCategory;
use App\Enums\TemplateHeader;
use App\Enums\TemplatePurpose;
use App\Enums\VariableSource;
use App\Models\MessageTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A WhatsApp template. The checks follow Meta's rules so a template is not
 * rejected for form reasons: variables {{1}}, {{2}} ... in order, the body
 * does not start or end with a variable, an example for every variable.
 *
 * After Meta approved a template its text is fixed: only the purpose and
 * where each variable's value comes from can change here.
 */
class TemplateRequest extends FormRequest
{
    public const MAX_VARIABLES = 10;

    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('manage_templates');
    }

    public function template(): ?MessageTemplate
    {
        $template = $this->route('template');

        return $template instanceof MessageTemplate ? $template : null;
    }

    /** Text fields can change (new template, draft or rejected). */
    public function contentEditable(): bool
    {
        return $this->template() === null || $this->template()->isEditable();
    }

    public function rules(): array
    {
        $rules = [
            'purpose' => ['required', Rule::enum(TemplatePurpose::class)],
            'variables' => ['nullable', 'array'],
            'variables.*.source' => ['nullable', Rule::enum(VariableSource::class)],
            'variables.*.example' => ['nullable', 'string', 'max:100'],
            'variables.*.fallback' => ['nullable', 'string', 'max:100'],
        ];

        if (! $this->contentEditable()) {
            return $rules;
        }

        return $rules + [
            'name' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('message_templates', 'name')
                    ->where('language', (string) $this->input('language'))
                    ->ignore($this->template()?->getKey()),
            ],
            'language' => ['required', Rule::in(array_keys(MessageTemplate::LANGUAGES))],
            'category' => ['required', Rule::enum(TemplateCategory::class)],
            'header_type' => ['required', Rule::enum(TemplateHeader::class)],
            'header_text' => ['nullable', 'required_if:header_type,text', 'string', 'max:60', 'not_regex:/\{\{|\}\}/'],
            'header_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'body' => ['required', 'string', 'max:1024'],
            'footer' => ['nullable', 'string', 'max:60', 'not_regex:/\{\{|\}\}/'],
            'url_button_text' => ['nullable', 'required_with:url_button_url', 'string', 'max:25'],
            'url_button_url' => ['nullable', 'required_with:url_button_text', 'string', 'max:2000'],
            'url_button_example' => ['nullable', 'string', 'max:2000'],
            'opt_out_text' => ['nullable', 'string', 'max:25'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $purpose = TemplatePurpose::tryFrom((string) $this->input('purpose'));
            $body = $this->contentEditable() ? (string) $this->input('body') : (string) $this->template()?->body;
            $numbers = MessageTemplate::variablesIn($body);

            if ($this->contentEditable()) {
                $this->checkBody($validator, $body, $numbers);
                $this->checkHeaderAndButtons($validator, $purpose);
            }

            $allowed = $purpose ? VariableSource::for($purpose) : [];

            foreach ($numbers as $number) {
                $source = VariableSource::tryFrom((string) $this->input("variables.{$number}.source"));

                if (! $source || ! in_array($source, $allowed, true)) {
                    $validator->errors()->add("variables.{$number}.source", '{{' . $number . '}} üçün dəyərin mənbəyini seçin.');
                }

                if ($this->contentEditable() && trim((string) $this->input("variables.{$number}.example")) === '') {
                    $validator->errors()->add("variables.{$number}.example", '{{' . $number . '}} üçün nümunə yazın — Meta şablonu nümunə ilə yoxlayır.');
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'name' => 'Ad',
            'language' => 'Dil',
            'category' => 'Kateqoriya',
            'purpose' => 'Təyinat',
            'header_type' => 'Başlıq',
            'header_text' => 'Başlıq mətni',
            'header_image' => 'Nümunə şəkil',
            'body' => 'Mətn',
            'footer' => 'Alt yazı',
            'url_button_text' => 'Düymənin mətni',
            'url_button_url' => 'Düymənin linki',
            'url_button_example' => 'Linkin nümunəsi',
            'opt_out_text' => 'İmtina düyməsi',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute yazılmalıdır.',
            'required_if' => ':attribute yazılmalıdır.',
            'required_with' => ':attribute yazılmalıdır.',
            'max' => ':attribute çox uzundur (ən çox :max simvol).',
            'name.regex' => 'Ad yalnız kiçik latın hərfləri, rəqəm və «_» ola bilər (məs. bayram_8_mart).',
            'name.unique' => 'Bu adla və dildə şablon artıq var.',
            'not_regex' => ':attribute-da dəyişən ({{1}}) ola bilməz.',
            'header_image.mimes' => 'Şəkil JPG və ya PNG olmalıdır.',
            'header_image.max' => 'Şəkil 5 MB-dan böyük olmamalıdır.',
            'in' => ':attribute düzgün seçilməyib.',
            'enum' => ':attribute düzgün seçilməyib.',
        ];
    }

    /** @return array<string, mixed> */
    public function templateAttributes(): array
    {
        $purpose = TemplatePurpose::from((string) $this->input('purpose'));
        $template = $this->template();
        $body = $this->contentEditable()
            ? (string) preg_replace('/\{\{\s*(\d+)\s*\}\}/', '{{$1}}', (string) $this->text('body'))
            : (string) $template?->body;
        $variables = [];

        foreach (MessageTemplate::variablesIn((string) $body) as $number) {
            $variables[(string) $number] = [
                'source' => (string) $this->input("variables.{$number}.source"),
                'example' => $this->contentEditable()
                    ? $this->text("variables.{$number}.example")
                    : $template?->variable($number)['example'],
                'fallback' => $this->text("variables.{$number}.fallback"),
            ];
        }

        $attributes = ['purpose' => $purpose, 'variables' => $variables];

        if (! $this->contentEditable()) {
            return $attributes;
        }

        $buttons = [];

        if ($this->text('url_button_text') !== null && $this->text('url_button_url') !== null) {
            $buttons[] = array_filter([
                'type' => 'url',
                'text' => $this->text('url_button_text'),
                'url' => $this->text('url_button_url'),
                'example' => str_contains((string) $this->text('url_button_url'), '{{1}}') ? $this->text('url_button_example') : null,
            ], fn ($value) => $value !== null);
        }

        if ($this->text('opt_out_text') !== null) {
            $buttons[] = ['type' => 'opt_out', 'text' => $this->text('opt_out_text')];
        }

        $header = TemplateHeader::from((string) $this->input('header_type'));

        return $attributes + [
            'name' => (string) $this->input('name'),
            'language' => (string) $this->input('language'),
            'category' => TemplateCategory::from((string) $this->input('category')),
            'header_type' => $header,
            'header_text' => $header === TemplateHeader::Text ? $this->text('header_text') : null,
            'body' => $body,
            'footer' => $this->text('footer'),
            'buttons' => $buttons,
        ];
    }

    /** @param list<int> $numbers */
    private function checkBody(Validator $validator, string $body, array $numbers): void
    {
        $withoutVariables = (string) preg_replace('/\{\{\s*\d+\s*\}\}/', '', $body);

        if (str_contains($withoutVariables, '{{') || str_contains($withoutVariables, '}}')) {
            $validator->errors()->add('body', 'Dəyişənləri {{1}}, {{2}} şəklində yazın.');

            return;
        }

        if ($numbers !== [] && $numbers !== range(1, count($numbers))) {
            $validator->errors()->add('body', 'Dəyişənlər 1-dən başlayaraq ardıcıl olmalıdır: {{1}}, {{2}}, {{3}} ...');
        }

        if (count($numbers) > self::MAX_VARIABLES) {
            $validator->errors()->add('body', 'Ən çox ' . self::MAX_VARIABLES . ' dəyişən ola bilər.');
        }

        $trimmed = trim($body);

        if (preg_match('/^\{\{\s*\d+\s*\}\}/', $trimmed) || preg_match('/\{\{\s*\d+\s*\}\}[\s.!?,]*$/u', $trimmed)) {
            $validator->errors()->add('body', 'Mətn dəyişənlə başlaya və ya bitə bilməz — Meta belə şablonu rədd edir.');
        }

        if (preg_match('/\}\}\s*\{\{/', $body)) {
            $validator->errors()->add('body', 'İki dəyişən arasında mətn olmalıdır.');
        }
    }

    private function checkHeaderAndButtons(Validator $validator, ?TemplatePurpose $purpose): void
    {
        $header = TemplateHeader::tryFrom((string) $this->input('header_type'));

        if ($header === TemplateHeader::Image && $purpose === TemplatePurpose::Reminder) {
            $validator->errors()->add('header_type', 'Xatırlatma şablonunda şəkil başlığı olmur — şəkil yalnız kampaniya şablonunda.');
        }

        $url = $this->text('url_button_url');

        if ($url === null) {
            return;
        }

        $dynamic = str_contains($url, '{{');

        if ($dynamic && ! preg_match('/^[^{}]+\{\{1\}\}$/', $url)) {
            $validator->errors()->add('url_button_url', 'Dəyişən yalnız linkin sonunda ola bilər: https://sizin-sayt.az/{{1}}');

            return;
        }

        if (! $this->isHttpsUrl($dynamic ? str_replace('{{1}}', 'x', $url) : $url)) {
            $validator->errors()->add('url_button_url', 'Linki https:// ilə tam yazın.');
        }

        if ($dynamic && $purpose !== TemplatePurpose::Campaign) {
            $validator->errors()->add('url_button_url', 'Dəyişənli link yalnız kampaniya şablonunda olur (kampaniyanın məhsul linki).');
        }

        if ($dynamic) {
            $example = $this->text('url_button_example');
            $base = (string) strstr($url, '{{1}}', true);

            if ($example === null || ! $this->isHttpsUrl($example) || ! str_starts_with($example, $base) || strlen($example) <= strlen($base)) {
                $validator->errors()->add('url_button_example', 'Nümunə linki yazın: ' . $base . '… ilə başlayan tam ünvan.');
            }
        }
    }

    private function isHttpsUrl(string $url): bool
    {
        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    private function text(string $key): ?string
    {
        $value = $this->input($key);

        if (! is_string($value)) {
            return null;
        }

        $value = trim(str_replace("\r\n", "\n", $value));

        return $value === '' ? null : $value;
    }
}
