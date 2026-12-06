<?php

use App\Models\Couple;
use App\Models\CoupleGoal;
use App\Models\CoupleTask;
use App\Models\DailyMoodCheckIn;
use App\Models\DailyQuestion;
use App\Models\Meeting;
use App\Models\Notification;
use App\Models\RecurringSaving;
use App\Models\Saving;
use App\Models\TimelinePost;
use App\Models\Travel;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| Isolasi couple (temuan 1.1 di REVAMP_PLAN.md)
|--------------------------------------------------------------------------
|
| User couple A tidak boleh melihat atau mengubah data couple B. Semua data
| couple B diberi penanda RAHASIA_B supaya kebocoran di endpoint daftar
| mudah dideteksi tanpa bergantung pada bentuk JSON.
|
| Fase 0 menemukan 19 endpoint bocor (Meeting, Travel, Tabungan). Sejak
| Fase 1 semuanya tertutup lewat kolom couple_id + CoupleScope
| (App\Models\Concerns\BelongsToCouple) dan middleware
| couple.legacy-resources untuk route lama.
|
*/

const RAHASIA_B = 'RAHASIA-COUPLE-B';

beforeEach(function () {
    $a = Couple::factory()->create();
    $b = Couple::factory()->create();
    $stranger = $b->userOne;

    $meeting = Meeting::factory()->create(['travelling_user_id' => $stranger->id, 'location' => RAHASIA_B]);
    $saving = Saving::factory()->create([
        'user_id' => $stranger->id,
        'name' => RAHASIA_B,
        'target_amount' => 5000000,
        'current_amount' => 500000,
    ]);

    $this->b = [
        'meeting' => $meeting,
        'travel' => Travel::factory()->create(['meeting_id' => $meeting->id, 'destination' => RAHASIA_B]),
        'saving' => $saving,
        'recurring' => RecurringSaving::factory()->create([
            'saving_id' => $saving->id,
            'user_id' => $stranger->id,
            'name' => RAHASIA_B,
        ]),
        'post' => TimelinePost::factory()->create(['couple_id' => $b->id, 'user_id' => $stranger->id, 'content' => RAHASIA_B]),
        'goal' => CoupleGoal::factory()->create(['couple_id' => $b->id, 'created_by' => $stranger->id, 'title' => RAHASIA_B]),
        'task' => CoupleTask::factory()->create(['couple_id' => $b->id, 'created_by' => $stranger->id, 'title' => RAHASIA_B]),
        'mood' => DailyMoodCheckIn::factory()->create(['couple_id' => $b->id, 'user_id' => $stranger->id, 'note' => RAHASIA_B]),
        'question' => DailyQuestion::factory()->create(['couple_id' => $b->id, 'question' => RAHASIA_B]),
        'notification' => Notification::factory()->create([
            'couple_id' => $b->id,
            'user_id' => $stranger->id,
            'actor_id' => $b->user_two_id,
            'message' => RAHASIA_B,
        ]),
    ];

    $this->me = $a->userOne;
    $this->mySaving = Saving::factory()->create(['user_id' => $this->me->id]);
    $myMeeting = Meeting::factory()->create(['travelling_user_id' => $this->me->id]);
    $this->myTravel = Travel::factory()->create(['meeting_id' => $myMeeting->id]);

    Sanctum::actingAs($this->me);
});

function isolationCase(string $key, Closure $body): void
{
    it("isolates couple data: {$key}", $body);
}

/*
| 1. Endpoint daftar: harus 200 dan tidak memuat data couple B.
*/
$listEndpoints = [
    'GET meetings.index' => '/api/meetings/index',
    'GET meetings.countdown' => '/api/meetings/countdown',
    'GET travels.index' => '/api/travels/index',
    'GET savings.index' => '/api/savings/index',
    'GET recurring-savings.index' => '/api/recurring-savings',
    'GET timeline.index' => '/api/timeline/index',
    'GET goals.index' => '/api/goals',
    'GET tasks.index' => '/api/tasks',
    'GET mood.index' => '/api/mood',
    'GET questions.index' => '/api/questions',
    'GET notifications.index' => '/api/notifications',
];

foreach ($listEndpoints as $key => $uri) {
    isolationCase($key, function () use ($uri) {
        $response = $this->getJson($uri);

        $response->assertOk();
        expect($response->getContent())->not->toContain(RAHASIA_B);
    });
}

