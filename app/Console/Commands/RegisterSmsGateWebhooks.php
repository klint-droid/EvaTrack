<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class RegisterSmsGateWebhooks extends Command
{
    protected $signature = 'smsgate:register-webhooks
        {url? : Full EvaTrack webhook callback URL, e.g. http://172.21.9.50:8000/api/webhooks/sms-gateway}
        {--list : List currently registered webhooks on the SMS Gateway}
        {--clear : Delete EvaTrack webhooks from the SMS Gateway}';

    protected $description = 'Register, list, or clear EvaTrack delivery webhooks (sms:sent, sms:delivered, sms:failed) on Android SMS Gateway';

    private const WEBHOOKS = [
        'evatrack-sms-sent'      => 'sms:sent',
        'evatrack-sms-delivered' => 'sms:delivered',
        'evatrack-sms-failed'    => 'sms:failed',
    ];

    public function handle(): int
    {
        $baseUrl  = rtrim((string) config('services.sms_gateway.base_url'), '/');
        $username = (string) config('services.sms_gateway.username');
        $password = (string) config('services.sms_gateway.password');

        if ($baseUrl === '' || $username === '' || $password === '') {
            $this->error('SMS_GATEWAY_BASE_URL, SMS_GATEWAY_USERNAME, and SMS_GATEWAY_PASSWORD must be set in .env.');
            return self::FAILURE;
        }

        $endpoint = "{$baseUrl}/webhooks";

        if ($this->option('list')) {
            return $this->listWebhooks($endpoint, $username, $password);
        }

        if ($this->option('clear')) {
            return $this->clearWebhooks($endpoint, $username, $password);
        }

        $callbackUrl = trim((string) ($this->argument('url') ?: rtrim((string) config('app.url'), '/') . '/api/webhooks/sms-gateway'));
        if (!str_starts_with($callbackUrl, 'http://') && !str_starts_with($callbackUrl, 'https://')) {
            $this->error("Invalid callback URL: {$callbackUrl}");
            return self::FAILURE;
        }

        $this->info("Registering EvaTrack webhooks on {$endpoint}");
        $this->line("Callback URL: {$callbackUrl}\n");

        $allOk = true;
        foreach (self::WEBHOOKS as $id => $event) {
            try {
                $response = Http::withBasicAuth($username, $password)
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout(4)
                    ->timeout(8)
                    ->post($endpoint, [
                        'id'    => $id,
                        'url'   => $callbackUrl,
                        'event' => $event,
                    ]);

                if ($response->successful()) {
                    $this->info("  [OK] {$event} (id={$id})");
                } else {
                    $allOk = false;
                    $this->error("  [FAIL] {$event} -> HTTP {$response->status()}: {$response->body()}");
                }
            } catch (\Throwable $e) {
                $allOk = false;
                $this->error("  [ERROR] {$event} -> {$e->getMessage()}");
            }
        }

        return $allOk ? self::SUCCESS : self::FAILURE;
    }

    protected function listWebhooks(string $endpoint, string $username, string $password): int
    {
        try {
            $res = Http::withBasicAuth($username, $password)->acceptJson()->timeout(8)->get($endpoint);
            if (!$res->successful()) {
                $this->error("HTTP {$res->status()}: {$res->body()}");
                return self::FAILURE;
            }
            $items = $res->json();
            if (empty($items)) {
                $this->info('No webhooks registered.');
                return self::SUCCESS;
            }
            $this->table(
                ['ID', 'Event', 'URL'],
                array_map(fn ($w) => [$w['id'] ?? '-', $w['event'] ?? '-', $w['url'] ?? '-'], $items)
            );
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }

    protected function clearWebhooks(string $endpoint, string $username, string $password): int
    {
        foreach (array_keys(self::WEBHOOKS) as $id) {
            try {
                $res = Http::withBasicAuth($username, $password)->acceptJson()->timeout(8)->delete("{$endpoint}/{$id}");
                $this->line("  DELETE {$id} -> HTTP {$res->status()}");
            } catch (\Throwable $e) {
                $this->error("  DELETE {$id} -> {$e->getMessage()}");
            }
        }
        return self::SUCCESS;
    }
}
