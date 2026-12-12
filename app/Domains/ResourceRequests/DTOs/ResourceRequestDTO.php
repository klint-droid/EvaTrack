<?php

namespace App\Domains\ResourceRequests\DTOs;

use App\Domains\ResourceRequests\Models\ResourceRequestType;
use Illuminate\Foundation\Http\FormRequest;

class ResourceRequestDTO
{
    public function __construct(
        public readonly ?string $evacuationCenterId,
        public readonly ?int $resourceTypeId,
        public readonly string $resourceType,
        public readonly ?string $category,
        public readonly int $quantity,
        public readonly ?string $description,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $rawTypeId = $request->input('resource_type_id');
        $rawTypeLabel = trim((string) $request->input('resource_type', ''));
        $rawCategory = $request->input('category') ?? $request->input('request_category') ?? $request->input('request_type');

        $resolvedType = null;
        if ($rawTypeId !== null && $rawTypeId !== '') {
            $resolvedType = ResourceRequestType::find((int) $rawTypeId);
        } elseif ($rawTypeLabel !== '') {
            $lower = strtolower($rawTypeLabel);
            $resolvedType = ResourceRequestType::whereRaw('LOWER(TRIM(type_label)) = ?', [$lower])
                ->orWhereRaw('LOWER(TRIM(type_key)) = ?', [$lower])
                ->first()
                ?? ResourceRequestType::where('type_key', ResourceRequestType::OTHER_KEY)->first();
        }

        $resourceTypeId = $resolvedType?->type_id;

        // Keep custom label in item_name only when type is "other"
        $customItemName = null;
        if ($resolvedType && $resolvedType->type_key !== ResourceRequestType::OTHER_KEY) {
            $resourceType = $resolvedType->type_label;
        } else {
            $resourceType = $rawTypeLabel;
            $customItemName = $rawTypeLabel !== '' ? $rawTypeLabel : null;
        }

        // Resolve category ('resource' | 'personnel' | 'vehicle')
        $category = $rawCategory;
        if (!$category && $resolvedType && $resolvedType->category !== ResourceRequestType::OTHER_KEY) {
            $category = $resolvedType->category;
        }

        return new self(
            evacuationCenterId: $request->has('evacuation_center_id') ? (string) $request->input('evacuation_center_id') : null,
            resourceTypeId:     $resourceTypeId,
            resourceType:       $customItemName ?? $resourceType,
            category:           $category ? (string) $category : null,
            quantity:           (int) $request->input('quantity'),
            description:        $request->input('description'),
        );
    }

    public function toArray(): array
    {
        $resolvedType = $this->resourceTypeId ? ResourceRequestType::find($this->resourceTypeId) : null;
        $isOther = !$resolvedType || $resolvedType->type_key === ResourceRequestType::OTHER_KEY;

        return array_filter([
            'evacuation_center_id' => $this->evacuationCenterId,
            'resource_type_id'     => $this->resourceTypeId,
            'item_name'            => ($isOther && $this->resourceType !== '') ? $this->resourceType : null,
            'quantity'             => $this->quantity,
            'description'          => $this->description,
        ], fn($value) => $value !== null);
    }
}
