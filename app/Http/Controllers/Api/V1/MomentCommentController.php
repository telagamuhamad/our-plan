<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CommentResource;
use App\Models\Notification;
use App\Models\PostComment;
use App\Models\TimelinePost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Komentar momen, urut dari yang terlama (seperti percakapan).
 */
class MomentCommentController extends Controller
{
    public function index(Request $request, TimelinePost $moment): AnonymousResourceCollection
    {
        $this->authorize('view', $moment);

        $comments = PostComment::where('post_id', $moment->id)
            ->with('author')
            ->orderBy('commented_at')
            ->orderBy('id')
            ->paginate($this->perPage($request, 50));

        return CommentResource::collection($comments);
    }

    public function store(Request $request, TimelinePost $moment): JsonResponse
    {
        $this->authorize('view', $moment);

        $data = $request->validate(['content' => ['required', 'string', 'max:1000']]);
        $user = $request->user();

        // Disimpan apa adanya (bukan di-escape); klien wajib menampilkan sebagai teks.
        $comment = PostComment::create([
            'post_id' => $moment->id,
            'user_id' => $user->id,
            'content' => trim($data['content']),
            'commented_at' => now(),
        ]);

        if ((int) $moment->user_id !== (int) $user->id) {
            Notification::create([
                'user_id' => $moment->user_id,
                'couple_id' => $moment->couple_id,
                'type' => NotificationType::Comment,
                'post_id' => $moment->id,
                'actor_id' => $user->id,
                'message' => "{$user->name} berkomentar: \"".Str::limit($comment->content, 50).'"',
                'link' => "/moments/{$moment->id}",
            ]);
        }

        return (new CommentResource($comment->load('author')))->response()->setStatusCode(201);
    }

    public function destroy(TimelinePost $moment, PostComment $comment): Response
    {
        $this->authorize('delete', $comment);

        $comment->delete();

        return response()->noContent();
    }
}
