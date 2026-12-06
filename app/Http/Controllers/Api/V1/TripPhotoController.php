<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TripPhotoResource;
use App\Models\Travel;
use App\Models\TravelPhoto;
use App\Support\Media\MediaStorage;
use App\Support\Media\StoredMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Foto rencana jalan. Upload satu (photo) atau banyak sekaligus (photos[], maks 10).
 */
class TripPhotoController extends Controller
{
    private const IMAGE_RULES = ['image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240'];

    public function __construct(private MediaStorage $media) {}

    public function index(Request $request, Travel $trip): AnonymousResourceCollection
    {
        $this->authorize('view', $trip);

        return TripPhotoResource::collection($trip->photos()->paginate($this->perPage($request, 50)));
    }

    public function store(Request $request, Travel $trip): JsonResponse
    {
        $this->authorize('update', $trip);

        $request->validate([
            'photo' => ['required_without:photos', ...self::IMAGE_RULES],
            'photos' => ['required_without:photo', 'array', 'max:10'],
            'photos.*' => self::IMAGE_RULES,
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $files = $request->hasFile('photos') ? $request->file('photos') : [$request->file('photo')];
        $stored = [];

        try {
            $photos = DB::transaction(function () use ($files, $trip, $request, &$stored) {
                $order = (int) $trip->photos()->max('order');

                return collect($files)->map(function ($file) use ($trip, $request, &$stored, &$order) {
                    $media = $stored[] = $this->media->storeImage($file, 'travel-photos');

                    return $trip->photos()->create([
                        'uploaded_by' => $request->user()->id,
                        'photo_path' => $media->path,
                        'thumb_path' => $media->thumbPath,
                        'width' => $media->width,
                        'height' => $media->height,
                        'mime_type' => $media->mimeType,
                        'size_bytes' => $media->sizeBytes,
                        'caption' => $request->input('caption'),
                        'order' => ++$order,
                    ]);
                });
            });
        } catch (Throwable $e) {
            // File yang sudah tersimpan tidak boleh tertinggal tanpa baris database.
            $this->media->delete(...collect($stored)->flatMap(fn (StoredMedia $m) => $m->paths())->all());

            throw $e;
        }

        return TripPhotoResource::collection($photos)->response()->setStatusCode(201);
    }

    public function update(Request $request, Travel $trip, TravelPhoto $photo): TripPhotoResource
    {
        $this->authorize('update', $photo);

        $photo->update($request->validate(['caption' => ['present', 'nullable', 'string', 'max:255']]));

        return new TripPhotoResource($photo);
    }

    public function destroy(Travel $trip, TravelPhoto $photo): Response
    {
        $this->authorize('delete', $photo);

        $this->media->delete($photo->photo_path, $photo->thumb_path);
        $photo->delete();

        return response()->noContent();
    }

    /**
     * Urutkan ulang: { "ids": [5, 3, 9] } berisi semua/sebagian foto perjalanan ini.
     */
    public function reorder(Request $request, Travel $trip): AnonymousResourceCollection
    {
        $this->authorize('update', $trip);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', Rule::exists('travel_photos', 'id')->where('travel_id', $trip->id)->whereNull('deleted_at')],
        ]);

        DB::transaction(function () use ($data, $trip) {
            foreach ($data['ids'] as $index => $id) {
                $trip->photos()->whereKey($id)->update(['order' => $index]);
            }
        });

        return TripPhotoResource::collection($trip->photos()->get());
    }
}
