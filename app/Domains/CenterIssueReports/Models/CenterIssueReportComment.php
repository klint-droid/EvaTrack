<?php

namespace App\Domains\CenterIssueReports\Models;

use App\Domains\Authentication\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CenterIssueReportComment extends Model
{
    use SoftDeletes;

    protected $connection = 'mysql_v2';
    protected $table = 'center_issue_report_comments';
    protected $primaryKey = 'comment_id';

    protected $fillable = [
        'report_id',
        'user_id',
        'body',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function report()
    {
        return $this->belongsTo(CenterIssueReport::class, 'report_id', 'report_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
