// JSON shape of Laravel's LengthAwarePaginator (`->paginate()` sent as an
// Inertia prop). Only the fields the Vue components read are listed.

export interface Paginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}
