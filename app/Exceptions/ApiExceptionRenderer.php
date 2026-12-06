<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Format JSON error untuk request API.
 *
 * - API v1:   { "message": "...", "errors": { ... } }  (status dari HTTP code)
 * - /api lama: sama, ditambah "success": false (dipertahankan untuk klien lama)
 */
class ApiExceptionRenderer
{
    public static function render(Throwable $e, bool $legacy = true): JsonResponse
    {
        [$statusCode, $message, $errors] = self::describe($e);

        $response = $legacy ? ['success' => false, 'message' => $message] : ['message' => $message];

        if ($errors) {
            $response['errors'] = $errors;
        }

        if (config('app.debug') && $statusCode >= 500) {
            $response['exception'] = get_class($e);
            $response['trace'] = collect($e->getTrace())->take(5)->toArray();
        }

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return response()->json($response, $statusCode, $headers);
    }

    /**
     * @return array{0: int, 1: string, 2: array<string, mixed>|null}
     */
    private static function describe(Throwable $e): array
    {
        if ($e instanceof ValidationException) {
            return [422, __('api.validation_failed'), $e->errors()];
        }

        if ($e instanceof AuthenticationException) {
            return [401, __('api.unauthenticated'), null];
        }

        if ($e instanceof AuthorizationException) {
            return [$e->status() ?? 403, self::customMessage($e) ?? __('api.forbidden'), null];
        }

        if ($e instanceof ModelNotFoundException || $e->getPrevious() instanceof ModelNotFoundException) {
            return [404, __('api.not_found'), null];
        }

        if ($e instanceof NotFoundHttpException) {
            return [404, self::customMessage($e) ?? __('api.endpoint_not_found'), null];
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $default = match ($status) {
                403 => __('api.forbidden'),
                409 => __('api.conflict'),
                429 => __('api.too_many_requests'),
                default => $status >= 500 ? __('api.server_error') : __('api.request_failed'),
            };

            return [$status, self::customMessage($e) ?? $default, null];
        }

        // Di production, jangan tampilkan pesan error detail.
        return [500, config('app.debug') ? $e->getMessage() : __('api.server_error'), null];
    }

    /**
     * Pesan yang sengaja ditulis developer (abort(409, '...'), Response::deny('...')).
     * Pesan bawaan framework berbahasa Inggris diabaikan.
     */
    private static function customMessage(Throwable $e): ?string
    {
        $message = $e->getMessage();

        $frameworkDefaults = ['', 'This action is unauthorized.', 'Too Many Attempts.', 'Not Found', 'Forbidden'];

        if (in_array($message, $frameworkDefaults, true) || str_starts_with($message, 'No query results for model')
            || str_starts_with($message, 'The route ')) {
            return null;
        }

        return $message;
    }
}
