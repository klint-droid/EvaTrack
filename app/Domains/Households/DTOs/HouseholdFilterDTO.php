<?php

namespace App\Domains\Households\DTOs;

use Illuminate\Http\Request;

class HouseholdFilterDTO
{
    public function __construct(
        public readonly int     $page = 1,
        public readonly string  $search = '',
        public readonly string  $status = '',
        public readonly ?string $centerId = null,
        public readonly ?string $eventId = null,
        public readonly string  $registrationType = 'all',
        public readonly bool    $vulnerableOnly = false,
        public readonly bool    $forceSync = false,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $rawType = strtolower(trim((string) $request->query('registration_type', $request->query('tab', 'all'))));
        $registrationType = in_array($rawType, ['all', 'registered', 'new'], true) ? $rawType : 'all';

        return new self(
            page:             (int) $request->query('page', 1),
            search:           $request->query('q', ''),
            status:           $request->query('status', ''),
            centerId:         $request->query('center_id') ? (string) $request->query('center_id') : null,
            eventId:          $request->query('event_id') ? (string) $request->query('event_id') : null,
            registrationType: $registrationType,
            vulnerableOnly:   filter_var($request->query('vulnerable', $request->query('vulnerable_only', false)), FILTER_VALIDATE_BOOLEAN),
            forceSync:        (bool) ($request->query('sync') || $request->query('refresh') || $request->query('force_sync') || $request->query('forceSync')),
        );
    }
}
