<?php

namespace App\Services\Messaging;

/** The result of uploading an image to WhatsApp. */
final class MediaUpload
{
    private function __construct(
        public readonly ?string $id,
        public readonly ?string $error,
    ) {
    }

    public static function uploaded(string $id): self
    {
        return new self($id, null);
    }

    public static function failed(string $error): self
    {
        return new self(null, mb_substr($error, 0, 500));
    }

    public function ok(): bool
    {
        return $this->id !== null;
    }
}
