<?php

namespace App\Services\Messaging;

use Illuminate\Http\Client\Response;

/** An error answer from the Graph API, as Meta sent it. */
final class ApiError
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?int $code,
        public readonly ?int $subcode,
        public readonly string $message,
        public readonly ?string $details,
        public readonly ?int $httpStatus,
        public readonly array $raw = [],
    ) {
    }

    public static function fromResponse(Response $response): self
    {
        $json = $response->json();
        $error = is_array($json) && is_array($json['error'] ?? null) ? $json['error'] : [];

        return new self(
            isset($error['code']) && is_numeric($error['code']) ? (int) $error['code'] : null,
            isset($error['error_subcode']) && is_numeric($error['error_subcode']) ? (int) $error['error_subcode'] : null,
            is_string($error['message'] ?? null) ? $error['message'] : 'HTTP ' . $response->status(),
            is_string($error['error_data']['details'] ?? null) ? $error['error_data']['details'] : (is_string($error['error_user_msg'] ?? null) ? $error['error_user_msg'] : null),
            $response->status(),
            is_array($json) ? $json : ['body' => mb_substr($response->body(), 0, 2000)],
        );
    }

    /** One line for the panel: "131026 — Message undeliverable: details". */
    public function summary(): string
    {
        $text = $this->message . ($this->details && ! str_contains($this->message, $this->details) ? ': ' . $this->details : '');

        return mb_substr(($this->code !== null ? $this->code . ' — ' : '') . $text, 0, 500);
    }
}
