<?php

namespace App\Domains\ResourceRequests\Controllers;

use App\Domains\Notifications\Services\CommentMentionNotificationService;
use App\Domains\ResourceRequests\Models\ResourceRequest;
use App\Domains\ResourceRequests\Models\ResourceRequestComment;
use App\Http\Controllers\API\BaseApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ResourceRequestCommentController extends BaseApiController
{
    public function index(string $id)
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        $resourceRequest = $this->findAuthorizedRequest($id);
        if (!$resourceRequest) {
            return response()->json(['message' => 'Resource request not found.'], 404);
        }

        $comments = ResourceRequestComment::with(['author.role'])
            ->where('request_id', $resourceRequest->request_id)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(fn (ResourceRequestComment $comment) => $this->formatComment($comment));

        return response()->json([
            'data' => $comments,
        ]);
    }

    public function store(Request $request, string $id, CommentMentionNotificationService $mentionNotifier)
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        $resourceRequest = $this->findAuthorizedRequest($id);
        if (!$resourceRequest) {
            return response()->json(['message' => 'Resource request not found.'], 404);
        }

        $validated = $request->validate([
            'body'                 => ['required', 'string', 'min:1', 'max:2000'],
            'mentioned_user_ids'   => ['nullable', 'array', 'max:20'],
            'mentioned_user_ids.*' => ['string', 'max:255'],
        ]);

        $user = Auth::user();
        $body = trim($validated['body']);

        $comment = ResourceRequestComment::create([
            'request_id' => $resourceRequest->request_id,
            'user_id'    => (string) $user->user_id,
            'body'       => $body,
        ]);

        $comment->load(['author.role']);

        $title = trim((string) ($resourceRequest->resource_type ?: $resourceRequest->item_name ?: 'Resource Request'));

        $notifiedUserIds = $mentionNotifier->notify(
            mentionedUserIds: $validated['mentioned_user_ids'] ?? [],
            author: $user,
            entityType: 'resource_request',
            entityId: (string) $resourceRequest->request_id,
            entityTitle: $title,
            commentId: (int) $comment->comment_id,
            commentBody: $body,
            context: [
                'evacuation_center_id' => $resourceRequest->evacuation_center_id,
            ]
        );

        return response()->json([
            'message'           => 'Comment added successfully.',
            'data'              => $this->formatComment($comment),
            'notified_user_ids' => $notifiedUserIds,
        ], 201);
    }

    public function destroy(string $id, int $commentId)
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        $resourceRequest = $this->findAuthorizedRequest($id);
        if (!$resourceRequest) {
            return response()->json(['message' => 'Resource request not found.'], 404);
        }

        $comment = ResourceRequestComment::where('request_id', $resourceRequest->request_id)
            ->where('comment_id', $commentId)
            ->first();

        if (!$comment) {
            return response()->json(['message' => 'Comment not found.'], 404);
        }

        $user = Auth::user();
        $isOwner = (string) $comment->user_id === (string) $user->user_id;
        $isAdmin = $user->isSuperAdmin() || $user->isEvacAdmin();

        if (!$isOwner && !$isAdmin) {
            return response()->json(['message' => 'You are not authorized to delete this comment.'], 403);
        }

        $comment->delete();

        return response()->json([
            'message' => 'Comment deleted successfully.',
        ]);
    }

    private function findAuthorizedRequest(string $id): ?ResourceRequest
    {
        $user = Auth::user();
        $query = ResourceRequest::where('request_id', $id);

        if ($user->isEvacPersonnel() && $user->assigned_center_id !== null) {
            $query->where('evacuation_center_id', (string) $user->assigned_center_id);
        }

        return $query->first();
    }

    private function formatComment(ResourceRequestComment $comment): array
    {
        $author = $comment->author;
        $name = trim(($author?->first_name ?? '') . ' ' . ($author?->last_name ?? ''));
        if ($name === '') {
            $name = $author?->name ?: ($author?->email ? explode('@', $author->email)[0] : 'Staff Member');
        }

        return [
            'comment_id' => $comment->comment_id,
            'request_id' => $comment->request_id,
            'user_id'    => $comment->user_id,
            'body'       => $comment->body,
            'created_at' => $comment->created_at?->toISOString(),
            'updated_at' => $comment->updated_at?->toISOString(),
            'author'     => $author ? [
                'user_id'    => $author->user_id,
                'name'       => $name,
                'first_name' => $author->first_name,
                'last_name'  => $author->last_name,
                'email'      => $author->email,
                'role_key'   => $author->role?->role_key,
                'role_name'  => $author->role?->role_name,
            ] : null,
        ];
    }
}
