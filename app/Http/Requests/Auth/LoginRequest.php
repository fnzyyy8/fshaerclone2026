<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\BaseFormRequest;

/** POST /api/v1/auth/login */
class LoginRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
