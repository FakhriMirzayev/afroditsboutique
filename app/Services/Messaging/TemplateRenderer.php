<?php

namespace App\Services\Messaging;

/**
 * Turns a template (MessageTemplate::snapshot()) and the values of its
 * variables into the exact Cloud API request body, and into readable text
 * for previews and the message history.
 */
final class TemplateRenderer
{
    // Meta refuses parameters with line breaks, tabs or long runs of spaces.
    private const MAX_PARAMETER_LENGTH = 250;

    // Payload of the marketing opt-out quick reply, recognised by the webhook.
    public const OPT_OUT_PAYLOAD = 'OPT_OUT';

    /**
     * @param array<string, mixed> $snapshot
     * @param array<int, string> $values variable number => text
     * @return array<string, mixed>
     */
    public function payload(array $snapshot, array $values, string $toDigits, ?string $urlSuffix = null, ?string $headerMediaId = null): array
    {
        $components = [];

        if (($snapshot['header_type'] ?? 'none') === 'image' && $headerMediaId !== null) {
            $components[] = [
                'type' => 'header',
                'parameters' => [['type' => 'image', 'image' => ['id' => $headerMediaId]]],
            ];
        }

        $numbers = $this->numbers((string) ($snapshot['body'] ?? ''));

        if ($numbers !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    fn (int $number) => ['type' => 'text', 'text' => self::clean((string) ($values[$number] ?? ''))],
                    $numbers
                ),
            ];
        }

        foreach (array_values($snapshot['buttons'] ?? []) as $index => $button) {
            $type = $button['type'] ?? null;

            if ($type === 'url' && $urlSuffix !== null && str_contains((string) ($button['url'] ?? ''), '{{1}}')) {
                $components[] = [
                    'type' => 'button',
                    'sub_type' => 'url',
                    'index' => (string) $index,
                    'parameters' => [['type' => 'text', 'text' => $urlSuffix]],
                ];
            }

            if ($type === 'opt_out') {
                $components[] = [
                    'type' => 'button',
                    'sub_type' => 'quick_reply',
                    'index' => (string) $index,
                    'parameters' => [['type' => 'payload', 'payload' => self::OPT_OUT_PAYLOAD]],
                ];
            }
        }

        $template = [
            'name' => (string) $snapshot['name'],
            'language' => ['code' => (string) $snapshot['language']],
        ];

        if ($components !== []) {
            $template['components'] = $components;
        }

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $toDigits,
            'type' => 'template',
            'template' => $template,
        ];
    }

    /**
     * The message as the customer reads it: header, body, footer, buttons.
     *
     * @param array<string, mixed> $snapshot
     * @param array<int, string> $values
     */
    public function preview(array $snapshot, array $values, ?string $urlSuffix = null): string
    {
        $parts = [];

        if (($snapshot['header_type'] ?? 'none') === 'text' && filled($snapshot['header_text'] ?? null)) {
            $parts[] = (string) $snapshot['header_text'];
        } elseif (($snapshot['header_type'] ?? 'none') === 'image') {
            $parts[] = '[Şəkil]';
        }

        $parts[] = $this->fill((string) ($snapshot['body'] ?? ''), $values);

        if (filled($snapshot['footer'] ?? null)) {
            $parts[] = (string) $snapshot['footer'];
        }

        foreach (array_values($snapshot['buttons'] ?? []) as $button) {
            $text = (string) ($button['text'] ?? '');

            if (($button['type'] ?? null) === 'url') {
                $url = (string) ($button['url'] ?? '');
                $url = $urlSuffix !== null ? str_replace('{{1}}', $urlSuffix, $url) : $url;
                $parts[] = '[' . $text . '] ' . $url;
            } elseif ($text !== '') {
                $parts[] = '[' . $text . ']';
            }
        }

        return implode("\n\n", $parts);
    }

    /** @param array<int, string> $values */
    public function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn (array $match) => array_key_exists((int) $match[1], $values) ? self::clean((string) $values[(int) $match[1]]) : $match[0],
            $text
        );
    }

    public static function clean(string $value): string
    {
        $value = (string) preg_replace('/[\r\n\t]+/u', ' ', $value);
        $value = (string) preg_replace('/ {2,}/u', ' ', $value);

        return mb_substr(trim($value), 0, self::MAX_PARAMETER_LENGTH);
    }

    /** @return list<int> */
    private function numbers(string $body): array
    {
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body, $matches);

        $numbers = array_values(array_unique(array_map('intval', $matches[1] ?? [])));
        sort($numbers);

        return $numbers;
    }
}
