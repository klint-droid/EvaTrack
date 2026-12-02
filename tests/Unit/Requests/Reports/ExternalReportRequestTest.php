<?php

namespace Tests\Unit\Requests\Reports;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ExternalReportRequestTest extends TestCase
{
    private array $rules = [
        'report_type' => 'nullable|string|in:demographics,dromic,utilization,vulnerable,resources,issues,daily-intake,general,all',
        'format'      => 'nullable|string|in:json,pdf',
        'event_id'    => 'nullable|string',
        'center_id'   => 'nullable|string',
        'start_date'  => 'nullable|date',
        'end_date'    => 'nullable|date|after_or_equal:start_date',
    ];

    public function test_validation_passes_when_report_type_and_format_are_omitted(): void
    {
        $validator = Validator::make([], $this->rules);

        $this->assertFalse($validator->fails());
    }

    public function test_validation_fails_when_report_type_is_invalid(): void
    {
        $validator = Validator::make([
            'report_type' => 'unknown_report',
        ], $this->rules);

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('report_type'));
    }

    public function test_validation_fails_when_format_is_invalid(): void
    {
        $validator = Validator::make([
            'report_type' => 'dromic',
            'format'      => 'xlsx', // only json,pdf allowed
        ], $this->rules);

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('format'));
    }

    public function test_validation_fails_when_end_date_is_before_start_date(): void
    {
        $validator = Validator::make([
            'report_type' => 'utilization',
            'start_date'  => '2026-06-15',
            'end_date'    => '2026-06-10', // before start_date
        ], $this->rules);

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('end_date'));
    }

    public function test_validation_passes_for_all_valid_report_types_and_formats(): void
    {
        $types = ['demographics', 'dromic', 'utilization', 'vulnerable', 'resources', 'issues', 'daily-intake', 'general', 'all'];
        $formats = ['json', 'pdf'];

        foreach ($types as $type) {
            foreach ($formats as $format) {
                $validator = Validator::make([
                    'report_type' => $type,
                    'format'      => $format,
                    'start_date'  => '2026-01-01',
                    'end_date'    => '2026-01-31',
                ], $this->rules);

                $this->assertFalse($validator->fails(), "Failed asserting report_type '{$type}' with format '{$format}' is valid.");
            }
        }
    }
}
