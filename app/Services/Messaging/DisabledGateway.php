<?php

namespace App\Services\Messaging;

/** Used while WhatsApp is not connected or switched off: sends nothing. */
final class DisabledGateway implements Gateway
{
    public function isReady(): bool
    {
        return false;
    }

    public function send(array $payload): SendOutcome
    {
        return SendOutcome::notSent('WhatsApp inteqrasiyası aktiv deyil.');
    }

    public function uploadMedia(string $path, string $mime): MediaUpload
    {
        return MediaUpload::failed('WhatsApp inteqrasiyası aktiv deyil.');
    }
}
