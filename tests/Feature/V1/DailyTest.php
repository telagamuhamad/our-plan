<?php

use App\Models\DailyMoodCheckIn;
use App\Models\DailyQuestion;
use App\Models\DailyQuestionTemplate;
use App\Models\Notification;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Http::preventStrayRequests();
    // 16:00 UTC = 23:00 tanggal 6 di Asia/Jakarta (default), tapi sudah tanggal 7 di Asia/Tokyo.
    $this->travelTo('2026-12-06 16:00:00');
    [$this->couple, $this->me, $this->partner] = pairedCouple();
    Sanctum::actingAs($this->me);
});

function questionTemplate(string $date, string $question = 'Apa kenangan favoritmu?'): DailyQuestionTemplate
{
    return DailyQuestionTemplate::create([
        'question_date' => $date, 'question' => $question, 'category' => 'memories', 'locale' => 'id', 'is_fallback' => true,
    ]);
}

describe('mood', function () {
    it('creates today mood, then updates it, notifying the partner', function () {
        $this->putJson('/api/v1/moods/today', ['mood' => 'happy', 'note' => 'Gajian'])
            ->assertCreated()
            ->assertJsonPath('data.mood', 'happy')
            ->assertJsonPath('data.date', '2026-12-06')
            ->assertJsonPath('data.updated', false);

        $this->putJson('/api/v1/moods/today', ['mood' => 'tired'])
            ->assertOk()
            ->assertJsonPath('data.mood', 'tired')
            ->assertJsonPath('data.updated', true);

        expect(DailyMoodCheckIn::count())->toBe(1)
            ->and(Notification::where('user_id', $this->partner->id)->orderBy('id')->pluck('type')->all())
            ->toBe(['mood_check_in', 'mood_update']);

        $this->putJson('/api/v1/moods/today', ['mood' => 'bored'])->assertJsonValidationErrors('mood');
    });

    it('uses the user local date', function () {
        $this->me->update(['timezone' => 'Asia/Tokyo']);

        $this->putJson('/api/v1/moods/today', ['mood' => 'loved'])->assertCreated()->assertJsonPath('data.date', '2026-12-07');
    });

    it('lists both partners moods in a range and summarises them', function () {
        foreach (['2026-12-01' => 'happy', '2026-12-02' => 'happy', '2026-12-03' => 'sad'] as $date => $mood) {
            DailyMoodCheckIn::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id, 'mood' => $mood, 'check_in_date' => $date]);
        }
        DailyMoodCheckIn::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->partner->id, 'mood' => 'loved', 'check_in_date' => '2026-12-02']);

        $this->getJson('/api/v1/moods?from=2026-12-02&to=2026-12-03')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta', ['from' => '2026-12-02', 'to' => '2026-12-03']);
        $this->getJson('/api/v1/moods?from=2026-12-03&to=2026-12-01')->assertJsonValidationErrors('to');

        $this->getJson('/api/v1/moods/insights?days=7')
            ->assertOk()
            ->assertJsonPath('data.me.counts', ['happy' => 2, 'sad' => 1])
            ->assertJsonPath('data.me.most_common', 'happy')
            ->assertJsonPath('data.partner.check_ins', 1)
            ->assertJsonPath('data.both_checked_in_days', 1);
    });
});

describe('daily question', function () {
    it('gives both partners the same question and hides the partner answer until I answer', function () {
        questionTemplate('2026-12-06');

        $id = $this->getJson('/api/v1/questions/today')->assertOk()
            ->assertJsonPath('data.question', 'Apa kenangan favoritmu?')
            ->json('data.id');

        Sanctum::actingAs($this->partner);
        expect($this->getJson('/api/v1/questions/today')->json('data.id'))->toBe($id);
        $this->putJson("/api/v1/questions/{$id}/answer", ['answer' => 'Pantai'])->assertOk()
            ->assertJsonPath('data.my_answer', 'Pantai')
            ->assertJsonPath('data.partner_answered', false);

        Sanctum::actingAs($this->me);
        $this->getJson('/api/v1/questions/today')
            ->assertJsonPath('data.partner_answered', true)
            ->assertJsonPath('data.partner_answer', null);

        $this->putJson("/api/v1/questions/{$id}/answer", ['answer' => 'Gunung'])
            ->assertJsonPath('data.partner_answer', 'Pantai')
            ->assertJsonPath('data.both_answered', true);

        expect(DailyQuestion::count())->toBe(1);
    });

    it('creates a separate question for every couple on the same date', function () {
        questionTemplate('2026-12-06');
        [, $otherUser] = pairedCouple();

        $this->getJson('/api/v1/questions/today')->assertOk();
        Sanctum::actingAs($otherUser);
        $this->getJson('/api/v1/questions/today')->assertOk();

        auth()->forgetGuards();
        expect(DailyQuestion::withoutGlobalScopes()->whereDate('question_date', '2026-12-06')->count())->toBe(2);
    });

    it('supports answering on a call and rejects old questions', function () {
        questionTemplate('2026-12-06');
        $id = $this->getJson('/api/v1/questions/today')->json('data.id');

        $this->putJson("/api/v1/questions/{$id}/answer", ['answer_mode' => 'call'])
            ->assertOk()
            ->assertJsonPath('data.my_answer_mode', 'call')
            ->assertJsonPath('data.my_answer', null);
        $this->putJson("/api/v1/questions/{$id}/answer", [])->assertJsonValidationErrors('answer');

        $old = DailyQuestion::factory()->create(['couple_id' => $this->couple->id, 'question_date' => '2026-12-01']);
        $this->putJson("/api/v1/questions/{$old->id}/answer", ['answer' => 'Telat'])
            ->assertStatus(409)
            ->assertJsonStructure(['message']);

        expect($this->getJson('/api/v1/questions')->json('data.*.id'))->toBe([$id, $old->id]);
    });
});

describe('missing you', function () {
    it('notifies the partner up to ten times an hour', function () {
        foreach (range(9, 0) as $remaining) {
            $this->postJson('/api/v1/missing-you', ['message' => 'Kangen!'])
                ->assertCreated()
                ->assertJsonPath('data.remaining_quota', $remaining);
        }

        $this->postJson('/api/v1/missing-you')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Kamu sudah mengirim 10 kali dalam satu jam terakhir. Coba lagi nanti ya.');

        expect(Notification::where('user_id', $this->partner->id)->where('type', 'missing_you')->count())->toBe(10);

        $this->travel(61)->minutes();
        $this->postJson('/api/v1/missing-you')->assertCreated();
    });
});
