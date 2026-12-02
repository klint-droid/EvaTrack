<?php

namespace App\Domains\CenterIssueReports\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCenterIssueReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category'      => 'sometimes|in:incident,facility_issue,health_issue,safety_issue,other',
            'title'         => 'sometimes|string|max:150',
            'description'   => 'sometimes|nullable|string',
            'severity'      => 'sometimes|in:low,medium,high,critical',
            'attachments'   => 'nullable|array|max:10',
            'attachments.*' => 'file|mimes:jpeg,png,jpg,gif,webp,mp4,mov,avi,wmv,webm|max:51200',
            'attachment'    => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,mp4,mov,avi,wmv,webm|max:51200',
        ];
    }

    public function messages(): array
    {
        return [
            'attachments.*.mimes' => 'Only images (jpeg, png, jpg, gif, webp) and videos (mp4, mov, avi, wmv, webm) are allowed.',
            'attachment.mimes'    => 'Only images (jpeg, png, jpg, gif, webp) and videos (mp4, mov, avi, wmv, webm) are allowed.',
            'attachments.*.max'   => 'Attachment file size must not exceed 50MB.',
            'attachment.max'      => 'Attachment file size must not exceed 50MB.',
        ];
    }
}
