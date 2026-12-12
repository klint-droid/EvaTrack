<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

use App\Domains\Analytics\Models\Analytic;
use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;

use App\Domains\Analytics\Models\AnalyticsJobLog;
use App\Domains\Analytics\Models\AnalyticsJobStatus;

use App\Domains\Analytics\Services\LiveAnalyticsService;

class GenerateAnalyticsSnapshots extends Command
{
    protected $signature = 'analytics:generate';

    protected $description =
        'Generate analytics snapshots';

    public function handle(
        LiveAnalyticsService $analytics
    ) {

        $processingStatus =
            AnalyticsJobStatus::where(
                'status_key',
                'processing'
            )->first();

        $completedStatus =
            AnalyticsJobStatus::where(
                'status_key',
                'completed'
            )->first();

        $failedStatus =
            AnalyticsJobStatus::where(
                'status_key',
                'failed'
            )->first();

        $job = AnalyticsJobLog::create([

            'status_id' => $processingStatus->status_id,

            'started_at' => now(),

            'message' => 'Generating snapshots...',
        ]);

        try {

            $events = DisasterEvent::all();

            foreach ($events as $event) {

                $eventData =
                    $analytics->getEventAnalytics(
                        $event->event_id
                    );

                Analytic::create([
                    'evacuation_event_id'  => $event->event_id,
                    'evacuation_center_id' => null,
                    'snapshot_type'        => 'hourly',
                    ...$this->mapSnapshotCounts($eventData),
                    'recorded_at'          => now(),
                ]);

                $centers = $event->historicalCenters()->get();

                foreach ($centers as $center) {

                    $centerData =
                        $analytics->getCenterAnalytics(

                            $event->event_id,

                            $center->evacuation_center_id
                        );

                    Analytic::create([
                        'evacuation_event_id'  => $event->event_id,
                        'evacuation_center_id' => $center->evacuation_center_id,
                        'snapshot_type'        => 'hourly',
                        ...$this->mapSnapshotCounts($centerData),
                        'recorded_at'          => now(),
                    ]);
                }
            }

            $job->update([

                'status_id' =>
                    $completedStatus->status_id,

                'finished_at' => now(),

                'message' =>
                    'Analytics snapshots generated successfully.',
            ]);

            $this->info(
                'Analytics snapshots generated.'
            );

        } catch (\Exception $e) {

            $job->update([

                'status_id' =>
                    $failedStatus->status_id,

                'finished_at' => now(),

                'message' => $e->getMessage(),
            ]);

            $this->error($e->getMessage());
        }
    }

    private function mapSnapshotCounts(array $data): array
    {
        $pop = (int) ($data['total_population'] ?? 0);

        return [
            'total_population' => $pop,
            'total_evacuees'   => $pop,
            'total_households' => (int) ($data['total_households'] ?? 0),
            'total_males'      => (int) ($data['male_count'] ?? 0),
            'total_females'    => (int) ($data['female_count'] ?? 0),
            'total_children'   => (int) ($data['children_count'] ?? 0),
            'total_adults'     => (int) ($data['adult_count'] ?? 0),
            'total_seniors'    => (int) ($data['elderly_count'] ?? 0),
            'total_pwd'        => (int) ($data['pwd_count'] ?? 0),
            'total_pregnant'   => (int) ($data['pregnant_count'] ?? 0),
        ];
    }
}