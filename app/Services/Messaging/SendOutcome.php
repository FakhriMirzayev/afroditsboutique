<?php

namespace App\Services\Messaging;

use App\Enums\SendFailure;

/** What happened to one send request. */
final class SendOutcome
{
    public const ACCEPTED = 'accepted';
    public const REJECTED = 'rejected';
    public const NOT_SENT = 'not_sent';

    /** @param array<string, mixed>|null $response */
    private function __construct(
        public readonly string $type,
        public readonly ?string $providerMessageId = null,
        public readonly ?SendFailure $failure = null,
        public readonly ?ApiError $error = null,
        public readonly ?array $response = null,
        public readonly ?string $detail = null,
    ) {
    }

    /** Meta accepted the message and returned its wamid. */
    public static function accepted(string $wamid, array $response): self
    {
        return new self(self::ACCEPTED, $wamid, response: $response);
    }

    /** Meta answered with an error. */
    public static function rejected(ApiError $error, SendFailure $failure): self
    {
        return new self(self::REJECTED, failure: $failure, error: $error, response: $error->raw, detail: $error->summary());
    }

    /** No answer from Meta: a network error before or after the request left. */
    public static function network(SendFailure $failure, string $detail): self
    {
        return new self(self::REJECTED, failure: $failure, detail: mb_substr($detail, 0, 500));
    }

    /** Nothing was sent at all (integration switched off). */
    public static function notSent(string $detail): self
    {
        return new self(self::NOT_SENT, detail: $detail);
    }

    public function isAccepted(): bool
    {
        return $this->type === self::ACCEPTED;
    }
}
