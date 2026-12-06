<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MoodResource;
use App\Models\DailyMoodCheckIn;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Mood check-in harian. "Hari ini" = tanggal lokal user (users.timezone),
 * jadi pasangan beda zona waktu tetap mendapat hari yang benar.
 */
class MoodController extends Controller
{
    public const MOODS = ['happy', 'sad', 'angry', 'loved', 'tired', 'anxious', 'excited'];

    /**
     * Mood berdua dalam rentang tanggal (?from=&to=, default 30 hari terakhir, maks 92 hari).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $today = $request->user()->localToday();

        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = $data['to'] ?? $today->toDateString();
        $from = $data['from'] ?? $today->subDays(29)->toDateString();

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 92) {
            $from = CarbonImmutable::parse($to)->subDays(92)->toDateString();
        }

        $moods = DailyMoodCheckIn::query()
            ->whereDate('check_in_date', '>=', $from)
            ->whereDate('check_in_date', '<=', $to)
            ->orderByDesc('check_in_date')
            ->orderBy('user_id')
            ->get();

        return MoodResource::collection($moods)->additional(['meta' => ['from' => $from, 'to' => $to]]);
    }

    /**
     * Isi atau ubah mood hari ini. 201 saat pertama kali, 200 saat mengubah.
     */
    public function upsertToday(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mood' => ['required', Rule::in(self::MOODS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $today = $user->localToday()->toDateString();

        [$mood, $created] = DB::transaction(function () use ($user, $today, $data) {
            $mood = DailyMoodCheckIn::where('user_id', $user->id)
                ->whereDate('check_in_date', $today)
                ->lockForUpdate()
                ->first();

            if ($mood === null) {
                $mood = DailyMoodCheckIn::create([
                    'user_id' => $user->id,
                    'mood' => $data['mood'],
                    'note' => $data['note'] ?? null,
                    'check_in_date' => $today,
                    'check_in_time' => now($user->timezone)->format('H:i:s'),
                ]);

                return [$mood, true];
            }

            $mood->update(['mood' => $data['mood'], 'note' => $data['note'] ?? null, 'is_updated' => true]);

            return [$mood, false];
        });

        $this->notifyPartner($user, $mood, $created);

        return (new MoodResource($mood->fresh()))->response()->setStatusCode($created ? 201 : 200);
    }

    /**
     * Ringkasan N hari terakhir (?days=, default 30): jumlah tiap mood per orang.
     */
    public function insights(Request $request): JsonResponse
    {
        $days = max(7, min(365, $request->integer('days', 30)));
        $user = $request->user();
        $partner = $user->partner();
        $from = $user->localToday()->subDays($days - 1)->toDateString();

        $moods = DailyMoodCheckIn::whereDate('check_in_date', '>=', $from)->get(['user_id', 'mood', 'check_in_date']);

        $countsFor = fn (?User $u) => $u === null ? [] : $moods->where('user_id', $u->id)->countBy('mood')->sortDesc()->all();
        $mine = $countsFor($user);
        $theirs = $countsFor($partner);

        $bothDays = $moods->groupBy(fn ($m) => $m->check_in_date->toDateString())
            ->filter(fn ($group) => $group->pluck('user_id')->unique()->count() === 2)
            ->count();

        return response()->json(['data' => [
            'days' => $days,
            'from' => $from,
            'me' => ['counts' => $mine, 'most_common' => array_key_first($mine), 'check_ins' => array_sum($mine)],
            'partner' => ['counts' => $theirs, 'most_common' => array_key_first($theirs), 'check_ins' => array_sum($theirs)],
            'both_checked_in_days' => $bothDays,
        ]]);
    }

    private function notifyPartner(User $user, DailyMoodCheckIn $mood, bool $created): void
    {
        $partner = $user->partner();

        if ($partner === null) {
            return;
        }

        Notification::create([
            'user_id' => $partner->id,
            'couple_id' => $user->couple_id,
            'type' => $created ? NotificationType::MoodCheckIn : NotificationType::MoodUpdate,
            'actor_id' => $user->id,
            'message' => $created
                ? "{$user->name} baru saja check-in mood: {$mood->mood_emoji}"
                : "{$user->name} mengubah mood menjadi: {$mood->mood_emoji}",
            'link' => '/moods',
        ]);
    }
}
