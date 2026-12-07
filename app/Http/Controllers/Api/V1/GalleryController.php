<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Media\MediaStorage;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Galeri bersama (REVAMP_PLAN 3.2): foto perjalanan, momen foto, dan foto Cerita Ketemuan
 * dalam satu daftar, terbaru dulu. Pengelompokan per bulan dilakukan di klien.
 *
 * Query builder (bukan Eloquent) supaya bisa UNION, jadi couple_id dan deleted_at
 * difilter manual di setiap sumber.
 */
class GalleryController extends Controller
{
    public function __construct(private MediaStorage $media) {}

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'source' => ['sometimes', Rule::in(['all', 'trip', 'moment', 'story'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $coupleId = (int) $request->user()->couple_id;
        $source = $request->input('source', 'all');

        $queries = array_filter([
            'trip' => $source === 'all' || $source === 'trip' ? $this->tripPhotos($coupleId) : null,
            'moment' => $source === 'all' || $source === 'moment' ? $this->momentPhotos($coupleId) : null,
            'story' => $source === 'all' || $source === 'story' ? $this->storyPhotos($coupleId) : null,
        ]);

        $union = array_shift($queries);
        foreach ($queries as $other) {
            $union->unionAll($other);
        }

        // Dibungkus subquery: urutan & paginasi berlaku untuk gabungan, dan kolom tidak ambigu.
        $page = DB::query()->fromSub($union, 'g')
            ->orderByDesc('taken_at')
            ->orderBy('source')
            ->orderByDesc('id')
            ->simplePaginate($this->perPage($request, 60));

        return response()->json([
            'data' => collect($page->items())->map(fn ($row) => [
                'key' => "{$row->source}-{$row->id}",
                'id' => (int) $row->id,
                'source' => $row->source,
                'parent_id' => (int) $row->parent_id,
                'parent_title' => $row->parent_title,
                'meeting_id' => $row->meeting_id === null ? null : (int) $row->meeting_id,
                'caption' => $row->caption === null ? null : Str::limit($row->caption, 140),
                'url' => $this->media->url($row->path),
                'thumb_url' => $this->media->url($row->thumb_path ?? $row->path),
                'width' => $row->width === null ? null : (int) $row->width,
                'height' => $row->height === null ? null : (int) $row->height,
                'taken_at' => $row->taken_at ? Carbon::parse($row->taken_at)->toIso8601String() : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'has_more' => $page->hasMorePages(), 'per_page' => $page->perPage()],
        ]);
    }

    private function tripPhotos(int $coupleId): Builder
    {
        return DB::table('travel_photos as p')
            ->join('travels as t', 't.id', '=', 'p.travel_id')
            ->where('p.couple_id', $coupleId)
            ->whereNull('p.deleted_at')
            ->whereNull('t.deleted_at')
            ->select([
                'p.id', DB::raw("'trip' as source"), 'p.travel_id as parent_id', 't.destination as parent_title', 't.meeting_id',
                'p.caption', 'p.photo_path as path', 'p.thumb_path', 'p.width', 'p.height', 'p.created_at as taken_at',
            ]);
    }

    private function momentPhotos(int $coupleId): Builder
    {
        return DB::table('timeline_posts as m')
            ->where('m.couple_id', $coupleId)
            ->where('m.post_type', 'photo')
            ->whereNotNull('m.attachment_path')
            ->whereNull('m.deleted_at')
            ->select([
                'm.id', DB::raw("'moment' as source"), 'm.id as parent_id', DB::raw('NULL as parent_title'), DB::raw('NULL as meeting_id'),
                'm.content as caption', 'm.attachment_path as path', 'm.thumb_path', 'm.width', 'm.height', DB::raw('COALESCE(m.posted_at, m.created_at) as taken_at'),
            ]);
    }

    private function storyPhotos(int $coupleId): Builder
    {
        return DB::table('meeting_story_photos as sp')
            ->join('meeting_stories as s', 's.id', '=', 'sp.meeting_story_id')
            ->join('meetings as mt', 'mt.id', '=', 's.meeting_id')
            ->where('sp.couple_id', $coupleId)
            ->whereNull('mt.deleted_at')
            ->select([
                'sp.id', DB::raw("'story' as source"), 's.meeting_id as parent_id', 'mt.location as parent_title', 's.meeting_id',
                DB::raw('NULL as caption'), 'sp.photo_path as path', 'sp.thumb_path', 'sp.width', 'sp.height', 'sp.created_at as taken_at',
            ]);
    }
}
