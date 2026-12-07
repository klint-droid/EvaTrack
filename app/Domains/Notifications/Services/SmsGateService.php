<?php

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\SmsGatewayInterface;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Android SMS Gateway (sms-gate.app) adapter supporting both Cloud Server
 * (https://api.sms-gate.app/3rdparty/v1/messages) and Local Server
 * (http://<phone-ip>:8080/message) modes.
 */
class SmsGateService implements SmsGatewayInterface
{
    protected string $baseUrl;
    protected string $messagePath;
    protected string $username;
    protected string $password;
    protected ?int $simNumber;
    protected int $timeout;

    public function __construct()
    {
        $this->baseUrl     = rtrim(trim((string) config('services.sms_gateway.base_url', 'https://api.sms-gate.app/3rdparty/v1')), '/');
        $this->messagePath = '/' . ltrim(trim((string) config('services.sms_gateway.message_path', '/messages')), '/');
        $this->username    = trim((string) config('services.sms_gateway.username', ''));
        $this->password    = trim((string) config('services.sms_gateway.password', ''));
        $simRaw            = config('services.sms_gateway.sim_number');
        $this->simNumber   = ($simRaw !== null && $simRaw !== '') ? (int) $simRaw : null;
        $this->timeout     = max(5, (int) config('services.sms_gateway.timeout', 20));
    }

    /**
     * Send an SMS to one or multiple recipients via Android SMS Gateway.
     *
     * @param  string|array<int, string>  $recipients
     * @param  string                     $message
     * @return array{success: bool, message_id: string|null, error: string|null}
     */
    public function send(string|array $recipients, string $message): array
    {
        if ($this->baseUrl === '' || $this->username === '' || $this->password === '') {
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'Android SMS Gateway credentials (SMS_GATEWAY_BASE_URL, SMS_GATEWAY_USERNAME, SMS_GATEWAY_PASSWORD) are not configured.',
            ];
        }

        $normalized = array_values(array_filter(array_map(
            fn ($phone) => trim((string) $phone) !== '' ? PhoneNumber::toE164((string) $phone) : null,
            (array) $recipients
        )));

        if (empty($normalized)) {
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'No valid recipient phone numbers provided.',
            ];
        }

        $endpoint = $this->baseUrl . $this->messagePath;
        $payload  = [
            'textMessage'  => ['text' => $message],
            'phoneNumbers' => $normalized,
        ];

        if ($this->simNumber !== null && $this->simNumber > 0) {
            $payload['simNumber'] = $this->simNumber;
        }

        try {
            $response = Http::withBasicAuth($this->username, $this->password)
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeout)
                ->post($endpoint, $payload);

            // Backward compatibility fallback for older Local Server APK versions expecting `message`
            if ($response->status() === 400 && str_contains(strtolower($response->body()), 'textmessage')) {
                unset($payload['textMessage']);
                $payload['message'] = $message;
                $response = Http::withBasicAuth($this->username, $this->password)
                    ->acceptJson()
                    ->asJson()
                    ->timeout($this->timeout)
                    ->post($endpoint, $payload);
            }

            if ($response->successful()) {
                $messageId = $response->json('id') ?? $response->json('messageId');

                return [
                    'success'    => true,
                    'message_id' => $messageId !== null ? (string) $messageId : null,
                    'error'      => null,
                ];
            }

            Log::error('[SmsGate] Send failed', [
                'endpoint' => $endpoint,
                'status'   => $response->status(),
                'body'     => $response->body(),
            ]);

            return [
                'success'    => false,
                'message_id' => null,
                'error'      => $response->json('message') ?? "HTTP {$response->status()}",
            ];
        } catch (\Throwable $e) {
            Log::error('[SmsGate] Exception', [
                'endpoint' => $endpoint,
                'message'  => $e->getMessage(),
            ]);

            return [
                'success'    => false,
                'message_id' => null,
                'error'      => $e->getMessage(),
            ];
        }
    }
}
