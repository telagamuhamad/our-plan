<?php

use App\Models\DailyMoodCheckIn;
use App\Models\DailyQuestionTemplate;
use App\Models\Meeting;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\TimelinePost;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Http::preventStrayRequests();
    [$this->couple, $this->me, $this->partner] = pairedCouple(['together_since' => '2024-01-01']);
    Sanctum::actingAs($this->me);
});

function notificationFor($user, array $attributes = []): Notification
{
    return Notification::factory()->create(['couple_id' => $user->couple_id, 'user_id' => $user->id, ...$attributes]);
}

describe('notifications', function () {
    it('only shows my own notifications, newest first, with cursor paging', function () {
        $old = notificationFor($this->me, ['created_at' => now()->subHour()]);
        $new = notificationFor($this->me, ['is_read' => true, 'read_at' => now()]);
        notificationFor($this->partner);

        $page = $this->getJson('/api/v1/notifications?per_page=1')->assertOk();
        expect($page->json('data.*.id'))->toBe([$new->id]);
        expect($this->getJson('/api/v1/notifications?per_page=1&cursor='.$page->json('meta.next_cursor'))->json('data.*.id'))->toBe([$old->id])
            ->and($this->getJson('/api/v1/notifications?unread=1')->json('data.*.id'))->toBe([$old->id]);

        $this->getJson('/api/v1/notifications/unread-count')->assertExactJson(['data' => ['count' => 1]]);
    });

    it('marks selected or all notifications as read', function () {
        [$a, $b, $c] = [notificationFor($this->me), notificationFor($this->me), notificationFor($this->me)];
        $theirs = notificationFor($this->partner);

        $this->postJson('/api/v1/notifications/read', ['ids' => [$a->id, $theirs->id]])->assertExactJson(['data' => ['updated' => 1]]);
        expect($theirs->fresh()->is_read)->toBeFalse();

        $this->postJson('/api/v1/notifications/read', ['all' => true])->assertExactJson(['data' => ['updated' => 2]]);
        $this->postJson('/api/v1/notifications/read', [])->assertJsonValidationErrors(['ids', 'all']);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 0);
    });

    it('only lets the recipient delete a notification', function () {
        $mine = notificationFor($this->me);
        $theirs = notificationFor($this->partner);

        $this->deleteJson("/api/v1/notifications/{$theirs->id}")->assertForbidden();
        $this->deleteJson("/api/v1/notifications/{$mine->id}")->assertNoContent();
        expect(Notification::find($mine->id))->toBeNull();
    });
});

describe('home', function () {
    it('returns everything the home screen needs in one call', function () {
        $this->travelTo('2026-12-06 03:00:00'); // 10:00 di Jakarta
        $this->partner->update(['timezone' => 'Asia/Tokyo']);
        DailyQuestionTemplate::create(['question_date' => '2026-12-06', 'question' => 'Lagu favorit?', 'category' => 'fun', 'locale' => 'id', 'is_fallback' => true]);

        DailyMoodCheckIn::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->partner->id, 'mood' => 'loved', 'check_in_date' => '2026-12-06']);
        Meeting::create(['location' => 'Bandung', 'start_date' => '2026-12-20', 'end_date' => '2026-12-22']);
        TimelinePost::factory()->count(4)->create(['couple_id' => $this->couple->id, 'user_id' => $this->partner->id]);
        Saving::factory()->create(['user_id' => $this->me->id, 'category_id' => null, 'target_amount' => 1000000, 'current_amount' => 250000]);
        notificationFor($this->me);

        $this->getJson('/api/v1/home')
            ->assertOk()
            ->assertJsonPath('data.greeting', 'pagi')
            ->assertJsonPath('data.me.mood_today', null)
            ->assertJsonPath('data.me.utc_offset', '+07:00')
            ->assertJsonPath('data.partner.utc_offset', '+09:00')
            ->assertJsonPath('data.partner.mood_today.mood', 'loved')
            ->assertJsonPath('data.couple.together_since', '2024-01-01')
            ->assertJsonPath('data.couple.days_together', 1071)
            ->assertJsonPath('data.next_meeting.location', 'Bandung')
            ->assertJsonPath('data.question_today.question', 'Lagu favorit?')
            ->assertJsonCount(3, 'data.latest_moments')
            ->assertJsonPath('data.savings.total_saved', 250000)
            ->assertJsonPath('data.savings.highlights.0.progress', 25)
            ->assertJsonPath('data.unread_notifications', 1)
            ->assertJsonPath('data.partner_status', null);
    });

    it('requires an active couple', function () {
        $single = User::factory()->create();
        Sanctum::actingAs($single);

        $this->getJson('/api/v1/home')->assertForbidden()->assertJsonStructure(['message']);
    });
});
