<?php

use App\Models\DailyMoodCheckIn;
use App\Models\DateIdea;
use App\Models\DatePlan;
use App\Models\Letter;
use App\Models\Notification;
use App\Models\SpecialDate;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

/*
| Fase 5: tanggal spesial, surat "Buka Saat…", jadwal call/date, ide date, pengingat.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 03:00:00'); // 10:00 WIB
    [$this->couple, $this->me, $this->partner] = pairedCouple();
    $this->me->update(['timezone' => 'Asia/Jakarta']);
    $this->partner->update(['timezone' => 'Asia/Jakarta']);
    Sanctum::actingAs($this->me);
});

afterEach(fn () => Carbon::setTestNow());

it('sorts special dates by next occurrence and shows the nearest on home', function () {
    $this->postJson('/api/v1/special-dates', ['title' => 'Anniversary', 'date' => '2024-12-10', 'kind' => 'anniversary'])
        ->assertCreated()
        ->assertJsonPath('data.next_date', '2026-12-10')
        ->assertJsonPath('data.days_until', 3)
        ->assertJsonPath('data.years', 2);
    $this->postJson('/api/v1/special-dates', ['title' => 'Ultah Bima', 'date' => '1999-01-02', 'kind' => 'birthday']);
    $this->postJson('/api/v1/special-dates', ['title' => 'Wisuda', 'date' => '2026-01-01', 'repeats_yearly' => false]);

    $this->getJson('/api/v1/special-dates')->assertOk()
        ->assertJsonPath('data.0.title', 'Anniversary')
        ->assertJsonPath('data.1.title', 'Ultah Bima')
        ->assertJsonPath('data.2.next_date', null);

    $this->getJson('/api/v1/home')->assertJsonPath('data.upcoming_special_date.title', 'Anniversary');
});

it('never sends the content of a locked letter to the recipient', function () {
    $id = $this->postJson('/api/v1/letters', [
        'title' => 'Untuk tanggal 20', 'content' => 'Rahasia', 'unlock_type' => 'date', 'unlock_at' => '2026-12-20T00:00:00Z',
    ])->assertCreated()->assertJsonPath('data.content', 'Rahasia')->json('data.id');

    expect(Notification::where('user_id', $this->partner->id)->where('type', 'letter')->exists())->toBeTrue();

    Sanctum::actingAs($this->partner);
    $this->getJson('/api/v1/letters')->assertJsonPath('data.0.content', null)->assertJsonPath('data.0.can_open', false);
    $this->getJson("/api/v1/letters/{$id}")->assertJsonPath('data.content', null);
    $this->postJson("/api/v1/letters/{$id}/open")->assertUnprocessable();
    $this->patchJson("/api/v1/letters/{$id}", ['title' => 'x'])->assertForbidden();

    Carbon::setTestNow('2026-12-20 00:00:01');
    $this->postJson("/api/v1/letters/{$id}/open")->assertOk()->assertJsonPath('data.content', 'Rahasia');
    expect(Notification::where('user_id', $this->me->id)->where('type', 'letter_opened')->exists())->toBeTrue();

    Sanctum::actingAs($this->me);
    $this->patchJson("/api/v1/letters/{$id}", ['title' => 'x'])->assertUnprocessable();
});

it('opens a mood letter only when the recipient feels low today', function () {
    $id = $this->postJson('/api/v1/letters', ['title' => 'Saat sedih', 'content' => 'Peluk', 'unlock_type' => 'mood'])->json('data.id');

    Sanctum::actingAs($this->partner);
    $this->postJson("/api/v1/letters/{$id}/open")->assertUnprocessable();

    DailyMoodCheckIn::factory()->create(['user_id' => $this->partner->id, 'couple_id' => $this->couple->id, 'mood' => 'sad', 'check_in_date' => '2026-12-07']);
    $this->getJson('/api/v1/letters')->assertJsonPath('data.0.can_open', true);
    $this->postJson("/api/v1/letters/{$id}/open")->assertOk()->assertJsonPath('data.content', 'Peluk');
});

it('hides letters and dates of other couples', function () {
    $letter = $this->postJson('/api/v1/letters', ['title' => 'A', 'content' => 'B', 'unlock_type' => 'manual'])->json('data.id');
    $date = $this->postJson('/api/v1/special-dates', ['title' => 'A', 'date' => '2025-01-01'])->json('data.id');

    [, $stranger] = pairedCouple();
    Sanctum::actingAs($stranger);
    $this->getJson("/api/v1/letters/{$letter}")->assertNotFound();
    $this->deleteJson("/api/v1/special-dates/{$date}")->assertNotFound();
    $this->getJson('/api/v1/letters')->assertJsonCount(0, 'data');
});

it('schedules a call in UTC, lists upcoming ones, and reminds both 15 minutes before', function () {
    $this->postJson('/api/v1/date-plans', ['title' => 'Nonton bareng', 'kind' => 'online_date', 'starts_at' => '2026-12-07T20:00:00+07:00'])
        ->assertCreated()
        ->assertJsonPath('data.starts_at', '2026-12-07T13:00:00+00:00');
    $this->postJson('/api/v1/date-plans', ['title' => 'Lalu', 'starts_at' => '2026-12-01T10:00:00Z'])->assertUnprocessable();

    $this->getJson('/api/v1/date-plans')->assertJsonCount(1, 'data');

    Carbon::setTestNow('2026-12-07 12:50:00');
    $this->artisan('app:send-ldr-reminders')->assertSuccessful();
    $this->artisan('app:send-ldr-reminders')->assertSuccessful();
    expect(Notification::where('type', 'date_plan_reminder')->count())->toBe(2)
        ->and(DatePlan::first()->reminded_at)->not->toBeNull();
});

it('notifies when a dated letter unlocks and on special-date mornings', function () {
    $this->postJson('/api/v1/letters', ['title' => 'Nanti', 'content' => 'Isi', 'unlock_type' => 'date', 'unlock_at' => '2026-12-08T00:00:00Z']);
    SpecialDate::create(['title' => 'Anniversary', 'date' => '2024-12-15', 'couple_id' => $this->couple->id]);

    Carbon::setTestNow('2026-12-08 01:00:00'); // 08:00 WIB
    $this->artisan('app:send-ldr-reminders')->assertSuccessful();
    $this->artisan('app:send-ldr-reminders --special-dates')->assertSuccessful();

    expect(Notification::where('type', 'letter_unlocked')->where('user_id', $this->partner->id)->count())->toBe(1)
        ->and(Notification::where('type', 'special_date')->count())->toBe(2)
        ->and(Letter::first()->unlock_notified_at)->not->toBeNull();
});

it('shuffles date ideas, including our own, and only deletes custom ones', function () {
    $mine = $this->postJson('/api/v1/date-ideas', ['title' => 'Karaoke online'])->assertCreated()->assertJsonPath('data.is_custom', true)->json('data.id');
    $default = DateIdea::whereNull('couple_id')->first();

    $this->getJson('/api/v1/date-ideas')->assertJsonPath('data.0.title', 'Karaoke online');
    $this->getJson("/api/v1/date-ideas/random?except={$mine}")->assertOk()->assertJsonPath('data.is_custom', false);
    $this->deleteJson("/api/v1/date-ideas/{$default->id}")->assertNotFound();
    $this->deleteJson("/api/v1/date-ideas/{$mine}")->assertNoContent();
});
