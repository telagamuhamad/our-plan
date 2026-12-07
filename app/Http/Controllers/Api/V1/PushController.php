<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\PushService;
use App\Support\Push\PushMessage;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Langganan Web Push per browser/HP. Izin notifikasi diminta di PWA hanya
 * setelah user menekan tombol (syarat iOS).
 */
class PushController extends Controller
{
    /**
     * Server hanya mengirim ke layanan push resmi browser, supaya endpoint
     * kiriman klien tidak bisa dipakai untuk memanggil alamat lain (SSRF).
     */
    private const ALLOWED_HOSTS = '/^(fcm\.googleapis\.com|android\.googleapis\.com|updates\.push\.services\.mozilla\.com|push\.services\.mozilla\.com|web\.push\.apple\.com|[a-z0-9-]+\.push\.apple\.com|[a-z0-9.-]+\.notify\.windows\.com)$/i';

    public function __construct(private PushService $push) {}

    public function config(): JsonResponse
    {
        $enabled = $this->push->isConfigured();

        return response()->json(['data' => [
            'enabled' => $enabled,
            'public_key' => $enabled ? config('services.webpush.public_key') : null,
        ]]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        abort_unless($this->push->isConfigured(), 503, __('api.push.not_configured'));

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url:https', function (string $attribute, mixed $value, Closure $fail) {
                if (! preg_match(self::ALLOWED_HOSTS, (string) parse_url((string) $value, PHP_URL_HOST))) {
                    $fail(__('api.push.unsupported_endpoint'));
                }
            }],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', Rule::in(['aesgcm', 'aes128gcm'])],
        ]);

        $subscription = $this->push->subscribe($request->user(), $data, $request->userAgent());

        return response()->json(['data' => [
            'id' => $subscription->id,
            'created_at' => $subscription->created_at?->toIso8601String(),
        ]], $subscription->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Matikan notifikasi di browser ini (dipanggil juga saat Keluar).
     */
    public function unsubscribe(Request $request): Response
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->delete();

        return response()->noContent();
    }

    /**
     * Kirim push percobaan ke semua HP milikku, mengabaikan jam tenang.
     */
    public function test(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($this->push->isConfigured(), 503, __('api.push.not_configured'));
        abort_unless($user->pushSubscriptions()->exists(), 409, __('api.push.no_subscription'));

        $this->push->toUser($user, new PushMessage(
            title: __('api.push.test_title'),
            body: __('api.push.test_body'),
            path: '/us',
            tag: 'test',
        ), respectQuiet: false);

        return response()->json(['data' => ['queued' => true]], 202);
    }
}
