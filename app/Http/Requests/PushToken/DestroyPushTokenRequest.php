<?php

namespace App\Http\Requests\PushToken;

use App\Http\Requests\BaseFormRequest;

/** DELETE /api/v1/push-tokens: stop notifications to this phone (sent before logout). */
class DestroyPushTokenRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['token' => 'token notifikasi'];
    }
}
