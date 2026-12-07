<?php

namespace App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent queries for one model. Child repositories add domain queries (filters, stats, eager loads).
 *
 * @template TModel of Model
 */
abstract class BaseRepository
{
    /** @param  TModel  $model */
    public function __construct(protected Model $model) {}

    /** @return Builder<TModel> */
    public function query(): Builder
    {
        return $this->model->newQuery();
    }

    /** @return TModel */
    public function findOrFail(int|string $id, array $with = []): Model
    {
        return $this->query()->with($with)->findOrFail($id);
    }

    public function paginate(array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator
    {
        return $this->applyFilters($this->query()->with($with), $filters)
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return TModel */
    public function create(array $attributes): Model
    {
        return $this->query()->create($attributes);
    }

    /**
     * @param  TModel  $model
     * @return TModel
     */
    public function update(Model $model, array $attributes): Model
    {
        $model->update($attributes);

        return $model->refresh();
    }

    /** @param  TModel  $model */
    public function delete(Model $model): void
    {
        $model->delete();
    }

    /** Domain filters (search, status, dates, sort): overridden by child repositories. */
    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query;
    }
}
