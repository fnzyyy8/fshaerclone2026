<?php

namespace App\Http\Requests\ClientError;

use App\Http\Requests\BaseFormRequest;

/** POST /api/v1/client-errors: an error the mobile app hit, for the `mobile` log. */
class StoreClientErrorRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'context' => ['required', 'string', 'max:50'],
            'name' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:1000'],
            'stack' => ['nullable', 'string', 'max:5000'],
            'platform' => ['nullable', 'string', 'max:20'],
            'app_version' => ['nullable', 'string', 'max:20'],
            'update_id' => ['nullable', 'string', 'max:64'],
        ];
    }
}
