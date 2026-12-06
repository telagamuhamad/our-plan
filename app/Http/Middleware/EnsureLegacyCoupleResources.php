<?php

namespace App\Http\Middleware;

use App\Models\Meeting;
use App\Models\MeetingFeedback;
use App\Models\Saving;
use App\Models\Travel;
use App\Models\TravelJournal;
use App\Models\TravelPhoto;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengaman untuk route lama (/api tanpa v1 dan web Blade) yang memakai ID
 * mentah, bukan route model binding.
 *
 * Setiap ID di URL dan di body yang menunjuk ke data milik couple dicek lewat
 * query yang sudah dibatasi CoupleScope. Bila datanya tidak ada atau milik
 * couple lain, request dihentikan dengan 404 sebelum masuk controller.
 * Controller lama banyak yang menelan exception (membalas 200/500), jadi
 * pengecekan dilakukan di sini.
 *
 * API v1 memakai route model binding + policy, tidak butuh middleware ini.
 * Dihapus bersama route lama di Fase 5.
 */
class EnsureLegacyCoupleResources
{
    /** @var array<string, class-string<Model>> */
    private const ROUTE_PARAMETERS = [
        'meetingId' => Meeting::class,
        'feedbackId' => MeetingFeedback::class,
        'travelId' => Travel::class,
        'photoId' => TravelPhoto::class,
        'journalId' => TravelJournal::class,
        'savingId' => Saving::class,
    ];

    /** @var array<string, class-string<Model>> */
    private const BODY_FIELDS = [
        'meeting_id' => Meeting::class,
        'travel_id' => Travel::class,
        'saving_id' => Saving::class,
        'source_saving_id' => Saving::class,
        'target_saving_id' => Saving::class,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::ROUTE_PARAMETERS as $parameter => $model) {
            $id = $request->route($parameter);

            if ($id !== null && ! $this->visible($model, $id)) {
                return $this->notFound($request);
            }
        }

        foreach (self::BODY_FIELDS as $field => $model) {
            $id = $request->input($field);

            if (is_scalar($id) && $id !== '' && ! $this->visible($model, $id)) {
                return $this->notFound($request);
            }
        }

        return $next($request);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function visible(string $model, mixed $id): bool
    {
        return $model::query()->whereKey($id)->exists();
    }

    private function notFound(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak ditemukan.',
            ], 404);
        }

        abort(404);
    }
}
