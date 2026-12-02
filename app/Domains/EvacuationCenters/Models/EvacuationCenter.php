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

    public $timestamps = false;

    protected $fillable = [
        'name',
        'osm_address',
        'latitude',
        'longitude',
        'capacity',
        'status',
        'current_event_id',
        'created_at',
        'updated_at',
        'deleted_at',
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

    public function currentEvent()
    {
        return $this->belongsTo(DisasterEvent::class, 'current_event_id', 'event_id');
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
        return $this->hasMany(\App\Domains\Authentication\Models\User::class, 'assigned_center_id', 'evacuation_center_id');
    }

    public function getRouteKeyName(){
        return 'evacuation_center_id';
    }
}