<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\Letter;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Surat "Buka Saat…". Isi surat yang belum dibuka TIDAK pernah dikirim ke penerima.
 */
class LetterController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $letters = Letter::with('sender')
            ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->latest()
            ->get()
            ->map(fn (Letter $letter) => $this->present($letter, $user));

        return response()->json(['data' => $letters]);
    }

    public function show(Request $request, Letter $letter): JsonResponse
    {
        $this->ensureParticipant($request->user(), $letter);

        return response()->json(['data' => $this->present($letter->load('sender'), $request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $partner = $user->partner();
        abort_if($partner === null, 422, __('api.letter.no_partner'));

        $letter = Letter::create([...$this->validated($request), 'sender_id' => $user->id, 'recipient_id' => $partner->id]);

        Notification::create([
            'user_id' => $partner->id,
            'couple_id' => $letter->couple_id,
            'type' => NotificationType::Letter,
            'actor_id' => $user->id,
            'message' => __('api.letter.received', ['name' => $user->name, 'when' => __('api.letter.when_'.$letter->unlock_type)]),
            'link' => "/letters/{$letter->id}",
        ]);

        return response()->json(['data' => $this->present($letter->load('sender'), $user)], 201);
    }

    public function update(Request $request, Letter $letter): JsonResponse
    {
        $this->ensureEditable($request->user(), $letter);
        $letter->update($this->validated($request, partial: true));

        return response()->json(['data' => $this->present($letter->load('sender'), $request->user())]);
    }

    public function destroy(Request $request, Letter $letter): Response
    {
        abort_unless($letter->sender_id === $request->user()->id, 403);
        $letter->delete();

        return response()->noContent();
    }

    public function open(Request $request, Letter $letter): JsonResponse
    {
        $user = $request->user();
        abort_unless($letter->recipient_id === $user->id, 403);

        if ($letter->opened_at === null) {
            if (! $letter->isUnlockedFor($user)) {
                throw ValidationException::withMessages(['letter' => __('api.letter.locked_'.$letter->unlock_type)]);
            }

            $letter->forceFill(['opened_at' => now()])->save();

            Notification::create([
                'user_id' => $letter->sender_id,
                'couple_id' => $letter->couple_id,
                'type' => NotificationType::LetterOpened,
                'actor_id' => $user->id,
                'message' => __('api.letter.opened', ['name' => $user->name, 'title' => $letter->title]),
                'link' => "/letters/{$letter->id}",
            ]);
        }

        return response()->json(['data' => $this->present($letter->load('sender'), $user)]);
    }

    /** @return array<string, mixed> */
    private function present(Letter $letter, User $user): array
    {
        $mine = $letter->sender_id === $user->id;
        $visible = $mine || $letter->opened_at !== null;

        return [
            'id' => $letter->id,
            'title' => $letter->title,
            'content' => $visible ? $letter->content : null,
            'unlock_type' => $letter->unlock_type,
            'unlock_at' => $letter->unlock_at?->toIso8601String(),
            'is_mine' => $mine,
            'sender' => ['id' => $letter->sender?->id, 'name' => $letter->sender?->name],
            'opened_at' => $letter->opened_at?->toIso8601String(),
            'can_open' => ! $mine && $letter->opened_at === null && $letter->isUnlockedFor($user),
            'created_at' => $letter->created_at?->toIso8601String(),
        ];
    }

    private function ensureParticipant(User $user, Letter $letter): void
    {
        abort_unless(in_array($user->id, [$letter->sender_id, $letter->recipient_id], true), 404);
    }

    private function ensureEditable(User $user, Letter $letter): void
    {
        abort_unless($letter->sender_id === $user->id, 403);
        abort_if($letter->opened_at !== null, 422, __('api.letter.already_opened'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'title' => [$required, 'string', 'max:150'],
            'content' => [$required, 'string', 'max:10000'],
            'unlock_type' => [$required, Rule::in(Letter::TYPES)],
            'unlock_at' => ['nullable', 'required_if:unlock_type,date', 'date', 'after:now'],
        ]);

        if (($data['unlock_type'] ?? null) !== null && $data['unlock_type'] !== 'date') {
            $data['unlock_at'] = null;
        }

        return $data;
    }
}
