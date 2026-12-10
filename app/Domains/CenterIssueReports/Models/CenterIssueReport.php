<?php

namespace App\Domains\CenterIssueReports\Models;

use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\Authentication\Models\User;
use App\Domains\EvacuationEvents\Models\SeverityLevel;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CenterIssueReport extends Model
{
    protected $connection = 'mysql_v2';
    protected $table = 'center_issue_reports';
    protected $primaryKey = 'report_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'evacuation_center_id',
        'reported_by',
        'handled_by',
        'category_id',
        'title',
        'description',
        'severity_id',
        'status_id',
        'attachment_path',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'reported_by' => 'string',
        'handled_by'  => 'string',
    ];

    protected $appends = ['attachment_url', 'attachment_urls', 'attachments'];

    /**
     * Retrieve all stored attachment paths, handling both JSON arrays and legacy single strings.
     */
    public function getStoredAttachmentPaths(): array
    {
        if (empty($this->attachment_path)) {
            return [];
        }
        $decoded = json_decode($this->attachment_path, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return array_values(array_filter($decoded));
        }
        return [$this->attachment_path];
    }

    /**
     * Legacy accessor returning first attachment URL, or null if none.
     */
    public function getAttachmentUrlAttribute(): ?string
    {
        $urls = $this->attachment_urls;
        return !empty($urls) ? $urls[0] : null;
    }

    /**
     * Accessor returning array of all attachment URLs.
     */
    public function getAttachmentUrlsAttribute(): array
    {
        $paths = $this->getStoredAttachmentPaths();
        return array_map(function ($path) {
            return asset('storage/' . $path);
        }, $paths);
    }

    /**
     * Accessor returning array of rich attachment objects with media type classification.
     */
    public function getAttachmentsAttribute(): array
    {
        $paths = $this->getStoredAttachmentPaths();
        $videoExts = ['mp4', 'mov', 'avi', 'wmv', 'webm', 'mkv'];
        $items = [];

        foreach ($paths as $path) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $type = in_array($ext, $videoExts, true) ? 'video' : 'image';
            $items[] = [
                'path' => $path,
                'name' => basename($path),
                'url'  => asset('storage/' . $path),
                'type' => $type,
            ];
        }

        return $items;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!$model->report_id) {
                do {
                    $id = 'CIR-' . date('Y') . '-' . strtoupper(Str::random(6));
                } while (self::where('report_id', $id)->exists());

                $model->report_id = $id;
            }
        });
    }
    public function center()
    {
        return $this->belongsTo(EvacuationCenter::class, 'evacuation_center_id', 'evacuation_center_id');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by', 'user_id');
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by', 'user_id');
    }

    public function category()
    {
        return $this->belongsTo(CenterIssueCategory::class, 'category_id', 'category_id');
    }

    public function severityLevel()
    {
        return $this->belongsTo(SeverityLevel::class, 'severity_id', 'severity_id');
    }

    public function status()
    {
        return $this->belongsTo(CenterIssueReportStatus::class, 'status_id', 'status_id');
    }

    public function comments()
    {
        return $this->hasMany(CenterIssueReportComment::class, 'report_id', 'report_id')->orderBy('created_at', 'asc');
    }
}