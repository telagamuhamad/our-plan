<?php

use App\Models\Meeting;
use App\Models\MeetingStory;
use App\Models\MeetingStoryPhoto;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\SavingTransaction;
use App\Models\TimelinePost;
use App\Models\Travel;
use App\Models\TravelPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
| Fase 4: Cerita Ketemuan, galeri bersama, insight + ekspor tabungan.
*/

beforeEach(function () {
    Storage::fake('media');
    [$this->couple, $this->me, $this->partner] = pairedCouple();
    $this->me->update(['timezone' => 'Asia/Jakarta']);

    // Couple lain (dibuat sebelum ada user login) untuk cek isolasi.
    [$this->other, $otherOne] = pairedCouple();
    $this->otherMeeting = Meeting::factory()->create(['travelling_user_id' => $otherOne->id, 'start_date' => now()->subDays(3), 'end_date' => now()->subDay()]);

    $this->meeting = Meeting::factory()->create([
        'travelling_user_id' => $this->me->id,
        'location' => 'Bandung',
        'start_date' => now()->subDays(4)->toDateString(),
        'end_date' => now()->subDays(2)->toDateString(),
    ]);

    Sanctum::actingAs($this->me);
});

describe('meeting stories', function () {
    it('lets each person write a story once the meeting has started, and hides the partner story until I write mine', function () {
        $this->getJson("/api/v1/meetings/{$this->meeting->id}/stories")
            ->assertOk()
            ->assertJsonPath('data.can_write', true)
            ->assertJsonPath('data.mine', null)
            ->assertJsonPath('data.partner.written', false);

        Sanctum::actingAs($this->partner);
        $this->putJson("/api/v1/meetings/{$this->meeting->id}/stories/mine", ['highlight' => 'Makan seblak bareng 🌶️'])
            ->assertOk()
            ->assertJsonPath('data.mine.highlight', 'Makan seblak bareng 🌶️');

        $notification = Notification::where('user_id', $this->me->id)->sole();
        expect($notification->type)->toBe('meeting_story')
            ->and($notification->link)->toBe("/plans/meetings/{$this->meeting->id}");

        Sanctum::actingAs($this->me);
        $this->getJson("/api/v1/meetings/{$this->meeting->id}/stories")
            ->assertJsonPath('data.partner.written', true)
            ->assertJsonPath('data.partner.story', null)
            ->assertJsonMissing(['highlight' => 'Makan seblak bareng 🌶️']);

        $this->putJson("/api/v1/meetings/{$this->meeting->id}/stories/mine", ['highlight' => '  Jalan ke Braga  '])
            ->assertOk()
            ->assertJsonPath('data.mine.highlight', 'Jalan ke Braga')
            ->assertJsonPath('data.mine.is_mine', true)
            ->assertJsonPath('data.partner.story.highlight', 'Makan seblak bareng 🌶️')
            ->assertJsonPath('data.partner.story.is_mine', false);

        // Mengubah cerita tidak mengirim notifikasi lagi.
        $this->putJson("/api/v1/meetings/{$this->meeting->id}/stories/mine", ['highlight' => 'Jalan ke Braga lagi'])->assertOk();
        expect(Notification::where('user_id', $this->partner->id)->count())->toBe(1);
    });

    it('refuses stories before the meeting starts and validates the highlight', function () {
        $upcoming = Meeting::factory()->create(['travelling_user_id' => $this->me->id, 'start_date' => now()->addDays(5)->toDateString(), 'end_date' => now()->addDays(7)->toDateString()]);

        $this->getJson("/api/v1/meetings/{$upcoming->id}/stories")->assertJsonPath('data.can_write', false);
        $this->putJson("/api/v1/meetings/{$upcoming->id}/stories/mine", ['highlight' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('highlight');
        $this->putJson("/api/v1/meetings/{$this->meeting->id}/stories/mine", ['highlight' => ''])->assertUnprocessable();
        $this->putJson("/api/v1/meetings/{$this->meeting->id}/stories/mine", ['highlight' => str_repeat('a', 2001)])->assertUnprocessable();
    });

    it('adds up to three photos to my story and deletes them with their files', function () {
        $this->postJson("/api/v1/meetings/{$this->meeting->id}/stories/mine/photos", ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->putJson("/api/v1/meetings/{$this->meeting->id}/stories/mine", ['highlight' => 'Seru'])->assertOk();
        $photoId = $this->post("/api/v1/meetings/{$this->meeting->id}/stories/mine/photos", ['photo' => UploadedFile::fake()->image('a.jpg', 800, 600)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonCount(1, 'data.mine.photos')
            ->json('data.mine.photos.0.id');

        $photo = MeetingStoryPhoto::find($photoId);
        Storage::disk('media')->assertExists($photo->photo_path);

        $this->deleteJson("/api/v1/meetings/{$this->meeting->id}/stories/mine/photos/{$photoId}")->assertOk()->assertJsonCount(0, 'data.mine.photos');
        Storage::disk('media')->assertMissing($photo->photo_path);
    });

    it('limits a story to three photos and protects other people’s photos', function () {
        $story = MeetingStory::create(['meeting_id' => $this->meeting->id, 'user_id' => $this->me->id, 'highlight' => 'Seru']);
        foreach (range(1, 3) as $i) {
            $story->photos()->create(['photo_path' => "meeting-stories/{$i}.webp", 'order' => $i]);
        }

        $this->postJson("/api/v1/meetings/{$this->meeting->id}/stories/mine/photos", ['photo' => UploadedFile::fake()->create('a.jpg', 10, 'image/jpeg')])
            ->assertUnprocessable();

        $partnerStory = MeetingStory::create(['meeting_id' => $this->meeting->id, 'user_id' => $this->partner->id, 'highlight' => 'Seru juga']);
        $partnerPhoto = $partnerStory->photos()->create(['photo_path' => 'meeting-stories/p.webp']);

        $this->deleteJson("/api/v1/meetings/{$this->meeting->id}/stories/mine/photos/{$partnerPhoto->id}")->assertNotFound();
        expect(MeetingStoryPhoto::find($partnerPhoto->id))->not->toBeNull();

        $this->deleteJson("/api/v1/meetings/{$this->meeting->id}/stories/mine")->assertNoContent();
        expect(MeetingStory::find($story->id))->toBeNull()
            ->and(MeetingStoryPhoto::where('meeting_story_id', $story->id)->count())->toBe(0);
    });

    it('does not expose other couples’ meetings', function () {
        $this->getJson("/api/v1/meetings/{$this->otherMeeting->id}/stories")->assertNotFound();
        $this->putJson("/api/v1/meetings/{$this->otherMeeting->id}/stories/mine", ['highlight' => 'x'])->assertNotFound();
    });
});

describe('gallery', function () {
    it('merges trip photos, photo moments and story photos, newest first, only for my couple', function () {
        $trip = Travel::factory()->create(['meeting_id' => $this->meeting->id, 'destination' => 'Lembang']);
        TravelPhoto::factory()->create(['travel_id' => $trip->id, 'photo_path' => 'travel-photos/t.webp', 'thumb_path' => 'travel-photos/t_thumb.webp', 'created_at' => now()->subDays(3)]);
        TimelinePost::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id, 'post_type' => 'photo', 'content' => 'Langit sore', 'attachment_path' => 'timeline/m.webp', 'posted_at' => now()->subDay()]);
        TimelinePost::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id, 'post_type' => 'text', 'content' => 'bukan foto', 'attachment_path' => null, 'posted_at' => now()]);
        $story = MeetingStory::create(['meeting_id' => $this->meeting->id, 'user_id' => $this->me->id, 'highlight' => 'Seru']);
        $story->photos()->create(['photo_path' => 'meeting-stories/s.webp'])->forceFill(['created_at' => now()->subDays(2)])->save();

        // Couple lain: tidak boleh ikut.
        $foreignTrip = Travel::factory()->create(['meeting_id' => $this->otherMeeting->id]);
        TravelPhoto::factory()->create(['travel_id' => $foreignTrip->id, 'couple_id' => $this->other->id]);

        $items = $this->getJson('/api/v1/gallery')->assertOk()->assertJsonPath('meta.has_more', false)->json('data');

        expect(collect($items)->pluck('source')->all())->toBe(['moment', 'story', 'trip'])
            ->and($items[0]['caption'])->toBe('Langit sore')
            ->and($items[1]['parent_title'])->toBe('Bandung')
            ->and($items[1]['meeting_id'])->toBe($this->meeting->id)
            ->and($items[2]['parent_title'])->toBe('Lembang')
            ->and($items[2]['thumb_url'])->toContain('t_thumb.webp');

        expect($this->getJson('/api/v1/gallery?source=trip')->assertOk()->json('data.*.source'))->toBe(['trip']);
        $this->getJson('/api/v1/gallery?source=semua')->assertUnprocessable();
    });

    it('paginates', function () {
        TimelinePost::factory()->count(3)->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id, 'post_type' => 'photo', 'attachment_path' => 'timeline/x.webp']);

        $this->getJson('/api/v1/gallery?per_page=2')->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/v1/gallery?per_page=2&page=2')->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', false);
    });
});

