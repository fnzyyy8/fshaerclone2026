<?php

namespace Tests\Feature\Api;

use App\Exceptions\BusinessException;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Every /api answer has the same JSON shape: { success, message, data | errors }. */
class ApiResponseContractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/_contract')->group(function () {
            Route::get('ok', fn () => ApiResponse::success(['id' => 1], 'Berhasil'));
            Route::post('created', fn () => ApiResponse::created(['id' => 2], 'Dibuat'));
            Route::get('paginated', fn () => ApiResponse::paginated(
                new LengthAwarePaginator([['id' => 1], ['id' => 2]], 5, 2, 1),
                JsonResource::class,
            ));
            Route::post('validation', fn (Request $request) => $request->validate(['nama' => 'required']));
            Route::get('business', fn () => throw new BusinessException('Reff ID sudah dipakai.'));
            Route::get('login-required', fn () => 'never')->middleware('auth:sanctum');
            Route::get('forbidden', fn () => abort(403));
            Route::get('forbidden-custom', fn () => abort(403, 'Bukan proyek Anda.'));
            Route::get('missing', fn () => throw (new ModelNotFoundException)->setModel(User::class, [999]));
            Route::get('ready-response', fn () => throw new HttpResponseException(response()->json(['custom' => true], 418)));
            Route::get('crash', fn () => throw new RuntimeException('detail rahasia'));
        });
    }

    public function test_success_has_data_and_message(): void
    {
        $this->getJson('/api/_contract/ok')
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Berhasil', 'data' => ['id' => 1]]);
    }

    public function test_created_answers_201(): void
    {
        $this->postJson('/api/_contract/created')
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', 2);
    }

    public function test_paginated_has_data_and_meta(): void
    {
        $this->getJson('/api/_contract/paginated')
            ->assertOk()
            ->assertJsonPath('data', [['id' => 1], ['id' => 2]])
            ->assertJsonPath('meta', [
                'current_page' => 1, 'last_page' => 3, 'per_page' => 2, 'total' => 5, 'from' => 1, 'to' => 2,
            ]);
    }

    public function test_validation_error_is_422_with_field_errors(): void
    {
        $this->postJson('/api/_contract/validation')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('nama');
    }

    public function test_business_rule_is_409_with_its_message(): void
    {
        $this->getJson('/api/_contract/business')
            ->assertStatus(409)
            ->assertExactJson(['success' => false, 'message' => 'Reff ID sudah dipakai.']);
    }

    public function test_missing_token_is_401(): void
    {
        $this->getJson('/api/_contract/login-required')
            ->assertUnauthorized()
            ->assertExactJson(['success' => false, 'message' => 'Sesi berakhir, silakan login kembali.']);
    }

    public function test_forbidden_is_403_and_keeps_messages_written_in_the_app(): void
    {
        $this->getJson('/api/_contract/forbidden')
            ->assertForbidden()
            ->assertExactJson(['success' => false, 'message' => 'Anda tidak memiliki akses.']);

        $this->getJson('/api/_contract/forbidden-custom')
            ->assertForbidden()
            ->assertJsonPath('message', 'Bukan proyek Anda.');
    }

    public function test_missing_model_and_unknown_route_are_404(): void
    {
        $this->getJson('/api/_contract/missing')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Data tidak ditemukan.']);

        $this->getJson('/api/_contract/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('message', 'Data tidak ditemukan.');
    }

    public function test_ready_made_responses_pass_through_untouched(): void
    {
        $this->getJson('/api/_contract/ready-response')
            ->assertStatus(418)
            ->assertExactJson(['custom' => true]);
    }

    public function test_server_error_is_500_without_internal_details(): void
    {
        config(['app.debug' => false]);

        $this->getJson('/api/_contract/crash')
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'message' => 'Terjadi kesalahan pada server.']);
    }
}
