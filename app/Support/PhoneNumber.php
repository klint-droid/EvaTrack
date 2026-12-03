<?php

namespace App\Support;

/**
 * Shared Philippine mobile number normalization and PII masking helpers.
 */
final class PhoneNumber
{
    /**
     * Generate normalized Philippine phone number variants for flexible lookup.
     *
     * @return array<int, string>
     */
    public static function variants(string $raw): array
    {
        $digits = preg_replace('/\D+/', '', $raw);
        if (!$digits) {
            return [$raw];
        }

        $variants = [$raw, $digits];

        // 09XXXXXXXXX -> +639XXXXXXXXX, 639XXXXXXXXX, 9XXXXXXXXX
        if (str_starts_with($digits, '09') && strlen($digits) === 11) {
            $core = substr($digits, 1);
            $variants[] = '+63' . $core;
            $variants[] = '63' . $core;
            $variants[] = $core;
        } elseif (str_starts_with($digits, '639') && strlen($digits) === 12) {
            $core = substr($digits, 2);
            $variants[] = '0' . $core;
            $variants[] = '+' . $digits;
            $variants[] = $core;
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $variants[] = '0' . $digits;
            $variants[] = '+63' . $digits;
            $variants[] = '63' . $digits;
        }

        return array_values(array_unique($variants));
    }

    /**
     * Format a Philippine phone number to E.164 (+639XXXXXXXXX) for SMS gateways.
     */
    public static function toE164(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '09') && strlen($digits) === 11) {
            return '+63' . substr($digits, 1);
        }
        if (str_starts_with($digits, '639') && strlen($digits) === 12) {
            return '+' . $digits;
        }
        if (str_starts_with($digits, '9') && strlen($digits) === 10) {
            return '+63' . $digits;
        }

        return str_starts_with(trim($phone), '+') ? trim($phone) : '+' . $digits;
    }

    /**
     * Mask a mobile number for privacy (e.g. 0912 •••• 789).
     */
    public static function maskMobile(?string $phone): ?string
    {
        if (!$phone || trim($phone) === '') {
            return null;
        }
        $clean = trim($phone);
        if (strlen($clean) <= 6) {
            return substr($clean, 0, 2) . '•••';
        }

        return substr($clean, 0, 4) . ' •••• ' . substr($clean, -3);
    }

    /**
     * Mask an email address for privacy (e.g. kl••••@gmail.com).
     */
    public static function maskEmail(?string $email): ?string
    {
        if (!$email || !str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', trim($email), 2);
        $visible = substr($local, 0, min(2, max(1, strlen($local) - 1)));

        return $visible . '••••@' . $domain;
    }
}
