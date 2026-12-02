<?php

namespace App\Domains\CenterIssueReports\Actions;

use App\Domains\CenterIssueReports\Repositories\CenterIssueReportRepositoryInterface;
use App\Domains\CenterIssueReports\DTOs\CenterIssueReportDTO;
use App\Domains\CenterIssueReports\Models\CenterIssueReport;
use App\Domains\Authentication\Models\User;
use Illuminate\Http\UploadedFile;
use Exception;

class UpdateCenterIssueReportAction
{
    public function __construct(
        private CenterIssueReportRepositoryInterface $repository
    ) {}

    public function execute(string $id, CenterIssueReportDTO $dto, User $user, int|string|null $enforcedCenterId = null, array|UploadedFile|null $attachments = null): CenterIssueReport
    {
        $report = $this->repository->getReportById($id, $enforcedCenterId);

        if (!$report) {
            throw new Exception("Report not found or unauthorized.", 404);
        }

        if ($report->status && $report->status->status_key !== 'open') {
            throw new Exception("Only open reports can be edited.", 400);
        }

        if ($user->isEvacPersonnel()) {
            if ($report->reported_by !== $user->user_id) {
                throw new Exception("You can only update your own report.", 403);
            }
        }

        $data = $dto->toArray();
        if (!empty($attachments)) {
            $fileList = is_array($attachments) ? $attachments : [$attachments];
            $storedPaths = [];
            foreach ($fileList as $file) {
                if ($file instanceof UploadedFile) {
                    $storedPaths[] = $file->store('center_issues', 'public');
                }
            }
            if (!empty($storedPaths)) {
                $data['attachment_path'] = json_encode($storedPaths);
            }
        }

        return $this->repository->updateReport($report, $data);
    }
}
