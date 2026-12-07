# Rencana Migrasi Backend: Repository → Service → Controller

Tujuan: controller tipis, logika bisnis di satu tempat, validasi di Form Request, bentuk data keluar dari
API Resource, dan **format respons JSON yang sama** untuk `routes/web.php` maupun `routes/api.php`.

```
Route ─ middleware (auth, role, project) ─ FormRequest (authorize + rules)
   └─ Controller (tipis: terima request, panggil service, pilih bentuk respons)
        └─ Service (aturan bisnis, transaksi, notifikasi, event)
             └─ Repository (query Eloquent: filter, eager load, paginate)
                  └─ Model (relasi, cast, global scope proyek)
   ◄─ Resource (bentuk data) ─ ApiResponse / Inertia (bungkus respons)
```

## 1. Kondisi sekarang (hasil survei, 2026-12-05)

| Temuan | Angka | Dampak |
| --- | --- | --- |
| Controller terbesar | `CalonPelangganController` 2.657 baris, 11 controller lain > 1.000 baris | Query, validasi, aturan bisnis, dan format respons bercampur |
| `response()->json(...)` ditulis manual | 537× | Kunci tidak seragam: `success` 474×, `message` 375×, `error` 179×, `data` 120×, `status` 68×, `errors` 53× |
| Validasi di controller | `->validate()` 85×, `Validator::make` 50× | Aturan tersebar; tidak bisa dipakai ulang web ↔ API |
| Form Request / API Resource / Repository | 0 | Folder `app/Http/Requests`, `app/Http/Resources`, `app/Repositories` belum ada |
| Exception handler | kosong (`bootstrap/app.php` → `withExceptions`) | Setiap method membungkus `try/catch` sendiri; ada `catch` yang menelan error |
| API v1 | `routes/api.php` memanggil **controller Web** + `ForceJsonResponse` | Satu method melayani 3 jenis klien lewat cabang `if ($request->expectsJson() && ! $request->inertia())` |
| Service yang sudah ada | 23 di `app/Services` | Sebagian besar integrasi (Google, Telegram, OpenAI, PDF); tetap dipakai |
| Scope proyek | Global scope di `BaseModuleModel`, `BaReview` (`App\Support\ProjectScope`) | Repository otomatis ikut terbatasi proyek, tidak perlu ditulis ulang |

Kontrak yang **tidak boleh rusak** (dipakai jars-mobile saat ini): `POST /auth/login`, `GET /auth/me`,
`POST /auth/logout`, `GET /broadcasts`, `POST /broadcasts/{id}/seen`, dan POST dari antrean offline
(simpan customer, SK/SR/Gas In + foto). Klien mobile membaca `message` dan `errors` (array per field) saat
gagal, dan `data` saat berhasil. Format baru di bawah tetap memakai kunci itu.

## 2. Keputusan desain

1. **Controller Web dan API dipisah, tapi berbagi Service, Form Request, dan Resource.**
   `Web\CustomerController` mengembalikan Inertia/redirect; `Api\V1\CustomerController` mengembalikan JSON.
   Cabang `expectsJson()` di dalam satu method dihapus. Karena controller tipis, duplikasinya hanya beberapa baris.
2. **Satu format JSON** lewat helper `ApiResponse`, dipakai oleh controller API **dan** endpoint JSON web
   yang dipanggil Vue (`shared/utils/api.ts`).
3. **Error dibentuk di satu tempat** (exception handler), bukan `try/catch` di setiap method.
   Request Inertia tetap ditangani Laravel/Inertia seperti biasa (validasi → redirect + `form.errors`).
4. **Resource yang sama untuk API dan props Inertia**, sehingga halaman web dan aplikasi mobile menerima bentuk data yang sama.
5. **Repository berisi query, bukan pembungkus Eloquent kosong.** Method generik (find, paginate, create,
   update, delete) ada di base; repository turunan menambah query khusus domain (filter, statistik, eager load).
   Tanpa interface per repository dulu: belum ada kebutuhan mengganti implementasi (bisa ditambah nanti).
