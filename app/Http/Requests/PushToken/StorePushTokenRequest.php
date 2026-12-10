<?php

namespace App\Http\Requests\PushToken;

use App\Http\Requests\BaseFormRequest;

/** POST /api/v1/push-tokens: the phone's Expo push token, sent after sign-in. */
class StorePushTokenRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[.+\]$/'],
            'platform' => ['nullable', 'string', 'in:android,ios'],
        ];
    }

    public function attributes(): array
    {
        return ['token' => 'token notifikasi'];
    }
}
