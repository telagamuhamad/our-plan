<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MomentResource;
use App\Models\Notification;
use App\Models\TimelinePost;
use App\Support\Media\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Momen (dulu "timeline"): teks, foto, atau voice note.
 */
class MomentController extends Controller
{
    private const AUDIO_TYPES = 'audio/mpeg,audio/mp3,audio/mp4,audio/x-m4a,audio/m4a,audio/aac,audio/webm,audio/ogg,audio/wav,audio/x-wav,video/webm,video/mp4';

    public function __construct(private MediaStorage $media) {}

    /**
     * Feed dengan cursor pagination (infinite scroll), terbaru dulu.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', TimelinePost::class);

        $moments = TimelinePost::query()
            ->with(['author', 'reactions'])
            ->withCount('comments')
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->cursorPaginate($this->perPage($request));

        return MomentResource::collection($moments);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', TimelinePost::class);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MomentResource::TYPE_FROM_API))],
            'content' => ['nullable', 'string', 'max:5000', 'required_if:type,text'],
            'attachment' => ['required_if:type,photo,voice', 'prohibited_if:type,text', 'file'],
            'duration_ms' => ['nullable', 'integer', 'min:1', 'max:120000'],
        ], [
            'content.required_if' => __('api.moment.content_required'),
            'attachment.required_if' => __('api.moment.attachment_required'),
        ]);

        $attributes = [
            'user_id' => $request->user()->id,
            'post_type' => MomentResource::TYPE_FROM_API[$data['type']],
            'content' => $data['content'] ?? null,
            'posted_at' => now(),
        ];

        $stored = null;

        if ($data['type'] !== 'text') {
            $request->validate($data['type'] === 'photo'
                ? ['attachment' => ['image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240']]
                : ['attachment' => ['mimetypes:'.self::AUDIO_TYPES, 'max:10240']]);

            $file = $request->file('attachment');
            $stored = $data['type'] === 'photo'
                ? $this->media->storeImage($file, 'moments')
                : $this->media->storeFile($file, 'moments');

            $attributes += [
                'attachment_path' => $stored->path,
                'thumb_path' => $stored->thumbPath,
                'width' => $stored->width,
                'height' => $stored->height,
                'attachment_mime_type' => $stored->mimeType,
                'attachment_size_bytes' => $stored->sizeBytes,
                'duration_ms' => $data['type'] === 'voice' ? ($data['duration_ms'] ?? null) : null,
            ];
        }

        try {
            $moment = TimelinePost::create($attributes);
        } catch (Throwable $e) {
            $stored && $this->media->delete(...$stored->paths());

            throw $e;
        }

        Notification::toPartnerOf($request->user(), NotificationType::Moment, 'moment_'.$data['type'], [
            'excerpt' => str((string) $moment->content)->squish()->limit(80),
        ], "/moments/{$moment->id}", $moment->id);

        return (new MomentResource($this->loaded($moment)))->response()->setStatusCode(201);
    }

    public function show(TimelinePost $moment): MomentResource
    {
        $this->authorize('view', $moment);

        return new MomentResource($this->loaded($moment));
    }

    /**
     * Hanya tulisan yang bisa diubah; media diganti dengan menghapus lalu memposting ulang.
     */
    public function update(Request $request, TimelinePost $moment): MomentResource
    {
        $this->authorize('update', $moment);

        $data = $request->validate([
            'content' => [$moment->post_type === 'text' ? 'required' : 'nullable', 'string', 'max:5000'],
        ]);

        $moment->update($data);

        return new MomentResource($this->loaded($moment));
    }

    public function destroy(TimelinePost $moment): Response
    {
        $this->authorize('delete', $moment);

        $this->media->delete($moment->attachment_path, $moment->thumb_path);
        $moment->delete();

        return response()->noContent();
    }

    private function loaded(TimelinePost $moment): TimelinePost
    {
        return $moment->fresh()->load(['author', 'reactions'])->loadCount('comments');
    }
}