6. **Service tidak tahu soal HTTP.** Tidak menerima `Request`, tidak mengembalikan response; menerima array
   tervalidasi + user, mengembalikan model/collection, melempar exception bila aturan dilanggar.

## 3. Format respons standar

Berhasil:

```json
{ "success": true, "message": "Pelanggan berhasil didaftarkan", "data": { "...": "..." } }
```

Berhasil dengan pagination (bentuk yang sama juga dipakai props Inertia):

```json
{
  "success": true,
  "message": null,
  "data": [ { "...": "..." } ],
  "meta": { "current_page": 1, "last_page": 5, "per_page": 15, "total": 70, "from": 1, "to": 15 }
}
```

Gagal:

```json
{ "success": false, "message": "Data yang diberikan tidak valid.", "errors": { "no_telepon": ["..."] } }
```

| Status | Kapan | `message` |
| --- | --- | --- |
| 200 / 201 | berhasil / data dibuat | pesan aksi atau `null` |
| 401 | belum login / token salah | `Sesi berakhir, silakan login kembali.` |
| 403 | tidak punya akses | `Anda tidak memiliki akses.` |
| 404 | data tidak ada | `Data tidak ditemukan.` |
| 409 | konflik bisnis (mis. reff ID sudah dipakai) | pesan dari `BusinessException` |
| 422 | validasi gagal | pesan Laravel + `errors` |
| 500 | error tak terduga | `Terjadi kesalahan pada server.` (detail hanya saat `APP_DEBUG=true`, selalu dicatat di log) |

## 4. Struktur folder

```
app/
├─ Exceptions/
│  └─ BusinessException.php              aturan bisnis dilanggar → 409/422 dengan pesan untuk pengguna
├─ Http/
│  ├─ Controllers/
│  │  ├─ Controller.php                  base: + trait AuthorizesRequests
│  │  ├─ Api/ApiController.php           base API: helper ok(), created(), paginated(), noContent()
│  │  ├─ Api/V1/<Domain>Controller.php
│  │  └─ Web/<Domain>Controller.php
│  ├─ Requests/
│  │  ├─ BaseFormRequest.php
│  │  └─ <Domain>/Store<Domain>Request.php, Update<Domain>Request.php, ...
│  └─ Resources/
│     └─ <Domain>/<Domain>Resource.php, <Domain>DetailResource.php
├─ Repositories/
│  ├─ BaseRepository.php
│  └─ <Domain>Repository.php
├─ Services/
│  ├─ BaseService.php
│  ├─ <Domain>/<Domain>Service.php        service domain baru per folder
│  └─ GoogleDriveService.php, ...         service integrasi yang sudah ada (tetap)
└─ Support/Http/
   ├─ ApiResponse.php                     pembentuk JSON standar
   └─ Paginated.php                       paginator + Resource → { data, meta } (API & Inertia)
```

## 5. Fondasi (dibuat di Fase 0)

Kode di bawah adalah rancangan; diketik saat Fase 0 dan disesuaikan saat review.

### 5.1 `App\Support\Http\Paginated`

```php
final class Paginated
{
    /** @param class-string<JsonResource> $resource */
    public static function make(LengthAwarePaginator $paginator, string $resource): array
    {
        return [
            'data' => $resource::collection($paginator->getCollection())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];
    }
}
```

### 5.2 `App\Support\Http\ApiResponse`

```php
final class ApiResponse
{
    public static function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        $body = ['success' => true, 'message' => $message, 'data' => $data instanceof JsonResource ? $data->resolve() : $data];

        return response()->json($meta === [] ? $body : $body + ['meta' => $meta], $status);
    }

    public static function created(mixed $data = null, ?string $message = null): JsonResponse
    {
        return self::success($data, $message, 201);
    }

    /** @param class-string<JsonResource> $resource */
    public static function paginated(LengthAwarePaginator $paginator, string $resource, ?string $message = null): JsonResponse
    {
        $page = Paginated::make($paginator, $resource);

        return self::success($page['data'], $message, 200, $page['meta']);
    }

    public static function error(string $message, int $status = 400, array $errors = []): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message] + ($errors === [] ? [] : ['errors' => $errors]), $status);
    }
}
```

