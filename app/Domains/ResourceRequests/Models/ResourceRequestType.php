<?php

namespace App\Domains\ResourceRequests\Models;

use Illuminate\Database\Eloquent\Model;

class ResourceRequestType extends Model
{
    public const OTHER_KEY = 'other';

    protected $connection = 'mysql_v2';
    protected $table = 'resource_request_types';
    protected $primaryKey = 'type_id';
    public $timestamps = false;

    protected $fillable = [
        'type_key',
        'type_label',
        'category',
        'resource_type',
    ];

    public function requests()
    {
        return $this->hasMany(ResourceRequest::class, 'resource_type_id', 'type_id');
    }
}
