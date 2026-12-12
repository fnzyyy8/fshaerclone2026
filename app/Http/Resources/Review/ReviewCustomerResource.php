<?php

namespace App\Http\Resources\Review;

use App\Models\CalonPelanggan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One customer row of the tracer or CGP review list (approvals/ReviewCustomers.vue).
 * Turns the services' status arrays (sequential_status / cgp_status) into one state per
 * module, so both pages use the same Vue components.
 *
 * @mixin CalonPelanggan
 */
class ReviewCustomerResource extends JsonResource
{
    public const MODULES = ['sk' => 'SK', 'sr' => 'SR', 'gas_in' => 'Gas In'];

    /** @param 'tracer'|'cgp' $reviewer */
    public function __construct(mixed $resource, private readonly string $reviewer)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $modules = [];
        foreach (self::MODULES as $key => $label) {
            $modules[] = ['key' => $key, 'label' => $label, ...($this->reviewer === 'cgp' ? $this->cgpState($key) : $this->tracerState($key))];
        }

        return [
            'reff_id_pelanggan' => $this->reff_id_pelanggan,
            'nama_pelanggan' => $this->nama_pelanggan,
            'alamat' => $this->alamat,
            'modules' => $modules,
            'review_url' => route("approvals.{$this->reviewer}.".($this->reviewer === 'cgp' ? 'customer-photos' : 'photos'), $this->reff_id_pelanggan),
        ];
    }

    /**
     * Same order as the old Blade list: completed, rejected, pending.
     *
     * @return array{state: string, text: string, rejected_count: int, rejections: list<array<string, mixed>>}
     */
    private function tracerState(string $key): array
    {
        $status = (array) ($this->sequential_status ?? []);
        $module = (array) ($status['modules'][$key] ?? []);
        $rejected = (int) ($module['rejected_count'] ?? 0);

        [$state, $text] = match (true) {
            ! ($module['has_data'] ?? false) => ['none', 'Belum ada data'],
            (bool) ($status["{$key}_completed"] ?? false) => ['approved', 'Selesai'],
            ($status["{$key}_rejected"] ?? false) || $rejected > 0 => ['rejected', 'Ada penolakan'],
            ! ($module['has_photos'] ?? false) => ['none', 'Belum ada foto'],
            ($module['photo_status'] ?? null) === 'has_pending' => ['ready', 'Menunggu review'],
            ($module['photo_status'] ?? null) === 'has_approved' => ['in_progress', 'Sebagian disetujui'],
            default => ['none', 'Draft'],
        };

        return ['state' => $state, 'text' => $text, 'rejected_count' => $rejected, 'rejections' => []];
    }

    /**
     * Same order as the old Blade list: completed, ready, in progress, waiting tracer.
     *
     * @return array{state: string, text: string, rejected_count: int, rejections: list<array<string, mixed>>}
     */
    private function cgpState(string $key): array
    {
        $status = (array) ($this->cgp_status ?? []);
        $rejections = (array) ($status["{$key}_rejections"]['all'] ?? []);

        [$state, $text] = match (true) {
            (bool) ($status["{$key}_completed"] ?? false) => ['approved', 'Disetujui CGP'],
            (bool) ($status["{$key}_ready"] ?? false) => ['ready', 'Siap review CGP'],
            (bool) ($status["{$key}_in_progress"] ?? false) => ['in_progress', 'Sedang berjalan'],
            (bool) ($status["{$key}_waiting_tracer"] ?? false) => ['waiting', 'Menunggu tracer'],
            default => ['none', 'Belum ada'],
        };

        return [
            'state' => $state,
            'text' => $text,
            'rejected_count' => count($rejections),
            'rejections' => array_map(fn (array $r) => [
                'label' => $r['label'] ?? '',
                'user_name' => $r['user_name'] ?? '',
                'rejected_at' => $r['rejected_at'] ?? null,
                'notes' => $r['notes'] ?? null,
            ], $rejections),
        ];
    }
}
