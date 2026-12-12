<?php

namespace App\Http\Controllers\Web;

use App\Http\Resources\Module\ModuleRecordResource;
use App\Models\SkData;
use App\Services\ModuleRecordService;
use App\Support\Modules\InputModuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * SK pages that moved to Vue (Inertia). The rest of SK (create, show, edit, photos,
 * approvals) and the mobile API still use SkDataController.
 */
class SkController extends WebController
{
    private const MODULE = 'sk';

    public function __construct(private readonly ModuleRecordService $records) {}

    public function index(Request $request): InertiaResponse
    {
        $filters = $this->filters($request);
        $canDelete = $this->records->canDelete($request->user());
        $definition = InputModuleRegistry::get(self::MODULE);

        $records = $this->records
            ->paginate(self::MODULE, $filters, $filters['per_page'])
            ->through(fn (SkData $sk) => new ModuleRecordResource($sk, self::MODULE, $canDelete)->resolve());

        return $this->render('modules/RecordIndex', [
            'module' => [
                'key' => self::MODULE,
                'title' => $definition['title'],
                'subtitle' => $definition['subtitle'],
                'date_label' => $definition['date_label'],
                'create_label' => $definition['create_label'],
                'index_url' => route('sk.index'),
                'create_url' => route('sk.create'),
            ],
            'records' => $records,
            'stats' => $this->records->stats(self::MODULE),
            'statuses' => collect(InputModuleRegistry::STATUSES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'filters' => [...$filters, 'per_page' => $filters['per_page'] === 15 ? '' : (string) $filters['per_page']],
        ]);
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

    public function destroy(SkData $sk): RedirectResponse
    {
        try {
            $this->records->delete($sk);
        } catch (\Throwable $e) {
            report($e);

            return $this->failure('Terjadi kesalahan saat menghapus data dan file terkait.');
        }

        return $this->success("SK {$sk->reff_id_pelanggan} berhasil dihapus.");
    }
}
