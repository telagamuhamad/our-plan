<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Format JSON error untuk request API.
 *
 * Dipindahkan apa adanya dari App\Exceptions\Handler::handleApiException (Laravel 10).
 */
class ApiExceptionRenderer
{
    public static function render(Throwable $e): JsonResponse
    {
        $statusCode = 500;
        $message = 'Terjadi kesalahan pada server.';
        $errors = null;

        if ($e instanceof ValidationException) {
            $statusCode = 422;
            $message = 'Validasi gagal.';
            $errors = $e->errors();
        } elseif ($e instanceof AuthenticationException) {
            $statusCode = 401;
            $message = 'Unauthorized. Silakan login kembali.';
        } elseif ($e instanceof ModelNotFoundException) {
            $statusCode = 404;
            $message = 'Data tidak ditemukan.';
        } elseif ($e instanceof NotFoundHttpException) {
            $statusCode = 404;
            $message = 'Endpoint tidak ditemukan.';
        } elseif ($e instanceof AccessDeniedHttpException) {
            $statusCode = 403;
            $message = 'Anda tidak memiliki akses ke resource ini.';
        } elseif ($e instanceof TooManyRequestsHttpException) {
            $statusCode = 429;
            $message = 'Terlalu banyak permintaan. Silakan coba lagi dalam beberapa saat.';
        } elseif (config('app.debug')) {
            // Di production, jangan tampilkan pesan error detail.
            $message = $e->getMessage();
        }

        $response = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors) {
            $response['errors'] = $errors;
        }

        if (config('app.debug') && ! $e instanceof ValidationException) {
            $response['exception'] = get_class($e);
            $response['trace'] = collect($e->getTrace())->take(5)->toArray();
        }

        return response()->json($response, $statusCode);
    }
}
