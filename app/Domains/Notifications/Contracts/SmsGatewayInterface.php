<?php

namespace App\Domains\Notifications\Contracts;

interface SmsGatewayInterface
{
    /**
     * Send an SMS to one or multiple recipients.
     *
     * @param  string|array<int, string>  $recipients  E.164 format e.g. +639171234567
     * @param  string                     $message
     * @return array{success: bool, message_id: string|null, error: string|null}
     */
    public function send(string|array $recipients, string $message): array;
}
