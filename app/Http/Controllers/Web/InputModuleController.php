<?php

namespace App\Http\Controllers\Web;

use App\Http\Resources\Module\ModuleRecordResource;
use App\Services\ModuleDetailService;
use App\Services\ModuleFormService;
use App\Services\ModuleRecordService;
use App\Support\Modules\InputModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * List page (modules/RecordIndex.vue), detail page (modules/RecordShow.vue), create and
 * edit pages (modules/RecordCreate.vue, modules/RecordEdit.vue) and delete of an input
 * module (SK, SR, Gas In). A child sets MODULE (a key of InputModuleRegistry) and adds
 * show() / edit() / destroy() with its own route-model binding, calling showRecord() /
 * editRecord() / deleteRecord(). Saving still goes through the *DataController JSON
 * endpoints (store, update, photos/draft).
 */
abstract class InputModuleController extends WebController
{
    protected const MODULE = '';

    public function __construct(
        protected readonly ModuleRecordService $records,
        protected readonly ModuleDetailService $details,
        protected readonly ModuleFormService $forms,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $filters = $this->filters($request);
        $canDelete = $this->records->canDelete($request->user());
        $definition = InputModuleRegistry::get(static::MODULE);

        $records = $this->records
            ->paginate(static::MODULE, $filters, $filters['per_page'])
            ->through(fn (Model $record) => new ModuleRecordResource($record, static::MODULE, $canDelete)->resolve());

        return $this->render('modules/RecordIndex', [
            'module' => [
                'key' => static::MODULE,
                'title' => $definition['title'],
                'subtitle' => $definition['subtitle'],
                'date_label' => $definition['date_label'],
                'create_label' => $definition['create_label'],
                'index_url' => route("{$definition['route']}.index"),
                'create_url' => route("{$definition['route']}.create"),
            ],
            'records' => $records,
            'stats' => $this->records->stats(static::MODULE),
            'statuses' => collect(InputModuleRegistry::STATUSES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'filters' => [...$filters, 'per_page' => $filters['per_page'] === 15 ? '' : (string) $filters['per_page']],
        ]);
    }

    protected function showRecord(Request $request, Model $record): InertiaResponse
    {
        return $this->render('modules/RecordShow', [
            'module' => [
                'key' => static::MODULE,
                'label' => InputModuleRegistry::detail(static::MODULE)['label'],
            ],
            'record' => $this->details->build(static::MODULE, $record, $request->user()),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        return $this->render('modules/RecordCreate', $this->forms->create(static::MODULE, (string) $request->query('reff_id', '')));
    }

    protected function editRecord(Model $record): InertiaResponse
    {
        return $this->render('modules/RecordEdit', $this->forms->edit(static::MODULE, $record));
    }

    protected function deleteRecord(Model $record): RedirectResponse
    {
        if ($reason = $this->records->deleteBlockReason($record)) {
            return $this->failure($reason);
        }

        try {
            $this->records->delete($record);
        } catch (\Throwable $e) {
            report($e);

            return $this->failure('Terjadi kesalahan saat menghapus data dan file terkait.');
        }

        // "Data SK" -> "SK"
        $title = str(InputModuleRegistry::get(static::MODULE)['title'])->after('Data ');

        return $this->success("{$title} {$record->reff_id_pelanggan} berhasil dihapus.");
    }

    /**
     * Filters from the query string. Unknown values are dropped instead of failing
     * validation, so an old or hand-edited link still opens the list.
     *
     * @return array{search: string, module_status: string, tanggal_dari: string, tanggal_sampai: string, per_page: int}
     */
    private function filters(Request $request): array
    {
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : '';
        $status = (string) $request->query('module_status');
        $perPage = (int) $request->query('per_page');

        return [
            'search' => mb_substr(trim((string) $request->query('search')), 0, 100),
            'module_status' => array_key_exists($status, InputModuleRegistry::STATUSES) ? $status : '',
            'tanggal_dari' => $date('tanggal_dari'),
            'tanggal_sampai' => $date('tanggal_sampai'),
            'per_page' => in_array($perPage, [15, 25, 50, 100], true) ? $perPage : 15,
        ];
    }
}