/*
| 2. Endpoint detail: data couple B harus dijawab 403 atau 404.
*/
$showEndpoints = [
    'GET meetings.show' => fn (array $b) => "/api/meetings/show/{$b['meeting']->id}",
    'GET meetings.feedback.index' => fn (array $b) => "/api/meetings/{$b['meeting']->id}/feedback",
    'GET travels.show' => fn (array $b) => "/api/travels/show/{$b['travel']->id}",
    'GET travels.photos.index' => fn (array $b) => "/api/travels/{$b['travel']->id}/photos",
    'GET travels.journals.index' => fn (array $b) => "/api/travels/{$b['travel']->id}/journals",
    'GET savings.show' => fn (array $b) => "/api/savings/show/{$b['saving']->id}",
    'GET recurring-savings.show' => fn (array $b) => "/api/recurring-savings/{$b['recurring']->id}",
    'GET timeline.show' => fn (array $b) => "/api/timeline/show/{$b['post']->id}",
    'GET timeline.comments' => fn (array $b) => "/api/timeline/comments/{$b['post']->id}",
    'GET goals.show' => fn (array $b) => "/api/goals/{$b['goal']->id}",
    'GET tasks.show' => fn (array $b) => "/api/tasks/{$b['task']->id}",
];

foreach ($showEndpoints as $key => $uri) {
    isolationCase($key, function () use ($uri) {
        $response = $this->getJson($uri($this->b));

        expect($response->status())->toBeIn([403, 404]);
    });
}

