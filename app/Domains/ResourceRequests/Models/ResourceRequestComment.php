<?php

namespace App\Domains\ResourceRequests\Models;

use App\Domains\Authentication\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ResourceRequestComment extends Model
{
    use SoftDeletes;

    protected $connection = 'mysql_v2';
    protected $table = 'resource_request_comments';
    protected $primaryKey = 'comment_id';

    protected $fillable = [
        'request_id',
        'user_id',
        'body',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function request()
    {
        return $this->belongsTo(ResourceRequest::class, 'request_id', 'request_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
