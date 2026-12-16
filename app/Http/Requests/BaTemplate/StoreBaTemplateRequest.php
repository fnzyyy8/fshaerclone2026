<?php

namespace App\Http\Requests\BaTemplate;

use App\Http\Requests\BaseFormRequest;
use App\Models\BaSignature;
use Illuminate\Validation\Rule;

/** Upload of a BA template (Word .docx) for one SPK and BA type (super_admin only, by route). */
class StoreBaTemplateRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'ba_type' => ['required', 'string', Rule::in(BaSignature::allTypes())],
            // Only .docx: the layout stays editable in Word. BaTemplateService also checks the content.
            'file' => ['required', 'file', 'extensions:docx', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file Word (.docx).',
            'file.extensions' => 'Template harus berupa file Word (.docx).',
            'file.max' => 'Ukuran template maksimal 5 MB.',
        ];
    }
}