/*
| 3. Endpoint yang mengubah data: harus 403/404 DAN data couple B tidak berubah.
|    Format: [method, uri, payload, cek bahwa data B masih utuh].
*/
$mutations = [
    'DELETE meetings.destroy' => ['DELETE', fn ($b) => "/api/meetings/destroy/{$b['meeting']->id}", [],
        fn ($b) => Meeting::whereKey($b['meeting']->id)->exists()],
    'PUT meetings.update' => ['PUT', fn ($b) => "/api/meetings/update/{$b['meeting']->id}",
        ['location' => 'DIUBAH', 'start_date' => today()->addDays(5)->toDateString(), 'end_date' => today()->addDays(6)->toDateString()],
        fn ($b) => Meeting::find($b['meeting']->id)?->location === RAHASIA_B],
    'DELETE travels.destroy' => ['DELETE', fn ($b) => "/api/travels/destroy/{$b['travel']->id}", [],
        fn ($b) => Travel::whereKey($b['travel']->id)->exists()],
    'PUT travels.update' => ['PUT', fn ($b) => "/api/travels/update/{$b['travel']->id}", ['destination' => 'DIUBAH'],
        fn ($b) => Travel::find($b['travel']->id)?->destination === RAHASIA_B],
    'PATCH travels.complete-travel' => ['PATCH', fn ($b) => "/api/travels/complete-travel/{$b['travel']->id}", [],
        fn ($b) => ! (bool) Travel::find($b['travel']->id)?->completed],
    'DELETE savings.destroy' => ['DELETE', fn ($b) => "/api/savings/destroy/{$b['saving']->id}", [],
        fn ($b) => Saving::whereKey($b['saving']->id)->exists()],
    'PUT savings.update' => ['PUT', fn ($b) => "/api/savings/update/{$b['saving']->id}", ['name' => 'DIUBAH', 'target_amount' => 1000],
        fn ($b) => Saving::find($b['saving']->id)?->name === RAHASIA_B],
    'POST savings.transactions.store' => ['POST', fn ($b) => "/api/savings/{$b['saving']->id}/transactions", ['type' => 'withdrawal', 'amount' => 1000],
        fn ($b) => (string) Saving::find($b['saving']->id)?->current_amount === (string) $b['saving']->current_amount],
    'POST savings.transfer' => ['POST', fn ($b) => '/api/savings/transfer', 'transfer',
        fn ($b) => (string) Saving::find($b['saving']->id)?->current_amount === (string) $b['saving']->current_amount],
    // FK di body yang menunjuk data couple lain juga ditolak.
    'POST savings.transfer (into foreign saving)' => ['POST', fn ($b) => '/api/savings/transfer', 'transfer-into-foreign',
        fn ($b) => (string) Saving::find($b['saving']->id)?->current_amount === (string) $b['saving']->current_amount],
    'PUT travels.update (own travel → foreign meeting)' => ['PUT', 'my-travel', 'move-to-foreign-meeting',
        fn ($b) => Travel::where('meeting_id', $b['meeting']->id)->count() === 1],
    'DELETE recurring-savings.destroy' => ['DELETE', fn ($b) => "/api/recurring-savings/{$b['recurring']->id}", [],
        fn ($b) => RecurringSaving::whereKey($b['recurring']->id)->exists()],
    'POST recurring-savings.pause' => ['POST', fn ($b) => "/api/recurring-savings/{$b['recurring']->id}/pause", [],
        fn ($b) => RecurringSaving::find($b['recurring']->id)?->paused_at === null],
    'DELETE timeline.destroy' => ['DELETE', fn ($b) => "/api/timeline/destroy/{$b['post']->id}", [],
        fn ($b) => TimelinePost::whereKey($b['post']->id)->exists()],
    'POST timeline.react' => ['POST', fn ($b) => "/api/timeline/react/{$b['post']->id}", ['emoji' => 'heart'],
        fn ($b) => $b['post']->reactions()->count() === 0],
    'POST timeline.comment' => ['POST', fn ($b) => "/api/timeline/comment/{$b['post']->id}", ['content' => 'DIUBAH'],
        fn ($b) => $b['post']->comments()->count() === 0],
    'DELETE goals.destroy' => ['DELETE', fn ($b) => "/api/goals/{$b['goal']->id}", [],
        fn ($b) => CoupleGoal::whereKey($b['goal']->id)->exists()],
    'PUT goals.update' => ['PUT', fn ($b) => "/api/goals/{$b['goal']->id}", ['title' => 'DIUBAH'],
        fn ($b) => CoupleGoal::find($b['goal']->id)?->title === RAHASIA_B],
    'POST goals.mark-completed' => ['POST', fn ($b) => "/api/goals/{$b['goal']->id}/mark-completed", [],
        fn ($b) => CoupleGoal::find($b['goal']->id)?->status === $b['goal']->status],
    'DELETE tasks.destroy' => ['DELETE', fn ($b) => "/api/tasks/{$b['task']->id}", [],
        fn ($b) => CoupleTask::whereKey($b['task']->id)->exists()],
    'PUT tasks.update' => ['PUT', fn ($b) => "/api/tasks/{$b['task']->id}", ['title' => 'DIUBAH'],
        fn ($b) => CoupleTask::find($b['task']->id)?->title === RAHASIA_B],
    'POST tasks.toggle' => ['POST', fn ($b) => "/api/tasks/toggle/{$b['task']->id}", [],
        fn ($b) => ! (bool) CoupleTask::find($b['task']->id)?->is_completed],
    'DELETE mood.destroy' => ['DELETE', fn ($b) => "/api/mood/{$b['mood']->id}", [],
        fn ($b) => DailyMoodCheckIn::whereKey($b['mood']->id)->exists()],
    'PUT mood.update' => ['PUT', fn ($b) => "/api/mood/{$b['mood']->id}", ['mood' => 'happy', 'note' => 'DIUBAH'],
        fn ($b) => DailyMoodCheckIn::find($b['mood']->id)?->note === RAHASIA_B],
    'DELETE notifications.destroy' => ['DELETE', fn ($b) => "/api/notifications/{$b['notification']->id}", [],
        fn ($b) => Notification::whereKey($b['notification']->id)->exists()],
    'POST notifications.mark-read' => ['POST', fn ($b) => "/api/notifications/{$b['notification']->id}/mark-read", [],
        fn ($b) => ! (bool) Notification::find($b['notification']->id)?->is_read],
];

foreach ($mutations as $key => [$method, $uri, $payload, $untouched]) {
    isolationCase($key, function () use ($method, $uri, $payload, $untouched) {
        $payload = match ($payload) {
            'transfer' => [
                'source_saving_id' => $this->b['saving']->id,
                'target_saving_id' => $this->mySaving->id,
                'amount' => 1,
            ],
            'transfer-into-foreign' => [
                'source_saving_id' => $this->mySaving->id,
                'target_saving_id' => $this->b['saving']->id,
                'amount' => 1,
            ],
            'move-to-foreign-meeting' => [
                'destination' => 'DIUBAH',
                'meeting_id' => $this->b['meeting']->id,
            ],
            default => $payload,
        };

        $uri = $uri === 'my-travel'
            ? "/api/travels/update/{$this->myTravel->id}"
            : $uri($this->b);

        $response = $this->json($method, $uri, $payload);

        // Cek isi database tanpa user login, supaya CoupleScope tidak ikut
        // menyembunyikan data couple B dari pengecekan ini.
        auth()->forgetGuards();

        expect($response->status())->toBeIn([403, 404])
            ->and($untouched($this->b))->toBeTrue();
    });
}
