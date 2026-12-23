<?php

use App\Models\CoupleGoal;
use App\Models\CoupleTask;
use App\Models\DailyQuestion;
use App\Models\FinancePocket;
use App\Models\FinanceTransaction;
use App\Models\Meeting;
use App\Models\Notification;
use App\Models\PostComment;
use App\Models\RecurringSaving;
use App\Models\Saving;
use App\Models\SavingCategory;
use App\Models\TimelinePost;
use App\Models\Travel;
use App\Models\TravelJournal;
use App\Models\TravelPhoto;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
| Isolasi couple di API v1: data couple lain selalu 404 (baca, ubah, hapus),
| dan ID couple lain di body ditolak validasi.
*/

beforeEach(function () {
    Storage::fake('media');

    // Couple lain beserta datanya (dibuat sebelum ada user login).
    [$other, $otherOne] = pairedCouple();
    $meeting = Meeting::factory()->create(['travelling_user_id' => $otherOne->id]);
    $trip = Travel::factory()->create(['meeting_id' => $meeting->id]);
    $saving = Saving::factory()->create(['user_id' => $otherOne->id]);
    $goal = CoupleGoal::factory()->create(['couple_id' => $other->id]);
    $pocket = FinancePocket::factory()->create(['user_id' => $otherOne->id]);
    $moment = TimelinePost::factory()->create(['couple_id' => $other->id]);

    $this->foreign = [
        'meeting' => $meeting,
        'trip' => $trip,
        'photo' => TravelPhoto::factory()->create(['travel_id' => $trip->id]),
        'journal' => TravelJournal::factory()->create(['travel_id' => $trip->id]),
        'moment' => $moment,
        'comment' => PostComment::factory()->create(['post_id' => $moment->id]),
        'goal' => $goal,
        'task' => CoupleTask::factory()->create(['couple_id' => $other->id, 'goal_id' => $goal->id]),
        'saving' => $saving,
        'pocket' => $pocket,
        'finance' => FinanceTransaction::factory()->create(['pocket_id' => $pocket->id]),
        'recurring' => RecurringSaving::factory()->create(['saving_id' => $saving->id, 'user_id' => $otherOne->id]),
        'category' => tap(SavingCategory::factory()->make(), function ($c) use ($other) {
            $c->couple_id = $other->id;
            $c->save();
        }),
        'question' => DailyQuestion::factory()->create(['couple_id' => $other->id]),
        'notification' => Notification::factory()->create(['couple_id' => $other->id]),
    ];

    [$this->couple, $this->me] = pairedCouple();
    Sanctum::actingAs($this->me);
});

dataset('foreign endpoints', [
    'meeting show' => ['get', '/api/v1/meetings/{meeting}'],
    'meeting update' => ['patch', '/api/v1/meetings/{meeting}'],
    'meeting delete' => ['delete', '/api/v1/meetings/{meeting}'],
    'trip show' => ['get', '/api/v1/trips/{trip}'],
    'trip update' => ['patch', '/api/v1/trips/{trip}'],
    'trip delete' => ['delete', '/api/v1/trips/{trip}'],
    'trip photos' => ['get', '/api/v1/trips/{trip}/photos'],
    'trip photo upload' => ['post', '/api/v1/trips/{trip}/photos'],
    'trip photo delete' => ['delete', '/api/v1/trips/{trip}/photos/{photo}'],
    'trip photo order' => ['patch', '/api/v1/trips/{trip}/photos/order'],
    'journal show' => ['get', '/api/v1/journals/{journal}'],
    'journal update' => ['patch', '/api/v1/journals/{journal}'],
    'journal favorite' => ['post', '/api/v1/journals/{journal}/favorite'],
    'moment show' => ['get', '/api/v1/moments/{moment}'],
    'moment update' => ['patch', '/api/v1/moments/{moment}'],
    'moment delete' => ['delete', '/api/v1/moments/{moment}'],
    'moment react' => ['put', '/api/v1/moments/{moment}/reaction'],
    'moment comments' => ['get', '/api/v1/moments/{moment}/comments'],
    'moment comment' => ['post', '/api/v1/moments/{moment}/comments'],
    'comment delete' => ['delete', '/api/v1/moments/{moment}/comments/{comment}'],
    'goal show' => ['get', '/api/v1/goals/{goal}'],
    'goal update' => ['patch', '/api/v1/goals/{goal}'],
    'goal delete' => ['delete', '/api/v1/goals/{goal}'],
    'task show' => ['get', '/api/v1/tasks/{task}'],
    'task update' => ['patch', '/api/v1/tasks/{task}'],
    'task delete' => ['delete', '/api/v1/tasks/{task}'],
    'saving show' => ['get', '/api/v1/savings/{saving}'],
    'saving update' => ['patch', '/api/v1/savings/{saving}'],
    'saving delete' => ['delete', '/api/v1/savings/{saving}'],
    'saving transactions' => ['get', '/api/v1/savings/{saving}/transactions'],
    'saving deposit' => ['post', '/api/v1/savings/{saving}/transactions'],
    'recurring show' => ['get', '/api/v1/recurring-savings/{recurring}'],
    'recurring update' => ['patch', '/api/v1/recurring-savings/{recurring}'],
    'category show' => ['get', '/api/v1/saving-categories/{category}'],
    'category update' => ['patch', '/api/v1/saving-categories/{category}'],
    'category delete' => ['delete', '/api/v1/saving-categories/{category}'],
    'pocket update' => ['patch', '/api/v1/finance/pockets/{pocket}'],
    'pocket delete' => ['delete', '/api/v1/finance/pockets/{pocket}'],
    'finance update' => ['patch', '/api/v1/finance/transactions/{finance}'],
    'finance delete' => ['delete', '/api/v1/finance/transactions/{finance}'],
    'question answer' => ['put', '/api/v1/questions/{question}/answer'],
    'notification delete' => ['delete', '/api/v1/notifications/{notification}'],
]);

