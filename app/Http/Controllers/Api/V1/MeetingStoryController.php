<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MeetingStoryResource;
use App\Models\Meeting;
use App\Models\MeetingStory;
use App\Models\MeetingStoryPhoto;
use App\Models\Notification;
use App\Models\User;
use App\Support\Media\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Cerita Ketemuan: setelah ketemuan dimulai, masing-masing menulis highlight + maks. 3 foto.
 * Cerita pasangan baru terlihat setelah aku menulis ceritaku sendiri (disembunyikan di API).
 */
class MeetingStoryController extends Controller
{
    private const IMAGE_RULES = ['image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240'];

    public function __construct(private MediaStorage $media) {}

    /**
     * { can_write, mine, partner: { written, story } }.
     */
    public function index(Request $request, Meeting $meeting): JsonResponse
    {
        $this->authorize('view', $meeting);

        return $this->payload($request->user(), $meeting);
    }

    /**
     * Tulis / ubah ceritaku: { highlight }.
     */
    public function upsert(Request $request, Meeting $meeting): JsonResponse
    {
        $this->authorize('update', $meeting);
        $user = $request->user();
        $this->ensureStarted($user, $meeting);

        $data = $request->validate(['highlight' => ['required', 'string', 'max:2000']]);

        $story = MeetingStory::firstOrNew(['meeting_id' => $meeting->id, 'user_id' => $user->id]);
        $isNew = ! $story->exists;
        $story->highlight = trim($data['highlight']);
        $story->save();

        if ($isNew && ($partner = $user->partner())) {
            Notification::create([
                'user_id' => $partner->id,
                'couple_id' => $meeting->couple_id,
                'type' => NotificationType::MeetingStory,
                'actor_id' => $user->id,
                'message' => __('api.meeting_story.written', ['name' => $user->name, 'location' => $meeting->location]),
                'link' => "/plans/meetings/{$meeting->id}",
            ]);
        }

        return $this->payload($user, $meeting);
    }

    public function destroy(Request $request, Meeting $meeting): Response
    {
        $this->authorize('update', $meeting);
        $story = $this->myStory($request->user(), $meeting);

        if ($story) {
            $paths = $story->photos->flatMap(fn (MeetingStoryPhoto $p) => [$p->photo_path, $p->thumb_path])->all();
            $story->delete();
            $this->media->delete(...$paths);
        }

        return response()->noContent();
    }

    /**
     * Tambah satu foto ke ceritaku (cerita harus sudah ditulis).
     */
    public function storePhoto(Request $request, Meeting $meeting): JsonResponse
    {
        $this->authorize('update', $meeting);
        $user = $request->user();
        $story = $this->myStory($user, $meeting);

        $request->validate(['photo' => ['required', ...self::IMAGE_RULES]]);

        if (! $story) {
            throw ValidationException::withMessages(['photo' => __('api.meeting_story.write_first')]);
        }
        if ($story->photos()->count() >= MeetingStory::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photo' => __('api.meeting_story.max_photos', ['max' => MeetingStory::MAX_PHOTOS])]);
        }

        $stored = $this->media->storeImage($request->file('photo'), 'meeting-stories');

        try {
            DB::transaction(fn () => $story->photos()->create([
                'photo_path' => $stored->path,
                'thumb_path' => $stored->thumbPath,
                'width' => $stored->width,
                'height' => $stored->height,
                'mime_type' => $stored->mimeType,
                'size_bytes' => $stored->sizeBytes,
                'order' => (int) $story->photos()->max('order') + 1,
            ]));
        } catch (Throwable $e) {
            $this->media->delete(...$stored->paths());

            throw $e;
        }

        return $this->payload($user, $meeting)->setStatusCode(201);
    }

    public function destroyPhoto(Request $request, Meeting $meeting, MeetingStoryPhoto $photo): JsonResponse
    {
        $this->authorize('update', $meeting);
        $story = $this->myStory($request->user(), $meeting);

        // Foto milik cerita orang lain / ketemuan lain → 404, bukan 403 (tidak membocorkan keberadaannya).
        abort_if(! $story || (int) $photo->meeting_story_id !== (int) $story->id, 404);

        $photo->delete();
        $this->media->delete($photo->photo_path, $photo->thumb_path);

        return $this->payload($request->user(), $meeting);
    }

    private function myStory(User $user, Meeting $meeting): ?MeetingStory
    {
        return MeetingStory::with('photos')->where('meeting_id', $meeting->id)->where('user_id', $user->id)->first();
    }

    private function hasStarted(User $user, Meeting $meeting): bool
    {
        return $meeting->start_date !== null
            && substr((string) $meeting->start_date, 0, 10) <= $user->localToday()->toDateString();
    }

    private function ensureStarted(User $user, Meeting $meeting): void
    {
        if (! $this->hasStarted($user, $meeting)) {
            throw ValidationException::withMessages(['highlight' => __('api.meeting_story.not_started')]);
        }
    }

    private function payload(User $user, Meeting $meeting): JsonResponse
    {
        $stories = MeetingStory::with(['photos', 'author'])->where('meeting_id', $meeting->id)->get();
        $mine = $stories->firstWhere('user_id', $user->id);
        $partner = $stories->first(fn (MeetingStory $s) => (int) $s->user_id !== (int) $user->id);

        return response()->json(['data' => [
            'can_write' => $this->hasStarted($user, $meeting),
            'mine' => $mine ? new MeetingStoryResource($mine) : null,
            'partner' => [
                'written' => $partner !== null,
                // Isi cerita pasangan baru dikirim setelah aku menulis ceritaku.
                'story' => $partner && $mine ? new MeetingStoryResource($partner) : null,
            ],
        ]]);
    }
}