### 5.3 Exception handler (`bootstrap/app.php`)

```php
->withExceptions(function (Exceptions $exceptions): void {
    $wantsJson = fn (Request $r) => $r->is('api/*') || ($r->expectsJson() && ! $r->inertia());

    $exceptions->render(fn (ValidationException $e, Request $r) => $wantsJson($r)
        ? ApiResponse::error($e->getMessage(), 422, $e->errors()) : null);
    $exceptions->render(fn (BusinessException $e, Request $r) => $wantsJson($r)
        ? ApiResponse::error($e->getMessage(), $e->status()) : null);
    $exceptions->render(fn (AuthenticationException $e, Request $r) => $wantsJson($r)
        ? ApiResponse::error('Sesi berakhir, silakan login kembali.', 401) : null);
    $exceptions->render(fn (AuthorizationException|AccessDeniedHttpException $e, Request $r) => $wantsJson($r)
        ? ApiResponse::error('Anda tidak memiliki akses.', 403) : null);
    $exceptions->render(fn (NotFoundHttpException $e, Request $r) => $wantsJson($r)
        ? ApiResponse::error('Data tidak ditemukan.', 404) : null);
    $exceptions->render(fn (Throwable $e, Request $r) => $wantsJson($r) && ! config('app.debug')
        ? ApiResponse::error('Terjadi kesalahan pada server.', $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500) : null);
})
```

`return null` = biarkan Laravel menangani seperti biasa (halaman error untuk web, redirect untuk Inertia).
Exception tetap tercatat di log oleh Laravel.

### 5.4 `App\Repositories\BaseRepository`

```php
/** @template TModel of Model */
abstract class BaseRepository
{
    /** @param TModel $model */
    public function __construct(protected Model $model) {}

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
        return $this->applyFilters($this->query()->with($with), $filters)->paginate($perPage)->withQueryString();
    }

    /** @return TModel */
    public function create(array $attributes): Model
    {
        return $this->query()->create($attributes);
    }

    /** @param TModel $model @return TModel */
    public function update(Model $model, array $attributes): Model
    {
        $model->update($attributes);

        return $model->refresh();
    }

    public function delete(Model $model): void
    {
        $model->delete();
    }

    /** Filter khusus domain (search, status, tanggal, sort): di-override repository turunan. */
    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query;
    }
}
```

Turunannya cukup menyebut model; container Laravel mengisi constructor otomatis:

```php
/** @extends BaseRepository<CalonPelanggan> */
class CustomerRepository extends BaseRepository
{
    public function __construct(CalonPelanggan $model)
    {
        parent::__construct($model);
    }

    protected function applyFilters(Builder $query, array $filters): Builder { /* search, status, tanggal, sort */ }

    public function stats(): array { /* jumlah per status */ }
}
```

### 5.5 `App\Services\BaseService`

```php
abstract class BaseService
{
    /** Jalankan beberapa penulisan sebagai satu kesatuan: gagal satu, batal semua. */
    protected function transaction(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }
}
```

Sengaja kecil. Service turunan menerima repository lewat constructor dan berisi aturan bisnis
(mis. `CustomerService::register()`, `validate()`, `reject()`), bukan salinan CRUD repository.

### 5.6 `App\Http\Requests\BaseFormRequest`

```php
abstract class BaseFormRequest extends FormRequest
{
    /** Akses per role ditangani middleware `role:`; override bila perlu cek per data (mis. proyek). */
    public function authorize(): bool
    {
        return true;
    }

    /** Nama field dalam bahasa Indonesia untuk pesan error. */
    public function attributes(): array
    {
        return [];
    }
}
```

Normalisasi input (mis. `ReffIdHelper::normalize`) pindah ke `prepareForValidation()` di request turunan.

