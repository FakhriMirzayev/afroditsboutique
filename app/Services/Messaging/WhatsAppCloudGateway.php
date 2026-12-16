<?php

namespace App\Services\Messaging;

use App\Enums\SendFailure;
use Illuminate\Http\Client\ConnectionException;

/** The official WhatsApp Cloud API (Meta Graph API). */
final class WhatsAppCloudGateway implements Gateway
{
    public function __construct(
        private readonly WhatsAppClient $client,
        private readonly ErrorClassifier $classifier,
    ) {
    }

    public function isReady(): bool
    {
        return true;
    }

    public function send(array $payload): SendOutcome
    {
        try {
            $response = $this->client->sendMessage($payload);
        } catch (ConnectionException $e) {
            return SendOutcome::network($this->classifier->networkFailure($e->getMessage()), $e->getMessage());
        }

        $json = $response->json();
        $wamid = is_array($json) ? ($json['messages'][0]['id'] ?? null) : null;

        if ($response->successful() && is_string($wamid) && $wamid !== '') {
            return SendOutcome::accepted($wamid, $json);
        }

        if ($response->successful()) {
            // 200 without a message id: Meta's answer does not say what happened.
            return SendOutcome::network(SendFailure::Unknown, 'Meta cavabında mesaj ID-si yoxdur: ' . mb_substr($response->body(), 0, 300));
        }

        $error = ApiError::fromResponse($response);

        return SendOutcome::rejected($error, $this->classifier->classify($error->code, $error->httpStatus));
    }

    public function uploadMedia(string $path, string $mime): MediaUpload
    {
        if (! is_file($path) || ! is_readable($path)) {
            return MediaUpload::failed('Şəkil faylı tapılmadı.');
        }

        try {
            $response = $this->client->uploadMedia((string) file_get_contents($path), basename($path), $mime);
        } catch (ConnectionException $e) {
            return MediaUpload::failed('Şəbəkə xətası: ' . $e->getMessage());
        }

        $id = $response->json('id');

        return $response->successful() && is_string($id) && $id !== ''
            ? MediaUpload::uploaded($id)
            : MediaUpload::failed(ApiError::fromResponse($response)->summary());
    }
}
