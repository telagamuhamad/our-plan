<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CoupleController;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (prefix /api/v1, nama route "v1.*")
|--------------------------------------------------------------------------
|
| Format: { "data": ... } untuk sukses, { "message", "errors" } untuk gagal.
| Auth: cookie Sanctum (PWA) atau token Bearer (klien lain).
| Semua data fitur di-scope ke couple user login (BelongsToCouple).
|
*/

// Auth (tanpa login)
Route::prefix('auth')->name('auth.')->middleware('throttle:v1-auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->name('register');
    Route::post('login', [AuthController::class, 'login'])->name('login');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot-password');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('reset-password');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // Akun sendiri
    Route::get('me', [MeController::class, 'show'])->name('me.show');
    Route::patch('me', [MeController::class, 'update'])->name('me.update');
    Route::put('me/password', [MeController::class, 'updatePassword'])->name('me.password');
    Route::post('me/avatar', [MeController::class, 'updateAvatar'])->name('me.avatar.update');
    Route::delete('me/avatar', [MeController::class, 'destroyAvatar'])->name('me.avatar.destroy');

    // Pairing
    Route::get('couple', [CoupleController::class, 'show'])->name('couple.show');
    Route::post('couple/invite', [CoupleController::class, 'invite'])->middleware('throttle:5,10')->name('couple.invite');
    Route::post('couple/join', [CoupleController::class, 'join'])->middleware('throttle:5,10')->name('couple.join');
    Route::post('couple/confirm', [CoupleController::class, 'confirm'])->name('couple.confirm');
    Route::patch('couple', [CoupleController::class, 'update'])->name('couple.update');
    Route::delete('couple', [CoupleController::class, 'destroy'])->name('couple.destroy');

    // Fitur: hanya untuk couple yang sudah aktif.
    Route::middleware('couple.active')->group(function () {
        require __DIR__.'/api_v1_features.php';
    });
});