### 5.7 Controller dasar

```php
abstract class Controller
{
    use AuthorizesRequests;
}

abstract class ApiController extends Controller
{
    protected function ok(mixed $data = null, ?string $message = null): JsonResponse { return ApiResponse::success($data, $message); }
    protected function created(mixed $data = null, ?string $message = null): JsonResponse { return ApiResponse::created($data, $message); }
    protected function paginated(LengthAwarePaginator $page, string $resource): JsonResponse { return ApiResponse::paginated($page, $resource); }
    protected function noContent(?string $message = null): JsonResponse { return ApiResponse::success(null, $message); }
}
```

### 5.8 Contoh hasil akhir (satu aksi, dua klien)

```php
// Web\CustomerController
public function store(StoreCustomerRequest $request): RedirectResponse
{
    $customer = $this->customers->register($request->validated(), $request->user());

    return to_route('customers.show', $customer->reff_id_pelanggan)->with('success', 'Pelanggan berhasil didaftarkan');
}

public function index(CustomerIndexRequest $request): Response
{
    return Inertia::render('customers/Index', [
        'customers' => Paginated::make($this->customers->list($request->validated()), CustomerResource::class),
        'stats' => $this->customers->stats(),
    ]);
}

// Api\V1\CustomerController
public function store(StoreCustomerRequest $request): JsonResponse
{
    $customer = $this->customers->register($request->validated(), $request->user());

    return $this->created(new CustomerResource($customer), 'Pelanggan berhasil didaftarkan');
}
```

## 6. Konvensi

| Lapisan | Boleh | Tidak boleh |
| --- | --- | --- |
| Controller | ambil `$request->validated()`, panggil service, pilih respons | query Eloquent, `try/catch` umum, `response()->json([...])` manual |
| Form Request | `rules()`, `authorize()`, `prepareForValidation()`, `attributes()` | memanggil service / menyimpan data |
| Service | aturan bisnis, transaksi, notifikasi, memanggil service integrasi | `Request`, `response()`, `session()`, `redirect()` |
| Repository | query, filter, eager load, agregat | aturan bisnis, notifikasi |
| Resource | bentuk output, tanggal ISO 8601, boolean asli, `whenLoaded` untuk relasi | query baru (hindari N+1) |

Penamaan: `Store<Domain>Request`, `Update<Domain>Request`, `<Aksi><Domain>Request` (mis. `RejectCustomerRequest`);
`<Domain>Resource` (daftar), `<Domain>DetailResource` (detail); method service memakai kata kerja bisnis
(`register`, `validate`, `reject`, `syncToSheet`), bukan `store`/`update` saja.

Generator (di container):

| Membuat | Perintah |
| --- | --- |
| Form Request | `php artisan make:request Customer/StoreCustomerRequest` |
| Resource | `php artisan make:resource Customer/CustomerResource` |
| Repository / Service / helper | `php artisan make:class Repositories/CustomerRepository` |
| Exception | `php artisan make:exception BusinessException` |
| Controller API | `php artisan make:controller Api/V1/CustomerController` |

## 7. Fase pengerjaan

Setiap fase = satu branch dari `main` + satu Pull Request, semua test lolos, tanpa mengubah perilaku yang
dilihat pengguna kecuali disebut. Urutan domain mengikuti migrasi frontend agar file yang sama tidak
dikerjakan dua kali.

