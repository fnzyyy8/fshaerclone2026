<?php

namespace App\Http\Requests\Broadcast;

use App\Http\Requests\BaseFormRequest;
use App\Models\Broadcast;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** New broadcast popup from the super admin page (route is limited to super_admin). */
class StoreBroadcastRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000', 'required_without:image'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'required_without:message'],
            'display_mode' => ['required', Rule::in([Broadcast::MODE_ONCE, Broadcast::MODE_EVERY_LOGIN])],
            'duration' => ['required', Rule::in(array_keys(Broadcast::DURATIONS))],
            'expires_at' => ['nullable', 'required_if:duration,custom', 'date_format:'.Broadcast::CUSTOM_EXPIRY_FORMAT],
            'audience' => ['required', Rule::in([Broadcast::AUDIENCE_ALL, Broadcast::AUDIENCE_SELECTED])],
            'recipients' => ['nullable', 'required_if:audience,selected', 'array', 'min:1'],
            'recipients.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            // Also send a push notification to the recipients' phones (otherwise popup only).
            'send_push' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'message.required_without' => 'Isi pesan atau unggah gambar (minimal salah satu).',
            'image.required_without' => 'Isi pesan atau unggah gambar (minimal salah satu).',
            'expires_at.required_if' => 'Pilih tanggal berakhir.',
            'recipients.required_if' => 'Pilih minimal satu akun penerima.',
            'recipients.min' => 'Pilih minimal satu akun penerima.',
        ];
    }

    /** A custom end date (typed in WIB) must be in the future and at most one year ahead. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('duration') !== 'custom' || $validator->errors()->has('expires_at')) {
                    return;
                }

                $expiresAt = Broadcast::parseCustomExpiry($this->input('expires_at'));

                if ($expiresAt->lte(now()) || $expiresAt->gt(now()->addYear())) {
                    $validator->errors()->add(
                        'expires_at',
                        'Tanggal berakhir harus setelah sekarang dan maksimal 1 tahun ke depan.',
                    );
                }
            },
        ];
    }
}
