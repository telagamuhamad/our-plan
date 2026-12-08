<?php

use App\Jobs\SendPushNotification;
use App\Models\Couple;
use App\Models\DailyQuestion;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\PushService;
use App\Support\Push\PushDelivery;
use App\Support\Push\PushGateway;
use App\Support\Push\PushMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Fakes\FakePushGateway;

beforeEach(function () {
    // 01:00 UTC = 08:00 WIB (Jakarta) = 10:00 Tokyo.
    $this->travelTo('2026-12-07 01:00:00');
    config(['services.webpush.public_key' => 'test-public-key', 'services.webpush.private_key' => 'test-private-key']);
    $this->app->instance(PushGateway::class, $this->gateway = new FakePushGateway);

    [$this->couple, $this->me, $this->partner] = pairedCouple();
    $this->me->update(['name' => 'Telaga', 'timezone' => 'Asia/Jakarta']);
    $this->partner->update(['name' => 'Tarizma', 'timezone' => 'Asia/Tokyo']);
    Sanctum::actingAs($this->me);
});

function subscribe(User $user, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): PushSubscription
{
    return app(PushService::class)->subscribe($user, [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => 'BPublicKey', 'auth' => 'authSecret'],
    ], 'Test');
}

describe('subscriptions', function () {
    it('exposes the public key only when push is configured', function () {
        $this->getJson('/api/v1/push/config')
            ->assertOk()
            ->assertExactJson(['data' => ['enabled' => true, 'public_key' => 'test-public-key']]);

        config(['services.webpush.private_key' => null]);
        $this->getJson('/api/v1/push/config')->assertExactJson(['data' => ['enabled' => false, 'public_key' => null]]);
        $this->postJson('/api/v1/push/subscriptions', [])->assertStatus(503);
    });

    it('stores a subscription once per browser and moves it when another user signs in there', function () {
        $body = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz', 'keys' => ['p256dh' => 'BKey', 'auth' => 'secret']];

        $this->postJson('/api/v1/push/subscriptions', $body)->assertCreated();
        $this->postJson('/api/v1/push/subscriptions', $body)->assertOk();
        expect(PushSubscription::count())->toBe(1);

        Sanctum::actingAs($this->partner);
        $this->postJson('/api/v1/push/subscriptions', $body)->assertOk();
        expect(PushSubscription::sole()->user_id)->toBe($this->partner->id);
    });

    it('only accepts endpoints of real browser push services (no SSRF)', function (string $endpoint) {
        $this->postJson('/api/v1/push/subscriptions', ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
            ->assertJsonValidationErrors('endpoint');
    })->with([
        'http' => 'http://fcm.googleapis.com/fcm/send/x',
        'other host' => 'https://evil.example/collect',
        'lookalike' => 'https://fcm.googleapis.com.evil.example/x',
        'internal' => 'https://127.0.0.1/x',
    ]);

    it('accepts Apple, Mozilla and Windows push endpoints', function (string $endpoint) {
        $this->postJson('/api/v1/push/subscriptions', ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
            ->assertSuccessful();
    })->with([
        'https://web.push.apple.com/QGx',
        'https://updates.push.services.mozilla.com/wpush/v2/gAAA',
        'https://wns2-sg2p.notify.windows.com/w/?token=abc',
    ]);

    it('unsubscribes only its own browser', function () {
        $mine = subscribe($this->me, 'https://fcm.googleapis.com/fcm/send/mine');
        subscribe($this->partner, 'https://fcm.googleapis.com/fcm/send/theirs');

        $this->deleteJson('/api/v1/push/subscriptions', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/theirs'])->assertNoContent();
        $this->deleteJson('/api/v1/push/subscriptions', ['endpoint' => $mine->endpoint])->assertNoContent();

        expect(PushSubscription::pluck('user_id')->all())->toBe([$this->partner->id]);
    });
});

describe('delivery', function () {
    it('pushes Missing You to every device of the partner, with the unread badge', function () {
        subscribe($this->partner, 'https://fcm.googleapis.com/fcm/send/hp');
        subscribe($this->partner, 'https://web.push.apple.com/ipad');
        subscribe($this->me);

        $this->postJson('/api/v1/missing-you', ['message' => 'Kangen!'])->assertCreated();

        $payloads = $this->gateway->payloadsFor($this->partner->id);
        expect($payloads)->toHaveCount(2)
            ->and($payloads[0])->toMatchArray([
                'title' => '💗 Telaga lagi kangen kamu',
                'body' => 'Kangen!',
                'url' => '/app/',
                'tag' => 'missing_you',
                'badge' => 1,
            ])
            ->and($this->gateway->payloadsFor($this->me->id))->toBe([]);
    });

    it('links reactions to the moment, and pushes mood changes under one tag', function () {
        subscribe($this->partner);

        Sanctum::actingAs($this->partner);
        $moment = $this->postJson('/api/v1/moments', ['type' => 'text', 'content' => 'Halo'])->json('data.id');

        Sanctum::actingAs($this->me);
        $this->putJson("/api/v1/moments/{$moment}/reaction", ['emoji' => 'heart'])->assertOk();
        $this->putJson('/api/v1/moods/today', ['mood' => 'happy'])->assertCreated();
        $this->putJson('/api/v1/moods/today', ['mood' => 'tired'])->assertOk();

        $payloads = $this->gateway->payloadsFor($this->partner->id);
        expect(array_column($payloads, 'url'))->toBe(["/app/moments/{$moment}", '/app/', '/app/'])
            ->and(array_column($payloads, 'title'))->toBe(['Telaga', 'Mood Telaga hari ini', 'Mood Telaga berubah'])
            // Mood terbaru menggantikan notifikasi mood sebelumnya di HP.
            ->and(array_column($payloads, 'tag'))->toBe(["moment-{$moment}", 'mood', 'mood']);
    });

    it('tells the partner about everyday activity', function () {
        subscribe($this->partner);

        $this->postJson('/api/v1/moments', ['type' => 'text', 'content' => 'Lagi makan bakso'])->assertCreated();
        $this->putJson('/api/v1/status', ['status' => 'sleep'])->assertOk();
        $this->putJson('/api/v1/status', ['status' => 'sleep', 'note' => 'capek'])->assertOk(); // catatan saja: tidak dikabari
        $goal = $this->postJson('/api/v1/goals', ['title' => 'Nikah 2027'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/tasks', ['title' => 'Cari gedung', 'goal_id' => $goal, 'assignee' => 'partner'])->assertCreated();
        $mine = $this->postJson('/api/v1/tasks', ['title' => 'Urus surat', 'assignee' => 'me'])->assertCreated()->json('data.id'); // tugas sendiri: diam
        $this->patchJson("/api/v1/tasks/{$mine}", ['is_completed' => true])->assertOk();
        $this->postJson('/api/v1/special-dates', ['title' => 'Jadian', 'date' => '2024-02-14'])->assertCreated();
        $this->postJson('/api/v1/savings', ['name' => 'Tiket pesawat', 'target_amount' => 3000000])->assertCreated();

        expect(Notification::where('user_id', $this->partner->id)->orderBy('id')->pluck('message', 'type')->all())->toBe([
            'moment' => 'Telaga membagikan momen baru: "Lagi makan bakso"',
            'status_update' => 'Telaga sekarang: 😴 Tidur',
            'goal' => 'Telaga membuat goal baru: "Nikah 2027".',
            'task' => 'Telaga memberimu tugas: "Cari gedung".',
            'task_completed' => 'Telaga menyelesaikan tugas "Urus surat" ✅',
            'special_date' => 'Telaga menambahkan tanggal spesial "Jadian".',
            'saving_activity' => 'Telaga membuat tabungan baru "Tiket pesawat" dengan target Rp3.000.000.',
        ])
            ->and(array_column($this->gateway->payloadsFor($this->partner->id), 'url'))->toContain("/app/plans/goals/{$goal}", '/app/us/dates')
            ->and(Notification::where('user_id', $this->me->id)->exists())->toBeFalse();
    });

    it('forgets subscriptions the browser has revoked', function () {
        $gone = subscribe($this->partner, 'https://fcm.googleapis.com/fcm/send/gone');
        $flaky = subscribe($this->partner, 'https://fcm.googleapis.com/fcm/send/flaky');
        $this->gateway->results = [$gone->endpoint => PushDelivery::Expired, $flaky->endpoint => PushDelivery::Failed];

        $this->postJson('/api/v1/missing-you')->assertCreated();

        expect(PushSubscription::pluck('id')->all())->toBe([$flaky->id]);
    });

    it('does nothing without VAPID keys or subscriptions', function () {
        Queue::fake();
        $this->postJson('/api/v1/missing-you')->assertCreated();

        subscribe($this->partner);
        config(['services.webpush.public_key' => null]);
        $this->postJson('/api/v1/missing-you')->assertCreated();

        Queue::assertNothingPushed();
    });

    it('does not ring the phone for a notification already read in the app', function () {
        subscribe($this->partner);
        Queue::fake();
        $this->postJson('/api/v1/missing-you')->assertCreated();

        $notification = Notification::where('user_id', $this->partner->id)->sole();
        $notification->update(['is_read' => true]);

        Queue::assertPushed(SendPushNotification::class, function (SendPushNotification $job) use ($notification) {
            expect($job->message->notificationId)->toBe($notification->id);
            $job->handle(app(PushService::class));

            return true;
        });
        expect($this->gateway->sent)->toBe([]);
    });
});

describe('quiet hours and sleep', function () {
    it('finds the end of quiet hours in the user timezone, also across midnight', function () {
        $user = new User(['timezone' => 'Asia/Tokyo', 'quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00']);

        // 14:00 UTC = 23:00 Tokyo → selesai 07:00 Tokyo besok = 22:00 UTC.
        expect($user->quietHoursEndAfter(CarbonImmutable::parse('2026-12-07 14:00:00'))?->toIso8601String())->toBe('2026-12-07T22:00:00+00:00')
            // 20:00 UTC = 05:00 Tokyo → selesai 07:00 Tokyo = 22:00 UTC hari yang sama.
            ->and($user->quietHoursEndAfter(CarbonImmutable::parse('2026-12-07 20:00:00'))?->toIso8601String())->toBe('2026-12-07T22:00:00+00:00')
            // 03:00 UTC = 12:00 Tokyo → tidak sedang jam tenang.
            ->and($user->quietHoursEndAfter(CarbonImmutable::parse('2026-12-07 03:00:00')))->toBeNull();

        $user->quiet_hours_start = null;
        expect($user->quietHoursEndAfter(CarbonImmutable::parse('2026-12-07 14:00:00')))->toBeNull();
    });

    it('delays pushes until the partner quiet hours end, but shows the notification right away', function () {
        config(['queue.default' => 'database']);
        Queue::fake();
        subscribe($this->partner);
        // 01:00 UTC = 10:00 Tokyo; jam tenang 09:00–12:00 Tokyo → selesai 03:00 UTC.
        $this->partner->update(['quiet_hours_start' => '09:00', 'quiet_hours_end' => '12:00']);

        $this->postJson('/api/v1/missing-you')->assertCreated();

        expect(Notification::where('user_id', $this->partner->id)->count())->toBe(1);
        Queue::assertPushed(SendPushNotification::class, function (SendPushNotification $job) {
            return CarbonImmutable::instance($job->delay)->toIso8601String() === '2026-12-07T03:00:00+00:00';
        });
    });

    it('treats the Sleep status as quiet time, chained with quiet hours', function () {
        // Tidur sampai 03:00 UTC (12:00 Tokyo), lalu jam tenang 12:00–13:00 Tokyo → 04:00 UTC.
        UserStatus::create(['user_id' => $this->partner->id, 'status' => 'sleep', 'expires_at' => '2026-12-07 03:00:00']);
        $this->partner->update(['quiet_hours_start' => '12:00', 'quiet_hours_end' => '13:00']);

        expect(app(PushService::class)->quietUntil($this->partner->fresh())?->toIso8601String())->toBe('2026-12-07T04:00:00+00:00');
    });

    it('re-queues a delayed push if the partner is still sleeping when it runs', function () {
        subscribe($this->partner);
        UserStatus::create(['user_id' => $this->partner->id, 'status' => 'sleep', 'expires_at' => '2026-12-07 02:00:00']);
        Queue::fake();

        (new SendPushNotification($this->partner->id, new PushMessage('Hai', 'Tes')))->handle(app(PushService::class));

        expect($this->gateway->sent)->toBe([]);
        Queue::assertPushed(SendPushNotification::class, fn (SendPushNotification $job) => $job->delay !== null);
    });

    it('saves quiet hours on the profile, both or none', function () {
        $this->patchJson('/api/v1/me', ['quiet_hours_start' => '22:00'])->assertJsonValidationErrors('quiet_hours_end');

        $this->patchJson('/api/v1/me', ['quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00'])
            ->assertOk()
            ->assertJsonPath('data.quiet_hours', ['start' => '22:00', 'end' => '07:00']);

        $this->patchJson('/api/v1/me', ['quiet_hours_start' => null, 'quiet_hours_end' => null])
            ->assertOk()
            ->assertJsonPath('data.quiet_hours', null);
    });

    it('sends a test push right away, even in quiet hours', function () {
        $this->postJson('/api/v1/push/test')->assertStatus(409);

        subscribe($this->me);
        $this->me->update(['quiet_hours_start' => '00:00', 'quiet_hours_end' => '23:59']);

        $this->postJson('/api/v1/push/test')->assertStatus(202);
        expect($this->gateway->payloadsFor($this->me->id)[0])->toMatchArray(['title' => 'Notifikasi aktif 🎉', 'url' => '/app/us']);
    });
});

describe('status', function () {
    it('sets, shows and clears my status, visible to my partner', function () {
        $this->putJson('/api/v1/status', ['status' => 'work', 'note' => 'Meeting sampai sore'])
            ->assertOk()
            ->assertJsonPath('data.emoji', '💼')
            ->assertJsonPath('data.label', 'Kerja')
            // Default 8 jam.
            ->assertJsonPath('data.expires_at', '2026-12-07T09:00:00+00:00');

        Sanctum::actingAs($this->partner);
        $this->getJson('/api/v1/status')
            ->assertOk()
            ->assertJsonPath('data.me', null)
            ->assertJsonPath('data.partner.status', 'work')
            ->assertJsonPath('data.partner.note', 'Meeting sampai sore')
            ->assertJsonCount(5, 'data.options');
        $this->getJson('/api/v1/home')->assertJsonPath('data.partner_status.status', 'work');

        Sanctum::actingAs($this->me);
        $this->deleteJson('/api/v1/status')->assertNoContent();
        $this->getJson('/api/v1/status')->assertJsonPath('data.me', null);
    });

    it('expires by itself', function () {
        $this->putJson('/api/v1/status', ['status' => 'commute', 'minutes' => 30])->assertOk();

        $this->travel(31)->minutes();

        $this->getJson('/api/v1/status')->assertJsonPath('data.me', null);
        $this->getJson('/api/v1/home')->assertJsonPath('data.my_status', null);
    });

    it('lets night sleep last until 07:00 local and a nap two hours', function () {
        // 15:00 UTC = 22:00 WIB → bangun 07:00 WIB = 00:00 UTC besok.
        $this->travelTo('2026-12-07 15:00:00');
        $this->putJson('/api/v1/status', ['status' => 'sleep'])->assertJsonPath('data.expires_at', '2026-12-08T00:00:00+00:00');

        // 06:00 UTC = 13:00 WIB → tidur siang 2 jam.
        $this->travelTo('2026-12-08 06:00:00');
        $this->putJson('/api/v1/status', ['status' => 'sleep'])->assertJsonPath('data.expires_at', '2026-12-08T08:00:00+00:00');
    });

    it('invites the partner once when I am free to call', function () {
        $this->putJson('/api/v1/status', ['status' => 'free'])->assertOk();
        $this->putJson('/api/v1/status', ['status' => 'free', 'note' => 'sampai jam 9'])->assertOk();

        expect(Notification::where('user_id', $this->partner->id)->where('type', 'partner_free')->pluck('message')->all())
            ->toBe(['Telaga lagi free, telepon yuk 📞']);
    });

    it('validates the status', function () {
        $this->putJson('/api/v1/status', ['status' => 'party', 'minutes' => 5, 'note' => str_repeat('a', 81)])
            ->assertJsonValidationErrors(['status', 'minutes', 'note']);
    });

    it('never shows the status of another couple', function () {
        $other = Couple::factory()->create();
        UserStatus::create(['user_id' => $other->userOne->id, 'status' => 'free', 'expires_at' => now()->addHour()]);

        $this->getJson('/api/v1/status')->assertJsonPath('data.me', null)->assertJsonPath('data.partner', null);
    });
});

describe('daily question', function () {
    it('tells the partner when I answer first, once', function () {
        $question = $this->getJson('/api/v1/questions/today')->json('data.id');

        $this->putJson("/api/v1/questions/{$question}/answer", ['answer' => 'Jawabanku'])->assertOk();
        $this->putJson("/api/v1/questions/{$question}/answer", ['answer' => 'Jawabanku, diedit'])->assertOk();

        Sanctum::actingAs($this->partner);
        $this->putJson("/api/v1/questions/{$question}/answer", ['answer' => 'Jawabanku juga'])->assertOk();

        expect(Notification::where('type', 'question_answered')->get(['user_id', 'message'])->toArray())
            ->toBe([['user_id' => $this->partner->id, 'message' => 'Telaga sudah menjawab pertanyaan hari ini. Giliranmu!']]);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.0.path', '/?sheet=question');
    });

    it('reminds at 07:00 local time those who have not answered yet', function () {
        subscribe($this->me);
        subscribe($this->partner);
        // 22:00 UTC = 05:00 WIB, 07:00 Tokyo.
        $this->travelTo('2026-12-06 22:00:00');

        $this->artisan('questions:remind')->assertSuccessful();

        expect($this->gateway->payloadsFor($this->partner->id))->toHaveCount(1)
            ->and($this->gateway->payloadsFor($this->partner->id)[0])->toMatchArray(['tag' => 'question-today', 'url' => '/app/?sheet=question'])
            ->and($this->gateway->payloadsFor($this->me->id))->toBe([]);

        // Sudah menjawab → tidak diingatkan.
        DailyQuestion::create([
            'couple_id' => $this->couple->id, 'question_date' => '2026-12-07', 'question' => 'Apa?', 'category' => 'fun',
            ($this->couple->isUserOne($this->partner) ? 'answer_one' : 'answer_two') => 'Sudah',
        ]);
        $this->gateway->sent = [];
        $this->artisan('questions:remind')->assertSuccessful();
        expect($this->gateway->sent)->toBe([]);
    });
});
