<?php

namespace App\Services\Messaging;

/**
 * Sends messages to WhatsApp. Resolved per use from the current settings
 * (AppServiceProvider): WhatsAppCloudGateway when the integration is
 * connected and switched on, DisabledGateway otherwise - which never sends
 * and never reports anything as sent.
 */
interface Gateway
{
    public function isReady(): bool;

    /** @param array<string, mixed> $payload the Cloud API request body */
    public function send(array $payload): SendOutcome;

    public function uploadMedia(string $path, string $mime): MediaUpload;
}
