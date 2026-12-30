<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GasMailService
{
    public function send(string $to, string $subject, string $htmlBody): bool
    {
        $url = config('services.gas.url');
        $token = config('services.gas.token');

        if (! $url || ! $token) {
            Log::warning('GAS_MAIL_URL или GAS_MAIL_TOKEN не настроены.');

            return false;
        }

        try {
            $response = Http::timeout(15)
                ->withOptions([
                    'verify' => ! app()->isLocal(),
                ])
                ->post($url, [
                    'token' => $token,
                    'to' => $to,
                    'subject' => $subject,
                    'html' => $htmlBody,
                ]);
        } catch (\Throwable $e) {
            Log::error('Исключение при запросе к GAS: '.$e->getMessage());

            return false;
        }

        $body = trim($response->body());

        if (! $response->successful() || $body !== 'OK') {
            Log::error('Ошибка отправки письма через GAS', [
                'status' => $response->status(),
                'body' => mb_substr($body, 0, 500),
            ]);

            return false;
        }

        return true;
    }
}