describe('savings insights & export', function () {
    beforeEach(function () {
        $this->saving = Saving::factory()->create(['user_id' => $this->me->id, 'name' => '=Dana Jalan']);
        $tx = fn (array $a) => SavingTransaction::factory()->create(['saving_id' => $this->saving->id, ...$a]);

        $thisMonth = now('Asia/Jakarta')->startOfMonth()->addDays(2)->utc();
        $tx(['type' => 'deposit', 'amount' => 300000, 'actor_user_id' => $this->me->id, 'created_at' => $thisMonth]);
        $tx(['type' => 'deposit', 'amount' => 200000, 'actor_user_id' => $this->partner->id, 'created_at' => $thisMonth]);
        $tx(['type' => 'withdrawal', 'amount' => 50000, 'actor_user_id' => $this->me->id, 'created_at' => $thisMonth]);
        $tx(['type' => 'transfer', 'amount' => 999999, 'actor_user_id' => $this->me->id, 'created_at' => $thisMonth]);
        $tx(['type' => 'deposit', 'amount' => 100000, 'actor_user_id' => $this->partner->id, 'created_at' => $thisMonth->copy()->subMonthNoOverflow(), 'note' => '+62 jangan formula']);
        // Di luar rentang 6 bulan.
        $tx(['type' => 'deposit', 'amount' => 777777, 'actor_user_id' => $this->me->id, 'created_at' => now()->subYear()]);
    });

    it('sums deposits per month and per person, ignoring transfers', function () {
        $data = $this->getJson('/api/v1/savings/insights')->assertOk()->json('data');

        expect($data['months'])->toHaveCount(6);
        $current = end($data['months']);
        expect($current['month'])->toBe(now('Asia/Jakarta')->format('Y-m'))
            ->and($current['deposits'])->toBe(500000)
            ->and($current['withdrawals'])->toBe(50000)
            ->and($current['net'])->toBe(450000)
            ->and($current['by_person'])->toBe(['me' => 300000, 'partner' => 200000])
            ->and($data['months'][4]['deposits'])->toBe(100000)
            ->and($data['totals']['deposits'])->toBe(600000)
            ->and($data['totals']['partner'])->toBe(300000)
            ->and($data['best_month'])->toBe($current['month']);

        $this->getJson('/api/v1/savings/insights?months=12')->assertJsonCount(12, 'data.months');
        $this->getJson('/api/v1/savings/insights?months=48')->assertUnprocessable();
    });

    it('exports all transactions as CSV with formulas neutralised', function () {
        $response = $this->get('/api/v1/savings/export')->assertOk();
        $csv = $response->streamedContent();

        expect($response->headers->get('content-type'))->toContain('text/csv')
            ->and($response->headers->get('content-disposition'))->toContain('tabungan-')
            ->and($csv)->toStartWith("\xEF\xBB\xBFTanggal,Tabungan,Jenis,Jumlah,Oleh,Catatan")
            ->and($csv)->toContain("'=Dana Jalan")
            ->and($csv)->toContain("'+62 jangan formula")
            ->and($csv)->toContain('-50000')
            ->and(substr_count($csv, "\n"))->toBe(7);
    });
});
