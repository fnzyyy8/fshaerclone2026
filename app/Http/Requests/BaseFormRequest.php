<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class BaseFormRequest extends FormRequest
{
    /** Role access is handled by the `role:` middleware; override for per-record checks (e.g. project). */
    public function authorize(): bool
    {
        return true;
    }

    /** Indonesian field names for error messages, e.g. ['no_telepon' => 'nomor telepon']. */
    public function attributes(): array
    {
        return [];
    }
}
