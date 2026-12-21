<?php

namespace App\Models\Concerns;

// Pneumatic test of an SK / SR: tekanan_uji (bar), holding_time (minutes) and pneumatic_start_at
// (when the "start" photo was taken, sent by the mobile app). Printed on the pneumatic photo
// stamps of the app; not in the Excel report.
trait HasPneumaticTest
{
    // Required on the web form. From the app (api/*) only when sent: builds from before the fields
    // existed leave them out, newer builds always send them (required there too).
    public static function pneumaticRules(bool $fromApp): array
    {
        $required = $fromApp ? ['sometimes', 'required'] : ['required'];

        return [
            'tekanan_uji' => [...$required, 'numeric', 'min:0', 'max:1000'],
            'holding_time' => [...$required, 'integer', 'min:1', 'max:1440'],
            'pneumatic_start_at' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public static function pneumaticMessages(): array
    {
        return [
            'tekanan_uji.required' => 'Tekanan uji wajib diisi.',
            'tekanan_uji.numeric' => 'Tekanan uji harus berupa angka.',
            'holding_time.required' => 'Holding time wajib diisi.',
            'holding_time.integer' => 'Holding time harus berupa angka bulat (menit).',
        ];
    }
}
