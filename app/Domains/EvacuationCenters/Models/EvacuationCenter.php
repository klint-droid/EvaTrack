<?php

namespace App\Domains\EvacuationCenters\Models;

use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Domains\AccommodationUnits\Models\AccommodationUnit;
use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\Notifications\Models\Notification;
use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\ResourceRequests\Models\ResourceRequest;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class EvacuationCenter extends Model
{
    use SoftDeletes;

    protected $connection = 'mysql_v2';

    protected $primaryKey = 'evacuation_center_id';
    public $incrementing = false;
    protected $keyType = 'string';

    public $timestamps = true;

    protected $fillable = [
        'name',
        'osm_address',
        'latitude',
        'longitude',
        'capacity',
        'status',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $appends = [
        'current_event_id',
        'current_event',
    ];

    protected $hidden = [
        'activeEvents',
    ];

    protected $casts = [
        'latitude'   => 'decimal:7',
        'longitude'  => 'decimal:7',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($center) {
            if (!$center->evacuation_center_id) {
                do {
                    $id = 'EC-' . date('Y') . '-' . strtoupper(Str::random(6));
                } while (self::where('evacuation_center_id', $id)->exists());

                $center->evacuation_center_id = $id;
            }
        });
    }

    public function events()
    {
        return $this->belongsToMany(
            DisasterEvent::class,
            'event_center_history',
            'evacuation_center_id',
            'event_id'
        )->withTimestamps();
    }

    public function activeEvents()
    {
        return $this->events()
            ->whereNull('disaster_events.ended_at')
            ->whereNull('disaster_events.deleted_at')
            ->orderByDesc('disaster_events.started_at');
    }

    public function getCurrentEventAttribute(): ?DisasterEvent
    {
        if ($this->relationLoaded('activeEvents')) {
            return $this->getRelation('activeEvents')->first();
        }

        $active = $this->activeEvents()->first();
        $this->setRelation('activeEvents', collect($active ? [$active] : []));

        return $active;
    }

    public function getCurrentEventIdAttribute(): ?string
    {
        if (array_key_exists('current_event_id', $this->attributes)) {
            return $this->attributes['current_event_id'];
        }

        return $this->current_event?->event_id;
    }

    public function getCurrentOccupancyAttribute(): int
    {
        if (array_key_exists('current_occupancy', $this->attributes) && $this->attributes['current_occupancy'] !== null) {
            return (int) $this->attributes['current_occupancy'];
        }

        return (int) EvacuationRecord::where('center_id', $this->evacuation_center_id)
            ->where('household_status_id', \App\Domains\Households\Models\HouseholdStatus::EVACUATED)
            ->where(function ($q) {
                $q->whereNull('event_id')
                  ->orWhereHas('event', function ($eq) {
                      $eq->whereNull('ended_at');
                  });
            })
            ->sum('evacuated_count');
    }

    public function accommodationUnits()
    {
        return $this->hasMany(AccommodationUnit::class, 'center_id', 'evacuation_center_id');
    }

    public function evacuationRecords()
    {
        return $this->hasMany(EvacuationRecord::class, 'center_id', 'evacuation_center_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'evacuation_center_id', 'evacuation_center_id');
    }


    public function issueReports()
    {
        return $this->hasMany(CenterIssueReport::class, 'evacuation_center_id', 'evacuation_center_id');
    }

    public function resourceRequests()
    {
        return $this->hasMany(ResourceRequest::class, 'evacuation_center_id', 'evacuation_center_id');
    }

    public function personnelAssignments()
    {
        return $this->hasMany(\App\Domains\Authentication\Models\CenterPersonnelAssignment::class, 'evacuation_center_id', 'evacuation_center_id')->orderByDesc('assigned_at');
    }

    public function activePersonnelAssignments()
    {
        return $this->hasMany(\App\Domains\Authentication\Models\CenterPersonnelAssignment::class, 'evacuation_center_id', 'evacuation_center_id')
            ->where('status', 'active')
            ->whereNull('relieved_at');
    }

    public function assignedPersonnel()
    {
        return $this->belongsToMany(
            \App\Domains\Authentication\Models\User::class,
            'center_personnel_assignments',
            'evacuation_center_id',
            'user_id'
        )
            ->wherePivot('status', 'active')
            ->wherePivotNull('relieved_at');
    }

    public function getRouteKeyName(){
        return 'evacuation_center_id';
    }
}