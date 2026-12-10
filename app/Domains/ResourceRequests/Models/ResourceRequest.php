<?php

namespace App\Domains\ResourceRequests\Models;

use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\Authentication\Models\User;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ResourceRequest extends Model
{
    protected $connection = 'mysql_v2';
    protected $table = 'resource_requests';
    protected $primaryKey = 'request_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'evacuation_center_id',
        'requested_by',
        'handled_by',
        'resource_type_id',
        'resource_type',
        'category',
        'quantity',
        'description',
        'status_id',
    ];

    protected $casts = [
        'created_at'   => 'datetime',
        'updated_at'   => 'datetime',
        'requested_by' => 'string',
        'handled_by'   => 'string',
    ];
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!$model->request_id) {
                do {
                    $id = 'REQ-' . date('Y') . '-' . strtoupper(Str::random(6));
                } while (self::where('request_id', $id)->exists());

                $model->request_id = $id;
            }
        });
    }

    public function center()
    {
        return $this->belongsTo(EvacuationCenter::class, 'evacuation_center_id', 'evacuation_center_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by', 'user_id');
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by', 'user_id');
    }

    public function status()
    {
        return $this->belongsTo(ResourceRequestStatus::class, 'status_id', 'status_id');
    }

    public function type()
    {
        return $this->belongsTo(ResourceRequestType::class, 'resource_type_id', 'type_id');
    }

    public function comments()
    {
        return $this->hasMany(ResourceRequestComment::class, 'request_id', 'request_id')->orderBy('created_at', 'asc');
    }
}