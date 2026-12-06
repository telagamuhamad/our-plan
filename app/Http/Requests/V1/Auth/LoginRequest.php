<?php

namespace App\Http\Requests\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Username atau email.
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
            // Diisi klien non-browser untuk menerima token Bearer; PWA tidak perlu (cookie).
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
