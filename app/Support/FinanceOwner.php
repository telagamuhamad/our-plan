<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Keuangan siapa yang dilihat: ?person=me (default) atau ?person=partner.
 */
class FinanceOwner
{
    public static function from(Request $request): User
    {
        $request->validate(['person' => ['sometimes', Rule::in(['me', 'partner'])]]);

        if ($request->input('person') !== 'partner') {
            return $request->user();
        }

        return $request->user()->partner() ?? abort(404);
    }
}
