<?php

use App\Models\Couple;
use App\Models\TimelinePost;
use App\Models\TravelPhoto;
use App\Models\User;
use App\Support\Media\LegacyMediaMigrator;
use App\Support\Media\MediaStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
| Media privat (Fase 1c): file di disk "media", dilayani lewat signed URL,
| foto dikonversi ke WebP + thumbnail.
*/

beforeEach(function () {
    Storage::fake('media');
    Storage::fake('public');
});

function relativeUrl(string $url): string
{
    return parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
}

it('stores photos as webp with a thumbnail, scaled down to 2048px', function () {
    $stored = app(MediaStorage::class)->storeImage(UploadedFile::fake()->image('foto.jpg', 3000, 1500), 'moments');

    expect($stored->path)->toEndWith('.webp')
        ->and($stored->thumbPath)->toEndWith('_thumb.webp')
        ->and($stored->mimeType)->toBe('image/webp')
        ->and($stored->width)->toBe(2048)
        ->and($stored->height)->toBe(1024);

    Storage::disk('media')->assertExists([$stored->path, $stored->thumbPath]);

    [$thumbWidth] = getimagesizefromstring(Storage::disk('media')->get($stored->thumbPath));
    expect($thumbWidth)->toBe(480);
});

it('serves a file only with a valid signature', function () {
    Storage::disk('media')->put('moments/2026/12/a.webp', 'isi');
    $url = app(MediaStorage::class)->url('moments/2026/12/a.webp');

    $this->get(relativeUrl($url))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->get('/media/moments/2026/12/a.webp')->assertForbidden();
    $this->get(str_replace('a.webp', 'b.webp', relativeUrl($url)))->assertForbidden();
});

it('keeps the same url for the whole day so the pwa can cache it', function () {
    $this->travelTo(now()->setTime(1, 0));
    $first = app(MediaStorage::class)->url('a.webp');

    $this->travelTo(now()->setTime(23, 0));
    expect(app(MediaStorage::class)->url('a.webp'))->toBe($first);
});

it('rejects expired urls', function () {
    Storage::disk('media')->put('a.webp', 'isi');
    $url = relativeUrl(app(MediaStorage::class)->url('a.webp'));

    $this->travel(3)->days();

    $this->get($url)->assertForbidden();
});

it('stores legacy timeline uploads on the private disk', function () {
    $couple = Couple::factory()->create();
    Sanctum::actingAs($couple->userOne);

    $this->postJson('/api/timeline/store', [
        'post_type' => 'photo',
        'content' => 'Pantai',
        'attachment' => UploadedFile::fake()->image('pantai.jpg', 800, 600),
    ])->assertCreated();

    $post = TimelinePost::withoutGlobalScopes()->latest('id')->first();

    Storage::disk('media')->assertExists([$post->attachment_path, $post->thumb_path]);
    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and($post->attachment_url)->toContain('/media/')->toContain('signature=');
});

it('stores avatars privately for the legacy api', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 600, 600)])
        ->assertOk();

    $user->refresh();
    expect($user->getRawOriginal('avatar_url'))->toBeNull()
        ->and($user->avatar_path)->not->toBeNull()
        ->and($user->avatar_url)->toContain('signature=');
    Storage::disk('media')->assertExists($user->avatar_path);
});

it('moves legacy public files to the private disk and back', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    Storage::disk('public')->put('travel-photos/lama.jpg', UploadedFile::fake()->image('lama.jpg', 1200, 800)->getContent());
    Storage::disk('public')->put('timeline/2026/02/lama.jpg', UploadedFile::fake()->image('t.jpg', 640, 480)->getContent());
    Storage::disk('public')->put('avatars/aku.jpg', UploadedFile::fake()->image('a.jpg', 300, 300)->getContent());

    $photo = TravelPhoto::factory()->create(['photo_path' => 'travel-photos/lama.jpg', 'uploaded_by' => $user->id]);
    $post = TimelinePost::factory()->create([
        'couple_id' => $couple->id,
        'post_type' => 'photo',
        'attachment_path' => 'timeline/2026/02/lama.jpg',
        'attachment_mime_type' => 'image/jpeg',
    ]);
    $user->forceFill(['avatar_url' => '/storage/avatars/aku.jpg'])->save();
    DB::table('travel_photos')->insert([
        'couple_id' => $couple->id, 'travel_id' => $photo->travel_id, 'uploaded_by' => $user->id,
        'photo_path' => 'travel-photos/hilang.jpg', 'order' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $stats = app(LegacyMediaMigrator::class)->toPrivate();

    expect($stats['moved'])->toBe(3)
        ->and($stats['thumbnails'])->toBe(2)
        ->and($stats['missing'])->toBe(['travel-photos/hilang.jpg']);
    Storage::disk('media')->assertExists(['travel-photos/lama.jpg', 'timeline/2026/02/lama.jpg', 'avatars/aku.jpg']);
    Storage::disk('public')->assertMissing(['travel-photos/lama.jpg', 'timeline/2026/02/lama.jpg', 'avatars/aku.jpg']);

    $photo = TravelPhoto::withoutGlobalScopes()->find($photo->id);
    expect($photo->thumb_path)->toBe('travel-photos/lama_thumb.webp')
        ->and($photo->width)->toBe(1200)
        ->and($photo->mime_type)->toBe('image/jpeg');
    expect($user->fresh()->avatar_path)->toBe('avatars/aku.jpg');

    // Dijalankan ulang: tidak ada yang dipindah dua kali.
    expect(app(LegacyMediaMigrator::class)->toPrivate()['moved'])->toBe(0);

    app(LegacyMediaMigrator::class)->toPublic();

    Storage::disk('public')->assertExists(['travel-photos/lama.jpg', 'timeline/2026/02/lama.jpg', 'avatars/aku.jpg']);
    Storage::disk('media')->assertMissing(['travel-photos/lama.jpg', 'travel-photos/lama_thumb.webp']);
    expect($user->fresh()->getRawOriginal('avatar_url'))->toBe('/storage/avatars/aku.jpg');
});
