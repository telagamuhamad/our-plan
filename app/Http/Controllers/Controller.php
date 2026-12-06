<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Ukuran halaman untuk list API v1: ?per_page= (default 20, maks 100).
     */
    protected function perPage(Request $request, int $default = 20): int
    {
        return max(1, min(100, $request->integer('per_page', $default)));
    }
}
