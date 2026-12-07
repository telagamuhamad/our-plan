<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MeetingResource;
use App\Http\Resources\V1\MomentResource;
use App\Http\Resources\V1\MoodResource;
use App\Http\Resources\V1\QuestionResource;
use App\Http\Resources\V1\StatusResource;
use App\Http\Resources\V1\UserResource;
use App\Models\DailyMoodCheckIn;
use App\Models\Meeting;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\SpecialDate;
use App\Models\TimelinePost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Beranda dalam satu request (REVAMP_PLAN 5.5): siapa, jam berapa di sana,
 * kapan ketemu, mood hari ini, pertanyaan hari ini, momen terbaru, tabungan.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $couple = $user->couple;
        $partner = $couple->getPartner($user);
        $today = $user->localToday();

        // Mood "hari ini" masing-masing menurut tanggal lokalnya sendiri.
        $moods = DailyMoodCheckIn::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('user_id', $user->id)->whereDate('check_in_date', $today->toDateString()))
                ->when($partner, fn ($q) => $q->orWhere(fn ($q) => $q
                    ->where('user_id', $partner->id)
                    ->whereDate('check_in_date', $partner->localToday()->toDateString()))))
            ->get()
            ->keyBy('user_id');

        $nextMeeting = Meeting::query()
            ->where('end_date', '>=', $today->toDateString())
            ->orderBy('start_date')
            ->first();

        $moments = TimelinePost::query()
            ->with(['author', 'reactions'])
            ->withCount('comments')
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        $savings = Saving::query()->whereNull('completed_at')->get();

        return response()->json(['data' => [
            'greeting' => $this->greeting($user),
            'me' => $this->person($user, $moods),
            'partner' => $partner ? $this->person($partner, $moods) : null,
            'couple' => [
                'id' => $couple->id,
                'name' => $couple->name,
                'together_since' => $couple->together_since?->toDateString(),
                'days_together' => $couple->daysTogether($user),
            ],
            'next_meeting' => $nextMeeting ? new MeetingResource($nextMeeting) : null,
            'question_today' => new QuestionResource(QuestionController::todayFor($user)),
            'latest_moments' => MomentResource::collection($moments),
            'savings' => [
                'total_saved' => (int) $savings->sum('current_amount'),
                'total_target' => (int) $savings->whereNotNull('target_amount')->sum('target_amount'),
                // Tiga target terdekat ke selesai, untuk progress bar di beranda.
                'highlights' => $savings->filter(fn (Saving $s) => ! $s->is_shared && $s->target_amount)
                    ->sortByDesc('progress')
                    ->take(3)
                    ->map(fn (Saving $s) => [
                        'id' => $s->id,
                        'name' => $s->name,
                        'current_amount' => (int) $s->current_amount,
                        'target_amount' => (int) $s->target_amount,
                        'progress' => (float) $s->progress,
                    ])->values(),
            ],
            'unread_notifications' => Notification::where('user_id', $user->id)->where('is_read', false)->count(),
            'my_status' => ($mine = $user->activeStatus()) ? new StatusResource($mine) : null,
            'partner_status' => ($theirs = $partner?->activeStatus()) ? new StatusResource($theirs) : null,
            // Tanggal spesial terdekat dalam 30 hari ke depan.
            'upcoming_special_date' => SpecialDate::all()
                ->map(fn (SpecialDate $date) => SpecialDateController::present($date, $user))
                ->filter(fn (array $date) => $date['days_until'] !== null && $date['days_until'] <= 30)
                ->sortBy('days_until')
                ->first(),
        ]]);
    }

    /**
     * @param  Collection<int, DailyMoodCheckIn>  $moods
     * @return array<string, mixed>
     */
    private function person(User $person, $moods): array
    {
        $now = CarbonImmutable::now($person->timezone ?: 'Asia/Jakarta');
        $mood = $moods->get($person->id);

        return [
            'user' => new UserResource($person),
            'local_time' => $now->toIso8601String(),
            'utc_offset' => $now->format('P'),
            'is_daytime' => $now->hour >= 6 && $now->hour < 18,
            'mood_today' => $mood ? new MoodResource($mood) : null,
        ];
    }

    private function greeting(User $user): string
    {
        $hour = CarbonImmutable::now($user->timezone ?: 'Asia/Jakarta')->hour;

        return match (true) {
            $hour < 4 => 'malam',
            $hour < 11 => 'pagi',
            $hour < 15 => 'siang',
            $hour < 18 => 'sore',
            default => 'malam',
        };
    }
}
