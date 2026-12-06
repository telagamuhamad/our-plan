<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\PostReaction;
use App\Models\TimelinePost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Satu reaksi emoji per user per momen.
 */
class MomentReactionController extends Controller
{
    public function update(Request $request, TimelinePost $moment): JsonResponse
    {
        $this->authorize('view', $moment);

        $data = $request->validate(['emoji' => ['required', Rule::in(array_keys(PostReaction::EMOJI_MAP))]]);
        $user = $request->user();

        $reaction = PostReaction::updateOrCreate(
            ['post_id' => $moment->id, 'user_id' => $user->id],
            ['emoji' => $data['emoji']],
        );

        if ($reaction->wasRecentlyCreated && (int) $moment->user_id !== (int) $user->id) {
            Notification::create([
                'user_id' => $moment->user_id,
                'couple_id' => $moment->couple_id,
                'type' => NotificationType::Reaction,
                'post_id' => $moment->id,
                'actor_id' => $user->id,
                'message' => "{$user->name} merespons momenmu dengan ".PostReaction::EMOJI_MAP[$data['emoji']],
                'link' => "/moments/{$moment->id}",
            ]);
        }

        return response()->json(['data' => $this->summary($moment, $user->id)]);
    }

    public function destroy(Request $request, TimelinePost $moment): Response
    {
        $this->authorize('view', $moment);

        PostReaction::where('post_id', $moment->id)->where('user_id', $request->user()->id)->delete();

        return response()->noContent();
    }

    /**
     * @return array{summary: array<string, int>, mine: string|null}
     */
    private function summary(TimelinePost $moment, int $userId): array
    {
        $reactions = PostReaction::where('post_id', $moment->id)->get(['user_id', 'emoji']);

        return [
            'summary' => $reactions->countBy('emoji')->all(),
            'mine' => $reactions->firstWhere('user_id', $userId)?->emoji,
        ];
    }
}
