<?php

namespace App\Repository\Domain;

use App\Models\SkData;
use Illuminate\Database\Eloquent\Builder;

class SkDataRepository
{
    public function __construct(
        protected SkData $model
    )
    {
    }

    public function findAll()
    {
        return $this->model->newQuery()->with(
            [
                'pelanggan:id,nama_pelanggan'
            ]
        )->withCount([
            'photoApprovals as rejected_foto_approval' => function ($query) {
                $query->where(function ($query) {
                    $query->whereNotNull('tracer_rejected_at')
                        ->orWhereNotNull('cgp_rejected_at');
                });
            }
        ])->get();

    }

}
