<?php

namespace App\Domains\Notifications\Services;

use App\Domains\Authentication\Models\User;
use App\Domains\Notifications\Models\UserNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Dispatches in-app UserNotification records when staff users are @mentioned in comments.
 */
class CommentMentionNotificationService
{
    /**
     * Notify mentioned active staff users about a comment on an issue report or resource request.
     *
     * @param  array<int, string>  $mentionedUserIds
     * @param  array<string, mixed>  $context
     * @return array<int, string>  List of user_ids actually notified
     */
    public function notify(
        array $mentionedUserIds,
        User $author,
        string $entityType,
        string $entityId,
        string $entityTitle,
        int $commentId,
        string $commentBody,
        array $context = []
    ): array {
        $uniqueIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $mentionedUserIds),
            static fn (string $id) => $id !== '' && $id !== (string) $author->user_id
        )));

        if (empty($uniqueIds)) {
            return [];
        }

        $recipients = User::query()
            ->whereIn('user_id', $uniqueIds)
            ->whereIn('role_id', [
                User::ROLE_SUPER_ADMIN_ID,
                User::ROLE_EVAC_ADMIN_ID,
                User::ROLE_EVAC_PERSONNEL_ID,
            ])
            ->where(function ($query) {
                $query->where('is_active', 1)->orWhereNull('is_active');
            })
            ->whereNull('deleted_at')
            ->get(['user_id', 'first_name', 'last_name', 'name']);

        if ($recipients->isEmpty()) {
            return [];
        }

        $authorName = trim(($author->first_name ?? '') . ' ' . ($author->last_name ?? ''));
        if ($authorName === '') {
            $authorName = $author->name ?: ($author->email ? explode('@', $author->email)[0] : 'A team member');
        }

        $isIssue = $entityType === 'center_issue_report';
        $notifTitle = $isIssue
            ? 'Mentioned in Issue Report'
            : 'Mentioned in Resource Request';

        $snippet = Str::limit(preg_replace('/\s+/', ' ', trim($commentBody)) ?? '', 120);
        $message = "{$authorName} mentioned you on \"{$entityTitle}\" ({$entityId}): \"{$snippet}\"";

        $link = $isIssue
            ? '/center-issue-reports?open=' . urlencode($entityId)
            : '/resource-requests?open=' . urlencode($entityId);

        $data = array_merge($context, [
            'entity_type'          => $entityType,
            'comment_id'           => $commentId,
            'mentioned_by_user_id' => (string) $author->user_id,
            'mentioned_by_name'    => $authorName,
            'link'                 => $link,
        ]);

        if ($isIssue) {
            $data['report_id'] = $entityId;
        } else {
            $data['request_id'] = $entityId;
        }

        $notifiedIds = [];

        foreach ($recipients as $recipient) {
            try {
                UserNotification::create([
                    'user_id' => (string) $recipient->user_id,
                    'type'    => 'comment_mention',
                    'title'   => $notifTitle,
                    'message' => $message,
                    'data'    => $data,
                ]);
                $notifiedIds[] = (string) $recipient->user_id;
            } catch (\Throwable $e) {
                Log::error('[CommentMentionNotificationService] Failed to notify mentioned user: ' . $e->getMessage(), [
                    'recipient_user_id' => $recipient->user_id,
                    'entity_type'       => $entityType,
                    'entity_id'         => $entityId,
                    'comment_id'        => $commentId,
                ]);
            }
        }

        return $notifiedIds;
    }
}
