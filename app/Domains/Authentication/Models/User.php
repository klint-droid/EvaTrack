<?php

namespace App\Domains\Authentication\Models;

use App\Domains\Households\Models\Household;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\AccommodationUnits\Models\UnitAllocation;
use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\ResourceRequests\Models\ResourceRequest;
use App\Domains\Notifications\Models\Notification;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use SoftDeletes;
    use HasFactory, Notifiable, HasApiTokens;

    const ROLE_SUPER_ADMIN_ID = 1;
    const ROLE_EVAC_ADMIN_ID = 2;
    const ROLE_EVAC_PERSONNEL_ID = 3;

    protected $connection = 'mysql_v2';
    protected $table = 'users';
    protected $primaryKey = 'user_id';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'role_id',
        'contact_number',
        'is_active',
        'household_id',
        'profile_photo',
    ];

    protected $appends = ['name', 'profile_photo_url'];

    public function getNameAttribute()
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));
    }

    public function getProfilePhotoUrlAttribute()
    {
        if ($this->profile_photo) {
            return asset('storage/' . $this->profile_photo);
        }
        return null;
    }

    protected $hidden = [
        'password',
        'remember_token',
        'temp_password',
    ];
    protected function casts(): array
    {
        return [
            'is_active'  => 'boolean',
            'created_at' => 'datetime',
            'deleted_at' => 'datetime',
            'password'   => 'hashed',
            'role_id'    => 'integer',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($user) {

            $prefix = match ($user->role_id) {
                self::ROLE_SUPER_ADMIN_ID => 'SUP',
                self::ROLE_EVAC_ADMIN_ID => 'EAD',
                self::ROLE_EVAC_PERSONNEL_ID => 'EPE',
                default => 'UNK',
            };

            $year = date('Y');

            do {
                $random = strtoupper(Str::random(6));
                $userId = "{$prefix}-{$year}-{$random}";
            } while (self::where('user_id', $userId)->exists());

            $user->user_id = $userId;
        });
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }
    public function household()
    {
        return $this->belongsTo(Household::class, 'household_id', 'household_id');
    }
    /**
     * Computed active evacuation center ID from center_personnel_assignments (Single Source of Truth).
     */
    public function getAssignedCenterIdAttribute(): ?string
    {
        $assignment = $this->relationLoaded('currentPersonnelAssignment')
            ? $this->getRelation('currentPersonnelAssignment')
            : ($this->relationLoaded('currentAssignment')
                ? $this->getRelation('currentAssignment')
                : $this->currentAssignment()->first());

        $centerId = $assignment?->evacuation_center_id;

        return $centerId !== null && $centerId !== '' ? (string) $centerId : null;
    }

    /**
     * Active evacuation center resolved through center_personnel_assignments (SSOT).
     */
    public function assignedCenter()
    {
        return $this->hasOneThrough(
            EvacuationCenter::class,
            CenterPersonnelAssignment::class,
            'user_id',
            'evacuation_center_id',
            'user_id',
            'evacuation_center_id'
        )
            ->where('center_personnel_assignments.status', 'active')
            ->whereNull('center_personnel_assignments.relieved_at')
            ->orderByDesc('center_personnel_assignments.assignment_id');
    }

    /**
     * Scope users currently assigned to a given evacuation center.
     */
    public function scopeAssignedToCenter($query, string $centerId)
    {
        return $query->whereHas('currentAssignment', function ($q) use ($centerId) {
            $q->where('evacuation_center_id', $centerId);
        });
    }

    /**
     * Scope users with no active center assignment.
     */
    public function scopeUnassigned($query)
    {
        return $query->whereDoesntHave('currentAssignment');
    }

    /**
     * Historical and active personnel assignments for this user.
     */
    public function assignments()
    {
        return $this->hasMany(CenterPersonnelAssignment::class, 'user_id', 'user_id')->orderByDesc('assignment_id');
    }

    public function personnelAssignments()
    {
        return $this->assignments();
    }

    /**
     * Active personnel center assignment.
     */
    public function currentAssignment()
    {
        return $this->hasOne(CenterPersonnelAssignment::class, 'user_id', 'user_id')
            ->where('status', 'active')
            ->whereNull('relieved_at')
            ->latest('assignment_id');
    }

    public function currentPersonnelAssignment()
    {
        return $this->currentAssignment();
    }

    public function isSuperAdmin()
    {
        return $this->role_id === self::ROLE_SUPER_ADMIN_ID;
    }

    public function isEvacAdmin()
    {
        return $this->role_id === self::ROLE_EVAC_ADMIN_ID;
    }

    public function isEvacPersonnel()
    {
        return $this->role_id === self::ROLE_EVAC_PERSONNEL_ID;
    }

    public function canManageUsers()
    {
        return $this->isSuperAdmin() || $this->isEvacAdmin();
    }

    public function canCreateUsers(): bool
    {
        return $this->isSuperAdmin();
    }

    public function canVerifyHouseholds(): bool
    {
        return $this->isSuperAdmin() || $this->isEvacPersonnel();
    }

    public function getAuthIdentifierName()
    {
        return 'user_id';
    }

    public function hasCenterAccess($centerId)
    {
        if ($this->canManageUsers()) {
            return true;
        }

        return $this->assigned_center_id !== null
            && (string) $this->assigned_center_id === (string) $centerId;
    }

    public function isAssigned()
    {
        return !is_null($this->assigned_center_id);
    }

    public function verifiedEvacuationRecords(){
        return $this->hasMany(EvacuationRecord::class, 'verified_by', 'user_id')->whereNotNull('verified_at');
    }

    public function assignedUnitAllocations()
    {
        return $this->hasMany(UnitAllocation::class, 'assigned_by', 'user_id');
    }

    public function reportedIssues()
    {
        return $this->hasMany(CenterIssueReport::class, 'reported_by', 'user_id');
    }

    public function resourceRequests()
    {
        return $this->hasMany(ResourceRequest::class, 'requested_by', 'user_id');
    }

    public function handledResourceRequests()
    {
        return $this->hasMany(ResourceRequest::class, 'handled_by', 'user_id');
    }

    public function notificationsSent()
    {
        return $this->hasMany(Notification::class, 'sent_by', 'user_id');
    }

    public function userNotifications()
    {
        return $this->hasMany(\App\Domains\Notifications\Models\UserNotification::class, 'user_id', 'user_id');
    }
}