| Fase | Isi | Selesai bila |
| --- | --- | --- |
| **0. Fondasi** | `ApiResponse`, `Paginated`, `BusinessException`, exception handler, `BaseRepository`, `BaseService`, `BaseFormRequest`, `Controller` + `ApiController`; test kontrak format (200/201/401/403/404/422/500) | Test kontrak lolos; respons endpoint lama tidak berubah |
| **1. Pilot: Broadcast** | Domain kecil yang punya rute web **dan** API: `BroadcastRepository`, `BroadcastService`, Form Request, `BroadcastResource`, `Api\V1\BroadcastController` | Pola terbukti di satu domain; mobile tetap menerima `data` broadcast yang sama |
| **2. Auth API + Projects** | `Api\V1\AuthController` memakai `ApiResponse` + `UserResource`; `ProjectRepository/Service`, `ProjectResource` (dipakai `/api/v1/projects` dan halaman projects) | `LoginResponse` di jars-mobile tetap cocok (lihat catatan kontrak) |
| **3. Customers** | Pecah `CalonPelangganController` (2.657 baris): `CustomerRepository`, `CustomerService` (register, update, validate, reject, delete), `CustomerImportService`, `CustomerSyncService`, `CustomerDocumentService`; Form Request per aksi; `CustomerResource` + `CustomerDetailResource` untuk Inertia **dan** API | Rute API customers menunjuk `Api\V1\CustomerController`; cabang `expectsJson` di controller web hilang |
| **4. SK / SR / Gas In** | Satu `ModuleRepository` abstrak untuk tiga model `BaseModuleModel` + turunan per modul; service unggah foto; dikerjakan **sebelum** frontend Grup 5 | Rute API modul menunjuk controller API; halaman Grup 5 langsung memakai Resource |
| **5. Approvals** | `PhotoApprovalService` dipecah per tahap (tracer, CGP) + Form Request approve/reject | Sebelum frontend Grup 7 |
| **6. Jalur** | Cluster, line number, lowering, joint, import (MC-0, KMZ) | Sebelum frontend Grup 8 |
| **7. Sisanya** | Dashboard, laporan, HSE, admin, notifikasi, tasks, profile | — |
| **8. Pembersihan** | Hapus `try/catch` umum, `Validator::make`, `response()->json` manual, cabang `expectsJson`; `ForceJsonResponse` tetap | Angka di tabel survei menjadi 0 di luar `ApiResponse` |

Ukuran kemajuan (dicek ulang tiap fase):

```powershell
docker compose exec jars-app sh -c "grep -rho 'response()->json(' app/Http/Controllers | wc -l"
```

## 8. Catatan kontrak API mobile

- Format baru tetap memakai `success`, `message`, `data`, `errors`, jadi `ApiError` di jars-mobile tidak perlu diubah.
- `POST /auth/login` sekarang mengirim `token`, `token_type`, `expires_at`, `user` di tingkat atas (bukan di `data`).
  Pilihan: (a) dibiarkan sebagai pengecualian yang didokumentasikan, atau (b) dipindah ke `data` bersamaan dengan
  perubahan `LoginResponse` di jars-mobile (commit mobile terpisah, dirilis bersamaan). Diputuskan di Fase 2.
- Daftar dengan pagination berubah dari objek paginator Laravel (`data.data`, `data.current_page`) menjadi
  `data` + `meta`. Saat ini aplikasi mobile belum memakai daftar mana pun, jadi aman; tipe `Paginated<T>` di
  `resources/js/shared/types/pagination.ts` dan komponen `Pagination.vue` disesuaikan ketika domainnya dipindah.

## 9. Pengujian per fase

- **Kontrak API** (`tests/Feature/Api/*`): `assertJsonStructure(['success', 'message', 'data'])` dan status code per kasus.
- **Form Request**: satu test per aturan penting (wajib diisi, format, unik).
- **Service**: test dengan `RefreshDatabase` untuk aturan bisnis (mis. reff ID ganda → `BusinessException`).
- **Halaman Inertia**: `assertInertia` tetap seperti sekarang; prop daftar berubah ke `data` + `meta`.
- Sebelum PR: `php artisan test`, `./vendor/bin/pint --test`, `npm run type-check`, `npm run build`.

## 10. Di luar cakupan (dicatat, dibahas nanti)

- Policy Laravel per model (sekarang akses memakai middleware `role:` + global scope proyek).
- DTO / Data object untuk input service (sekarang cukup array dari `validated()`).
- Interface per repository dan binding di service provider.
- Versi API v2.
