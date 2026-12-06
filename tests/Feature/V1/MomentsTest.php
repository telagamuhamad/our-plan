<?php

use App\Models\Notification;
use App\Models\PostComment;
use App\Models\TimelinePost;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('media');
    [$this->couple, $this->me, $this->partner] = pairedCouple();
    Sanctum::actingAs($this->me);
});

it('posts text, photo and voice moments', function () {
    $this->postJson('/api/v1/moments', ['type' => 'text', 'content' => 'Halo'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'text')
        ->assertJsonPath('data.media', null)
        ->assertJsonPath('data.is_mine', true);

    $photo = $this->post('/api/v1/moments', ['type' => 'photo', 'attachment' => UploadedFile::fake()->image('p.jpg', 800, 600)], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.media.width', 800)
        ->assertJsonPath('data.media.mime_type', 'image/webp')
        ->json('data.media');
    expect($photo['url'])->toContain('signature=')->and($photo['thumb_url'])->toContain('_thumb.webp');

    $this->post('/api/v1/moments', [
        'type' => 'voice',
        'attachment' => UploadedFile::fake()->create('v.m4a', 50, 'audio/mp4'),
        'duration_ms' => 4200,
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'voice')
        ->assertJsonPath('data.media.duration_ms', 4200)
        ->assertJsonPath('data.media.thumb_url', null);

    expect(TimelinePost::where('post_type', 'voice_note')->count())->toBe(1);
});

it('validates moment payloads', function () {
    $this->postJson('/api/v1/moments', ['type' => 'text'])->assertJsonValidationErrors('content');
    $this->postJson('/api/v1/moments', ['type' => 'photo'])->assertJsonValidationErrors('attachment');
    $this->postJson('/api/v1/moments', ['type' => 'video'])->assertJsonValidationErrors('type');
    $this->post('/api/v1/moments', ['type' => 'photo', 'attachment' => UploadedFile::fake()->create('x.txt', 1, 'text/plain')], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('attachment');
});

it('pages the feed with a cursor, newest first', function () {
    foreach (range(1, 5) as $i) {
        TimelinePost::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id, 'content' => "m{$i}", 'posted_at' => now()->addMinutes($i)]);
    }

    $first = $this->getJson('/api/v1/moments?per_page=3')->assertOk();
    expect($first->json('data.*.content'))->toBe(['m5', 'm4', 'm3']);

    $cursor = $first->json('meta.next_cursor');
    expect($this->getJson("/api/v1/moments?per_page=3&cursor={$cursor}")->json('data.*.content'))->toBe(['m2', 'm1']);
});

it('lets only the author edit or delete a moment and removes its media', function () {
    $id = $this->post('/api/v1/moments', ['type' => 'photo', 'attachment' => UploadedFile::fake()->image('p.jpg')], ['Accept' => 'application/json'])
        ->json('data.id');
    $moment = TimelinePost::find($id);

    Sanctum::actingAs($this->partner);
    $this->getJson("/api/v1/moments/{$id}")->assertOk()->assertJsonPath('data.is_mine', false);
    $this->patchJson("/api/v1/moments/{$id}", ['content' => 'x'])->assertForbidden();
    $this->deleteJson("/api/v1/moments/{$id}")->assertForbidden();

    Sanctum::actingAs($this->me);
    $this->patchJson("/api/v1/moments/{$id}", ['content' => 'Keterangan'])->assertOk()->assertJsonPath('data.content', 'Keterangan');
    $this->deleteJson("/api/v1/moments/{$id}")->assertNoContent();
    Storage::disk('media')->assertMissing([$moment->attachment_path, $moment->thumb_path]);
});

it('keeps one reaction per user and notifies the author once', function () {
    $moment = TimelinePost::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id]);

    Sanctum::actingAs($this->partner);
    $this->putJson("/api/v1/moments/{$moment->id}/reaction", ['emoji' => 'heart'])
        ->assertOk()
        ->assertExactJson(['data' => ['summary' => ['heart' => 1], 'mine' => 'heart']]);
    $this->putJson("/api/v1/moments/{$moment->id}/reaction", ['emoji' => 'laugh'])
        ->assertJsonPath('data.summary', ['laugh' => 1]);
    $this->putJson("/api/v1/moments/{$moment->id}/reaction", ['emoji' => 'nope'])->assertJsonValidationErrors('emoji');

    expect(Notification::where('user_id', $this->me->id)->where('type', 'reaction')->count())->toBe(1);

    $this->deleteJson("/api/v1/moments/{$moment->id}/reaction")->assertNoContent();
    Sanctum::actingAs($this->me);
    $this->getJson("/api/v1/moments/{$moment->id}")->assertJsonPath('data.reactions.summary', []);
});

it('lists, adds and deletes comments', function () {
    $moment = TimelinePost::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id]);
    $otherMoment = TimelinePost::factory()->create(['couple_id' => $this->couple->id, 'user_id' => $this->me->id]);

    Sanctum::actingAs($this->partner);
    $commentId = $this->postJson("/api/v1/moments/{$moment->id}/comments", ['content' => '  Lucu  '])
        ->assertCreated()
        ->assertJsonPath('data.content', 'Lucu')
        ->json('data.id');
    expect(Notification::where('user_id', $this->me->id)->where('type', 'comment')->exists())->toBeTrue();

    Sanctum::actingAs($this->me);
    $this->postJson("/api/v1/moments/{$moment->id}/comments", ['content' => 'Makasih']);
    expect($this->getJson("/api/v1/moments/{$moment->id}/comments")->json('data.*.content'))->toBe(['Lucu', 'Makasih'])
        ->and($this->getJson("/api/v1/moments/{$moment->id}")->json('data.comments_count'))->toBe(2);

    // Komentar hanya bisa diakses lewat momennya sendiri.
    $this->deleteJson("/api/v1/moments/{$otherMoment->id}/comments/{$commentId}")->assertNotFound();

    // Hanya penulis komentar yang boleh menghapusnya.
    $this->deleteJson("/api/v1/moments/{$moment->id}/comments/{$commentId}")->assertForbidden();

    Sanctum::actingAs($this->partner);
    $this->deleteJson("/api/v1/moments/{$moment->id}/comments/{$commentId}")->assertNoContent();
    expect(PostComment::find($commentId))->toBeNull();
});
