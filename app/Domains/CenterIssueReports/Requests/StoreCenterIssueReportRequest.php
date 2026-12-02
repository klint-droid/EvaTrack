<?php

namespace App\Domains\CenterIssueReports\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCenterIssueReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation()
    {
        if (!$this->severity) {
            $this->merge(['severity' => 'medium']);
        }
    }

    public function rules(): array
    {
        return [
            'evacuation_center_id' => 'nullable|exists:evacuation_centers,evacuation_center_id',
            'category'             => 'required|in:incident,facility_issue,health_issue,safety_issue,other',
            'title'                => 'required|string|max:150',
            'description'          => 'nullable|string',
            'severity'             => 'required|in:low,medium,high,critical',
            'attachments'          => 'nullable|array|max:10',
            'attachments.*'        => 'file|mimes:jpeg,png,jpg,gif,webp,mp4,mov,avi,wmv,webm|max:51200',
            'attachment'           => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,mp4,mov,avi,wmv,webm|max:51200',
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
