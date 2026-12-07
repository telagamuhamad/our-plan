<?php

use Illuminate\Support\Facades\Route;

/*
| Satu-satunya halaman web: shell PWA di /app. Semua data lewat /api/v1.
| Alamat lama (/, /login, /dashboard, dst.) diarahkan ke PWA supaya bookmark lama tetap jalan.
*/

Route::view('/app/{path?}', 'app')->where('path', '.*')->name('spa');

Route::redirect('/', '/app');
Route::redirect('/login', '/app/login')->name('login');
Route::redirect('/register', '/app/register');
Route::get('/{legacy}', fn () => redirect('/app'))
    ->where('legacy', '(dashboard|meetings|travels|savings|goals|tasks|timeline|journals|mood|questions|notifications|missing-you|profile|pairing)(/.*)?');
