<?php

namespace App\Http\Requests\Broadcast;

use App\Http\Requests\BaseFormRequest;
use App\Models\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New broadcast popup from the Broadcasting page (route is limited to admin and super_admin).
 *
 * A super admin may address every active account, any project, or any account. An admin
 * addresses only their own projects: "all" is refused, a project is required, and picked
 * accounts must be members of the chosen projects.
 */
class StoreBroadcastRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $isSuperAdmin = $this->user()->isSuperAdmin();
        $audiences = $isSuperAdmin
            ? [Broadcast::AUDIENCE_ALL, Broadcast::AUDIENCE_PROJECTS, Broadcast::AUDIENCE_SELECTED]
            : [Broadcast::AUDIENCE_PROJECTS, Broadcast::AUDIENCE_SELECTED];

        return [
            'title' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000', 'required_without:image'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'required_without:message'],
            'display_mode' => ['required', Rule::in([Broadcast::MODE_ONCE, Broadcast::MODE_EVERY_LOGIN])],
            'duration' => ['required', Rule::in(array_keys(Broadcast::DURATIONS))],
            'expires_at' => ['nullable', 'required_if:duration,custom', 'date_format:'.Broadcast::CUSTOM_EXPIRY_FORMAT],
            'audience' => ['required', Rule::in($audiences)],
            // Required for "per project"; for "pick accounts" it filters the list (required for an admin).
            'project_ids' => [
                'nullable',
                $isSuperAdmin ? 'required_if:audience,projects' : 'required_unless:audience,all',
                'array',
                'min:1',
            ],
            'project_ids.*' => [
                'integer',
                $isSuperAdmin
                    ? Rule::exists('projects', 'id')
                    : Rule::in($this->user()->getProjectIds()),
            ],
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
            'audience.in' => 'Pilihan penerima tidak tersedia untuk akun Anda.',
            'project_ids.required_if' => 'Pilih minimal satu proyek.',
            'project_ids.required_unless' => 'Pilih minimal satu proyek.',
            'project_ids.min' => 'Pilih minimal satu proyek.',
            'project_ids.*.in' => 'Anda hanya bisa mengirim ke proyek milik Anda.',
        ];
    }

    /**
     * A custom end date (typed in WIB) must be in the future and at most one year ahead.
     * Picked accounts must be members of the chosen projects, when projects were chosen.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $projectIds = (array) $this->input('project_ids', []);
                if ($this->input('audience') !== Broadcast::AUDIENCE_SELECTED || $projectIds === []
                    || $validator->errors()->hasAny(['project_ids', 'project_ids.*', 'recipients', 'recipients.*'])) {
                    return;
                }

                $recipients = array_unique(array_map('intval', (array) $this->input('recipients', [])));
                $members = DB::table('project_user')
                    ->whereIn('project_id', $projectIds)
                    ->whereIn('user_id', $recipients)
                    ->distinct()
                    ->count('user_id');

                if ($members !== count($recipients)) {
                    $validator->errors()->add('recipients', 'Akun penerima harus anggota proyek yang dipilih.');
                }
            },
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
