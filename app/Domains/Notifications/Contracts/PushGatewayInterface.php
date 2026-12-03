<?php

namespace App\Domains\Notifications\Contracts;

interface PushGatewayInterface
{
    /**
     * Send a push notification to specific device/subscription IDs.
     *
     * @param  array<int, string>  $playerIds
     * @param  string              $title
     * @param  string              $body
     * @param  array<string, mixed> $data
     * @return array{success: bool, notification_id: string|null, error: string|null}
     */
    public function sendToPlayers(array $playerIds, string $title, string $body, array $data = []): array;
}