it('hides other couples data with 404', function (string $method, string $uri) {
    $url = preg_replace_callback('/\{(\w+)\}/', fn ($m) => $this->foreign[$m[1]]->id, $uri);

    $this->json($method, $url, ['title' => 'x', 'content' => 'x', 'emoji' => 'heart', 'answer' => 'x'])
        ->assertNotFound()
        ->assertJsonPath('message', 'Data tidak ditemukan.');
})->with('foreign endpoints');

it('never lists other couples data', function (string $uri) {
    expect($this->getJson($uri)->assertOk()->json('data'))->toBe([]);
})->with([
    '/api/v1/meetings', '/api/v1/trips', '/api/v1/journals', '/api/v1/moments', '/api/v1/goals',
    '/api/v1/tasks', '/api/v1/savings', '/api/v1/recurring-savings', '/api/v1/notifications',
    '/api/v1/questions', '/api/v1/finance/pockets', '/api/v1/finance/transactions',
]);

it('rejects other couples ids in the request body', function (string $uri, array $body, string $field) {
    $body = array_map(fn ($v) => is_string($v) && str_starts_with($v, '@') ? $this->foreign[substr($v, 1)]->id : $v, $body);
    $own = Saving::factory()->create(['user_id' => $this->me->id, 'current_amount' => 100000]);
    $body = array_map(fn ($v) => $v === 'OWN_SAVING' ? $own->id : $v, $body);

    $this->postJson($uri, $body)->assertJsonValidationErrors($field);
})->with([
    'trip → foreign meeting' => ['/api/v1/trips', ['destination' => 'Bandung', 'meeting_id' => '@meeting'], 'meeting_id'],
    'journal → foreign trip' => ['/api/v1/journals', ['title' => 'a', 'content' => 'b', 'trip_id' => '@trip'], 'trip_id'],
    'task → foreign goal' => ['/api/v1/tasks', ['title' => 'a', 'goal_id' => '@goal'], 'goal_id'],
    'saving → foreign category' => ['/api/v1/savings', ['name' => 'a', 'target_amount' => 1000, 'category_id' => '@category'], 'category_id'],
    'recurring → foreign saving' => ['/api/v1/recurring-savings', ['saving_id' => '@saving', 'amount' => 10000, 'frequency' => 'monthly', 'start_date' => '2099-01-01'], 'saving_id'],
    'finance → foreign pocket' => ['/api/v1/finance/transactions', ['type' => 'expense', 'category' => 'food', 'name' => 'a', 'amount' => 1000, 'transaction_date' => '2026-01-01', 'pocket_id' => '@pocket'], 'pocket_id'],
    'finance → foreign saving' => ['/api/v1/finance/transactions', ['type' => 'expense', 'category' => 'savings', 'name' => 'a', 'amount' => 1000, 'transaction_date' => '2026-01-01', 'saving_id' => '@saving'], 'saving_id'],
    'transfer → foreign target' => ['/api/v1/savings/transfers', ['source_saving_id' => 'OWN_SAVING', 'target_saving_id' => '@saving', 'amount' => 1000], 'target_saving_id'],
    'transfer ← foreign source' => ['/api/v1/savings/transfers', ['source_saving_id' => '@saving', 'target_saving_id' => 'OWN_SAVING', 'amount' => 1000], 'source_saving_id'],
]);

it('keeps the foreign data untouched', function () {
    $this->deleteJson("/api/v1/meetings/{$this->foreign['meeting']->id}");
    $this->patchJson("/api/v1/savings/{$this->foreign['saving']->id}", ['name' => 'diretas']);

    auth()->forgetGuards();
    expect(Meeting::find($this->foreign['meeting']->id))->not->toBeNull()
        ->and(Saving::find($this->foreign['saving']->id)->name)->not->toBe('diretas');
});
