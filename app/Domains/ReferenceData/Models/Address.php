<?php

namespace App\Domains\ReferenceData\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Address extends Model
{
    use SoftDeletes;
    protected $connection = 'mysql_v2';
    protected $table = 'addresses';
    protected $primaryKey = 'address_id';
    public $timestamps = true;

    protected $fillable = [
        'address_id',
        'street',
        'house_number',
        'barangay_id',
        'sitio_id',
        'purok_id',
        'zipcode_id',
        'is_apartment',
        'building_name',
        'floor_number',
        'unit_number',
        'room_number',
        'landmark',
    ];

    protected $appends = ['full_address', 'purok_sitio', 'barangay_name'];

    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    // Relationships
    public function barangay()
    {
        return $this->belongsTo(Barangay::class, 'barangay_id', 'barangay_id');
    }

    public function sitio()
    {
        return $this->belongsTo(Sitio::class, 'sitio_id', 'sitio_id');
    }

    public function purok()
    {
        return $this->belongsTo(Purok::class, 'purok_id', 'purok_id');
    }

    public function zipcode()
    {
        return $this->belongsTo(ZipCode::class, 'zipcode_id', 'zipcode_id');
    }

    public function getStreetAddressAttribute(): ?string
    {
        return $this->attributes['street'] ?? null;
    }

    public function getPurokSitioAttribute(): ?string
    {
        return $this->sitio?->sitio_name ?? $this->purok?->purok_name;
    }

    public function getBarangayNameAttribute(): ?string
    {
        return $this->barangay?->barangay_name;
    }

    public function getZipCodeAttribute(): ?string
    {
        return $this->getRelationValue('zipcode')?->zipcode;
    }

    // Accessor to derive full address dynamically from normalized columns & relations
    public function getFullAddressAttribute(): string
    {
        $parts = [];

        if (!empty($this->attributes['house_number'])) {
            $parts[] = $this->attributes['house_number'];
        }

        if (!empty($this->attributes['street'])) {
            $parts[] = $this->attributes['street'];
        }

        if ($this->purok) {
            $purokName = trim((string) $this->purok->purok_name);
            $parts[] = stripos($purokName, 'purok') === 0 ? $purokName : "Purok {$purokName}";
        } elseif ($this->sitio) {
            $sitioName = trim((string) $this->sitio->sitio_name);
            $parts[] = stripos($sitioName, 'sitio') === 0 ? $sitioName : "Sitio {$sitioName}";
        }

        if ($this->barangay) {
            $parts[] = $this->barangay->barangay_name;
        }

        if ($this->barangay && $this->barangay->city) {
            $parts[] = $this->barangay->city->city_name;
        }

        if ($this->barangay && $this->barangay->city && $this->barangay->city->province) {
            $parts[] = $this->barangay->city->province->province_name;
        }

        $zipRelation = $this->getRelationValue('zipcode');
        if ($zipRelation) {
            $parts[] = $zipRelation->zipcode;
        }

        return implode(', ', array_filter($parts));
    }
}