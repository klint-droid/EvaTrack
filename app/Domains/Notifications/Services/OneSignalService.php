<?php

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\PushGatewayInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OneSignalService implements PushGatewayInterface
{
    protected string $appId;
    protected string $apiKey;
    protected string $baseUrl = 'https://onesignal.com/api/v1';

    public function __construct()
    {
        $this->appId  = (string) config('services.onesignal.app_id', '');
        $this->apiKey = (string) config('services.onesignal.api_key', '');
    }

    /**
     * Send push notification to specific player IDs.
     *
     * @param  array   $playerIds  OneSignal subscription IDs
     * @param  string  $title
     * @param  string  $body
     * @param  array   $data       Extra payload attached to the notification
     * @return array{success: bool, notification_id: string|null, error: string|null}
     */
    public function sendToPlayers(array $playerIds, string $title, string $body, array $data = []): array
    {
        $validPlayerIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $playerIds),
            static fn (string $id) => $id !== '' && !str_starts_with(strtolower($id), 'unavailable:')
        )));

        if (empty($validPlayerIds)) {
            return [
                'success'         => false,
                'notification_id' => null,
                'error'           => 'No valid player IDs provided',
            ];
        }

        try {
            $authHeader = str_starts_with($this->apiKey, 'os_v2_')
                ? "Key {$this->apiKey}"
                : "Basic {$this->apiKey}";

            $headers = [
                'Authorization' => $authHeader,
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
            ];

            $postData = [
                'app_id'                   => $this->appId,
                'target_channel'           => 'push',
                'include_subscription_ids' => $validPlayerIds,
                'headings'                 => ['en' => $title],
                'contents'                 => ['en' => $body],
                'priority'                 => 10,
                'data'                     => empty($data) ? new \stdClass() : $data,
            ];

            if (!empty($data['url'])) {
                $postData['url'] = $data['url'];
            }

            $response = Http::withHeaders($headers)
                ->connectTimeout(5)
                ->timeout(15)
                ->post("{$this->baseUrl}/notifications", $postData);

            // Fallback to legacy include_player_ids if an older OneSignal endpoint rejects include_subscription_ids
            if (!$response->successful() && str_contains($response->body(), 'include_subscription_ids')) {
                unset($postData['target_channel'], $postData['include_subscription_ids']);
                $postData['include_player_ids'] = $validPlayerIds;
                $response = Http::withHeaders($headers)
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->post("{$this->baseUrl}/notifications", $postData);
            }

            if ($response->successful()) {
                $notificationId = $response->json('id');
                $errors = $response->json('errors');

                if (empty($notificationId)) {
                    $errorMsg = is_array($errors) ? json_encode($errors) : ($errors ?? 'Empty notification ID returned');
                    Log::warning('[OneSignal] Notification rejected/unsubscribed', [
                        'status' => $response->status(),
                        'errors' => $errors,
                        'body'   => $response->body(),
                    ]);

                    return [
                        'success'         => false,
                        'notification_id' => null,
                        'error'           => $errorMsg,
                    ];
                }

                if (!empty($errors)) {
                    Log::info('[OneSignal] Notification sent with partial errors/warnings', [
                        'notification_id' => $notificationId,
                        'errors'          => $errors,
                    ]);
                }

                return [
                    'success'         => true,
                    'notification_id' => $notificationId,
                    'error'           => null,
                ];
            }

            Log::error('[OneSignal] Send failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            return [
                'success'         => false,
                'notification_id' => null,
                'error'           => $response->json('errors.0') ?? "HTTP {$response->status()}",
            ];

        } catch (\Throwable $e) {
            Log::error('[OneSignal] Exception', ['message' => $e->getMessage()]);

            return [
                'success'         => false,
                'notification_id' => null,
                'error'           => $e->getMessage(),
            ];
        }
    }
}