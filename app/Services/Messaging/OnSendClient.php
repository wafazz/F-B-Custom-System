<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;

class OnSendClient
{
    public const ENDPOINT = 'https://onsend.io/api/v1/send';

    public function isConfigured(): bool
    {
        return $this->apiToken() !== '';
    }

    /**
     * Send a text WhatsApp message via OnSend's HTTP API.
     *
     * @return array{ok: bool, status: int|null, message_id?: string, error?: string}
     */
    public function sendText(string $phone, string $message): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'status' => null, 'error' => 'OnSend is not configured.'];
        }

        $response = Http::withToken($this->apiToken())
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post(self::ENDPOINT, [
                'phone_number' => $phone,
                'message' => $message,
                'type' => 'text',
            ]);

        $success = $response->successful() && $response->json('success') !== false;

        if ($success) {
            return [
                'ok' => true,
                'status' => $response->status(),
                'message_id' => (string) ($response->json('message_id') ?? ''),
            ];
        }

        return [
            'ok' => false,
            'status' => $response->status(),
            'error' => (string) ($response->json('message') ?? $response->body()),
        ];
    }

    protected function apiToken(): string
    {
        return (string) config('services.onsend.api_token');
    }
}
