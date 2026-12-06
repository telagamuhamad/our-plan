<?php

use App\Models\Meeting;
use App\Models\Travel;
use App\Models\TravelJournal;
use App\Models\TravelPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('media');
    [$this->couple, $this->me, $this->partner] = pairedCouple();
    Sanctum::actingAs($this->me);
});

describe('meetings', function () {
    it('creates, shows, updates and deletes a meeting', function () {
        $id = $this->postJson('/api/v1/meetings', [
            'location' => 'Bandung',
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(12)->toDateString(),
            'travelling_user_id' => $this->partner->id,
            'is_rest_place_ready' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'upcoming')
            ->assertJsonPath('data.checklist.rest_place', true)
            ->assertJsonPath('data.checklist_ready', 1)
            ->json('data.id');

        $this->getJson("/api/v1/meetings/{$id}")->assertOk()->assertJsonPath('data.location', 'Bandung');
        $this->patchJson("/api/v1/meetings/{$id}", ['is_departure_transport_ready' => true])
            ->assertOk()->assertJsonPath('data.checklist_ready', 2);
        expect(Meeting::find($id)->meeting_date)->toStartWith(now()->addDays(10)->toDateString());

        $this->deleteJson("/api/v1/meetings/{$id}")->assertNoContent();
        $this->getJson("/api/v1/meetings/{$id}")->assertNotFound();
    });

    it('validates dates and the travelling user', function () {
        $stranger = pairedCouple()[1];

        $this->postJson('/api/v1/meetings', [
            'location' => 'X', 'start_date' => '2027-01-10', 'end_date' => '2027-01-09',
            'travelling_user_id' => $stranger->id,
        ])->assertJsonValidationErrors(['end_date', 'travelling_user_id']);

        $id = Meeting::create(['location' => 'Y', 'start_date' => '2027-01-10', 'end_date' => '2027-01-12'])->id;
        $this->patchJson("/api/v1/meetings/{$id}", ['end_date' => '2027-01-01'])->assertJsonValidationErrors('end_date');
    });

    it('counts days in the user timezone and returns the next meeting', function () {
        $this->travelTo('2026-12-06 20:00:00'); // 7 Des pagi di Tokyo
        $this->me->update(['timezone' => 'Asia/Tokyo']);

        Meeting::create(['location' => 'Lewat', 'start_date' => '2026-11-01', 'end_date' => '2026-11-02']);
        Meeting::create(['location' => 'Jauh', 'start_date' => '2027-02-01', 'end_date' => '2027-02-03']);
        Meeting::create(['location' => 'Dekat', 'start_date' => '2026-12-10', 'end_date' => '2026-12-12']);

        $this->getJson('/api/v1/meetings/next')
            ->assertOk()
            ->assertJsonPath('data.location', 'Dekat')
            ->assertJsonPath('data.days_until', 3);

        expect($this->getJson('/api/v1/meetings?when=upcoming')->json('data.*.location'))->toBe(['Dekat', 'Jauh'])
            ->and($this->getJson('/api/v1/meetings?when=past')->json('data.*.location'))->toBe(['Lewat']);
    });

    it('returns null when there is no next meeting', function () {
        $this->getJson('/api/v1/meetings/next')->assertExactJson(['data' => null]);
    });
});

describe('trips and photos', function () {
    it('creates a trip linked to a meeting and filters by it', function () {
        $meeting = Meeting::create(['location' => 'Bali', 'start_date' => '2027-01-01', 'end_date' => '2027-01-05']);

        $this->postJson('/api/v1/trips', ['destination' => 'Ubud', 'meeting_id' => $meeting->id, 'visit_date' => '2027-01-02'])
            ->assertCreated()
            ->assertJsonPath('data.meeting.location', 'Bali')
            ->assertJsonPath('data.photos_count', 0);
        $this->postJson('/api/v1/trips', ['destination' => 'Lepas'])->assertCreated();

        expect($this->getJson("/api/v1/trips?meeting_id={$meeting->id}")->json('data.*.destination'))->toBe(['Ubud'])
            ->and($this->getJson('/api/v1/trips?unassigned=1')->json('data.*.destination'))->toBe(['Lepas']);
    });

    it('shows, updates and (soft) deletes a trip', function () {
        $trip = Travel::create(['destination' => 'Ubud']);
        $photoId = $this->post("/api/v1/trips/{$trip->id}/photos", ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->json('data.0.id');

        $this->patchJson("/api/v1/trips/{$trip->id}/photos/{$photoId}", ['caption' => 'Senja'])
            ->assertOk()->assertJsonPath('data.caption', 'Senja');
        $this->getJson("/api/v1/trips/{$trip->id}")
            ->assertOk()
            ->assertJsonPath('data.photos_count', 1)
            ->assertJsonPath('data.cover_thumb_url', fn ($url) => str_contains($url, 'signature='));
        $this->getJson("/api/v1/trips/{$trip->id}/photos")->assertOk()->assertJsonPath('data.0.caption', 'Senja');

        $this->patchJson("/api/v1/trips/{$trip->id}", ['destination' => 'Ubud & Kuta', 'completed' => true])
            ->assertOk()->assertJsonPath('data.destination', 'Ubud & Kuta')->assertJsonPath('data.completed', true);
        expect($this->getJson('/api/v1/trips?completed=1')->json('data.*.id'))->toBe([$trip->id]);

        $this->deleteJson("/api/v1/trips/{$trip->id}")->assertNoContent();
        $this->getJson("/api/v1/trips/{$trip->id}")->assertNotFound();
        // Soft delete: data & file foto masih ada untuk dipulihkan.
        expect(Travel::withTrashed()->find($trip->id)->trashed())->toBeTrue()
            ->and(Storage::disk('media')->allFiles())->toHaveCount(2);
    });

    it('uploads one or many photos, reorders, and deletes them', function () {
        $trip = Travel::create(['destination' => 'Ubud']);

        $this->post("/api/v1/trips/{$trip->id}/photos", ['photo' => UploadedFile::fake()->image('a.jpg', 1200, 900), 'caption' => 'Sawah'])
            ->assertCreated()
            ->assertJsonPath('data.0.caption', 'Sawah')
            ->assertJsonPath('data.0.width', 1200);

        $batch = $this->post("/api/v1/trips/{$trip->id}/photos", ['photos' => [
            UploadedFile::fake()->image('b.png', 300, 300),
            UploadedFile::fake()->image('c.jpg', 300, 300),
        ]])->assertCreated()->json('data');
        expect($batch)->toHaveCount(2);

        $ids = TravelPhoto::orderBy('order')->pluck('id')->all();
        $reversed = array_reverse($ids);
        expect($this->patchJson("/api/v1/trips/{$trip->id}/photos/order", ['ids' => $reversed])->json('data.*.id'))
            ->toBe($reversed);

        $photo = TravelPhoto::find($ids[0]);
        $this->deleteJson("/api/v1/trips/{$trip->id}/photos/{$photo->id}")->assertNoContent();
        Storage::disk('media')->assertMissing([$photo->photo_path, $photo->thumb_path]);
        expect(Storage::disk('media')->allFiles())->toHaveCount(4);
    });

    it('rejects non-image uploads and photos of another trip', function () {
        $trip = Travel::create(['destination' => 'A']);
        $other = Travel::create(['destination' => 'B']);
        $photo = TravelPhoto::factory()->create(['travel_id' => $other->id]);

        $this->post("/api/v1/trips/{$trip->id}/photos", ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertJsonValidationErrors('photo');
        $this->deleteJson("/api/v1/trips/{$trip->id}/photos/{$photo->id}")->assertNotFound();
        $this->patchJson("/api/v1/trips/{$trip->id}/photos/order", ['ids' => [$photo->id]])->assertJsonValidationErrors('ids.0');
    });
});

describe('journals', function () {
    it('lets both read but only the author edit; both can favorite', function () {
        $trip = Travel::create(['destination' => 'Ubud']);

        $id = $this->postJson('/api/v1/journals', [
            'trip_id' => $trip->id, 'title' => 'Hari 1', 'content' => 'Seru', 'mood' => 'happy', 'journal_date' => '2027-01-02',
        ])->assertCreated()->assertJsonPath('data.is_mine', true)->assertJsonPath('data.mood_emoji', '😊')->json('data.id');

        Sanctum::actingAs($this->partner);
        $this->getJson("/api/v1/journals/{$id}")->assertOk()->assertJsonPath('data.is_mine', false);
        $this->patchJson("/api/v1/journals/{$id}", ['title' => 'Diubah'])->assertForbidden();
        $this->deleteJson("/api/v1/journals/{$id}")->assertForbidden();
        $this->postJson("/api/v1/journals/{$id}/favorite")->assertOk()->assertJsonPath('data.is_favorite', true);

        Sanctum::actingAs($this->me);
        $this->patchJson("/api/v1/journals/{$id}", ['title' => 'Hari pertama'])->assertOk();
        expect($this->getJson("/api/v1/journals?trip_id={$trip->id}&favorite=1")->json('data.*.title'))->toBe(['Hari pertama'])
            ->and($this->getJson('/api/v1/journals?search=tidakada')->json('data'))->toBe([]);

        $this->deleteJson("/api/v1/journals/{$id}")->assertNoContent();
        expect(TravelJournal::find($id))->toBeNull();
    });
});
