<?php

namespace App\Services\Messaging;

use App\Models\WhatsAppSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the Graph API calls the shop uses. Every method returns
 * Meta's real response; network failures throw ConnectionException. The
 * access token is only ever put in the Authorization header.
 */
final class WhatsAppClient
{
    public function __construct(private readonly WhatsAppSettings $settings)
    {
    }

    /** @param array<string, mixed> $payload */
    public function sendMessage(array $payload): Response
    {
        return $this->http()->asJson()->post($this->url($this->settings->phone_number_id . '/messages'), $payload);
    }

    public function uploadMedia(string $contents, string $filename, string $mime): Response
    {
        return $this->http()
            ->attach('file', $contents, $filename, ['Content-Type' => $mime])
            ->post($this->url($this->settings->phone_number_id . '/media'), [
                'messaging_product' => 'whatsapp',
                'type' => $mime,
            ]);
    }

    /** The registered phone number as Meta sees it. */
    public function phoneNumber(): Response
    {
        return $this->http()->get($this->url((string) $this->settings->phone_number_id), [
            'fields' => 'display_phone_number,verified_name,quality_rating',
        ]);
    }

    /** The WhatsApp Business Account (checks the token can manage it). */
    public function account(): Response
    {
        return $this->http()->get($this->url((string) $this->settings->waba_id), [
            'fields' => 'id,name',
        ]);
    }

    public function templates(?string $after = null): Response
    {
        return $this->http()->get($this->url($this->settings->waba_id . '/message_templates'), array_filter([
            'fields' => 'id,name,language,status,category,components,rejected_reason',
            'limit' => 100,
            'after' => $after,
        ]));
    }

    /** @param array<string, mixed> $payload */
    public function createTemplate(array $payload): Response
    {
        return $this->http()->asJson()->post($this->url($this->settings->waba_id . '/message_templates'), $payload);
    }

    /** Re-submits an existing (e.g. rejected) template with new components. @param array<string, mixed> $payload */
    public function editTemplate(string $metaTemplateId, array $payload): Response
    {
        return $this->http()->asJson()->post($this->url($metaTemplateId), $payload);
    }

    /**
     * Uploads a template's example header image with the Resumable Upload
     * API and returns the handle Meta reviews it by (needs the App ID).
     *
     * @return array{handle: ?string, error: ?string}
     * @throws ConnectionException
     */
    public function uploadExampleImage(string $contents, string $filename, string $mime): array
    {
        if (blank($this->settings->app_id)) {
            return ['handle' => null, 'error' => 'Şəkil başlığı üçün App ID lazımdır (WhatsApp → İnteqrasiya).'];
        }

        $session = $this->http()->post($this->url($this->settings->app_id . '/uploads') . '?' . http_build_query([
            'file_name' => $filename,
            'file_length' => strlen($contents),
            'file_type' => $mime,
        ]));

        $sessionId = $session->json('id');

        if (! $session->successful() || ! is_string($sessionId) || $sessionId === '') {
            return ['handle' => null, 'error' => ApiError::fromResponse($session)->summary()];
        }

        $upload = Http::withHeaders([
            'Authorization' => 'OAuth ' . $this->settings->secret('access_token'),
            'file_offset' => '0',
        ])
            ->timeout((int) config('messaging.whatsapp.timeout', 20))
            ->connectTimeout((int) config('messaging.whatsapp.connect_timeout', 5))
            ->withBody($contents, $mime)
            ->post($this->url($sessionId));

        $handle = $upload->json('h');

        return $upload->successful() && is_string($handle) && $handle !== ''
            ? ['handle' => $handle, 'error' => null]
            : ['handle' => null, 'error' => ApiError::fromResponse($upload)->summary()];
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) $this->settings->secret('access_token'))
            ->acceptJson()
            ->timeout((int) config('messaging.whatsapp.timeout', 20))
            ->connectTimeout((int) config('messaging.whatsapp.connect_timeout', 5));
    }

    private function url(string $path): string
    {
        return rtrim((string) config('messaging.whatsapp.graph_url'), '/') . '/' . $this->settings->apiVersion() . '/' . ltrim($path, '/');
    }
}
