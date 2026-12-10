# Catatan Belajar — aergas + jars-mobile

Roadmap dan progres belajar. Dibaca Claude setiap awal sesi (lihat [CLAUDE.md](CLAUDE.md)).
Status: ⬜ belum · 🟡 sedang · ✅ selesai

## Kesepakatan cara belajar

- **Pertanyaan di tengah proses:** jika pengguna bertanya tentang langkah yang sedang dikerjakan,
  Claude menjawab pertanyaannya dulu, lalu **mengirim ulang langkah yang sedang berjalan secara lengkap**
  (perintah dan kode yang belum selesai, plus posisi terakhir pengguna). Tujuannya agar pengguna tidak perlu
  menggulir ke atas atau meminta baris sebelumnya dibuat ulang.
- **Sarankan perintah CLI untuk membuat file.** Jika file yang dibuat punya generator (controller, model,
  migration, middleware, request, view, dll.), Claude menyarankan perintah CLI-nya dulu, dijalankan di container:
  `docker compose exec jars-app php artisan make:...`. Setelah file dibuat oleh CLI, baru pengguna mengetik isinya.
  Lihat daftar generator dengan `docker compose exec jars-app php artisan list make`.
- **Tunjukkan baris sebelumnya dan baris sesudahnya untuk setiap kode yang diketik di file yang sudah ada**, agar
  posisinya jelas. Semua dalam **satu blok kode** per perubahan:
  `// ---- kode sebelum` + 1–3 baris yang sudah ada (salin persis), `// ---- ketik di sini` + kode baru,
  `// ---- kode sesudahnya` + 1–3 baris yang sudah ada. Untuk mengganti, baris lama **tidak** dimasukkan ke blok:
  sebut di teks di luar blok (mis. "ganti baris 75"), dan blok hanya berisi `// ---- ganti dengan` + kode baru,
  diapit kode sebelum/sesudahnya. File baru cukup ditulis utuh.
- **Class NativeWind (mobile):** class yang pendek atau hanya dipakai sekali ditulis langsung di `className`.
  Objek `const styles = {...}` hanya untuk class yang panjang atau dipakai berulang (disepakati 2026-12-09).

### Contekan CLI generator (Laravel 13, dijalankan di container)

Awali setiap perintah dengan `docker compose exec jars-app`.

| Membuat | Perintah | Hasil |
|---|---|---|
| View Blade | `php artisan make:view nama` | `resources/views/nama.blade.php` |
| Controller | `php artisan make:controller Web/NamaController` | `app/Http/Controllers/Web/NamaController.php` |
| Model + migration | `php artisan make:model Nama -m` | `app/Models/Nama.php` + file di `database/migrations/` |
| Migration saja | `php artisan make:migration add_kolom_to_tabel_table` | file di `database/migrations/` |
| Middleware | `php artisan make:middleware NamaMiddleware` | `app/Http/Middleware/NamaMiddleware.php` |
| Form Request (validasi) | `php artisan make:request SimpanNamaRequest` | `app/Http/Requests/SimpanNamaRequest.php` |
| Middleware Inertia | `php artisan inertia:middleware` | `app/Http/Middleware/HandleInertiaRequests.php` |
| Test | `php artisan make:test NamaTest` | `tests/Feature/NamaTest.php` |
| Cek gaya kode (tanpa mengubah) | `./vendor/bin/pint --test path/file.php` | daftar masalah gaya |
| Ganti nama file (riwayat git tetap) | `git mv lama.js baru.ts` (di Windows) | file berganti nama, git mencatatnya sebagai *rename* |
| Tambah script npm | `npm pkg set "scripts.nama=perintah"` (di Windows) | baris baru di `scripts` `package.json` |
| Rapikan gaya kode | `./vendor/bin/pint path/file.php` | file dirapikan sesuai gaya Laravel |

Bantuan untuk satu perintah: tambahkan `--help`, mis. `php artisan make:controller --help`.
Dokumentasi: https://laravel.com/docs/13.x/artisan

## Posisi sekarang

- Fase: R selesai — realtime jalan di web dan APK preview (produksi, 2026-12-06)
- **Fase 3.1 dan 3.2 selesai** (dicek 2026-12-10, masuk master lewat PR #14 dan #15). Catatan lama di bawah hanya riwayat.
  Orientasi kamera + bingkai 4:3 + overlay stamp **selesai dan diuji di HP (2026-12-09)**.
  Langkah 7 (`captureRef`, opsi `stamp`, logo) dan 8 (halaman foto reusable) selesai 2026-12-09, sudah masuk master (PR #10).
  APK preview perlu di-build ulang (workflow "EAS Build (APK)") karena PR #10 menambah modul native. **Lanjut:** halaman form
  reusable SK/SR/Gas In (`src/app/forms/[module].tsx` + `src/domains/forms/modules.ts`, arahan sudah diberikan), lalu kirim foto ke server (`POST /api/sk/{id}/photos/draft`, field `file` + `slot_type`; server terima jpg/jpeg/png/webp/pdf ≤ 35 MB di semua slot) dan simpan data form SK. Lint: pakai `npm run lint` (`npx expo lint` tanpa `src` gagal karena `components/ui/**` diabaikan).
- **PENGINGAT (diminta pengguna): saat ditanya "pekerjaan terakhir", ingatkan pratinjau PDF.** Thumbnail PDF isometrik
  di `photos/[module]` memakai `react-native-pdf-thumbnail` 2.0.0, ukuran kotak sama dengan foto (4:3, `contentFit="contain"`).
  Butuh development build (`expo-dev-client` + `eas build --profile development`); build sudah dimulai, kode belum diberikan.
- Keamanan VPS (2026-12-09, dikerjakan pengguna): ufw aktif. Masuk hanya `OpenSSH`, `Nginx Full`, dan
  `172.16.0.0/12 → 172.17.0.1:3306` (container ke mysql-docker-proxy; tanpa aturan ini semua halaman 500).
  Belum dicek: SSH (`PasswordAuthentication`, login root, fail2ban), HTTPS/HSTS di nginx host, `APP_DEBUG=false` di `.env` produksi.
  Kalimat "the VPS has no firewall" di `scripts/deploy/mysql-docker-proxy/README.md` perlu diperbarui.
- **Rancangan BA per SPK (disepakati 2026-12-10, belum dikerjakan):** template dibuat online, dokumen dirender offline di HP.
  Admin upload Word klien di web (Vue), Gotenberg mengubahnya sekali jadi `base.pdf`, lalu admin menaruh posisi field
  (`fields.json`). HP mengunduh template SPK-nya, mengisi PDF dengan `pdf-lib` saat offline, pelanggan me-review PDF itu,
  lalu tanda tangan. PDF bertanda tangan masuk outbox dan disimpan server apa adanya (+ hash SHA-256).
  Penanda tangan bebas: cukup nama yang bisa diubah di lapangan. Font: Arial → Liberation Sans, Calibri → Carlito.
- **Gotenberg sudah jalan di produksi** (PR #37, 2026-12-10): container `aergas-prod-gotenberg`, tanpa port publik,
  `mem_limit 768m`, `cpus 1.0`; `App\Services\GotenbergService` (`docxToPdf`, `isHealthy`). VPS 4 GB RAM / 2 vCPU.
- Topik berikutnya: form offline dengan draft otomatis di jars-mobile (memakai `sendOrQueue` yang sudah ada), dikirim lewat `eas update`
- Sesudah itu: **membaca ulang** fondasi TS + Inertia (T.3–T.5, V.5, V.6) dan komponen global, lalu V.7 dasar Vue + TS
- Catatan: fondasi dikerjakan langsung oleh Claude (2026-12-05) atas permintaan pengguna ("skip pelajaran"). Halaman Blade tetap jalan; tidak ada barrel file (`index.ts` yang hanya me-*re-export*), setiap import menunjuk file aslinya.

## Fase 1 — Memahami backend aergas (Laravel)

| # | Topik | Status | Catatan |
|---|---|---|---|
| 1.1 | Peta proyek: isi `app/`, `routes/`, `config/`, `database/`; cara menjalankan aergas di lokal | ✅ | Paham peta folder lewat fitur Calon Pelanggan. aergas jalan di Docker (`jars-app`, `jars-db`); sudah login di localhost:8000, buka /customers, `php artisan --version` = Laravel 13 |
| 1.2 | Alur satu request web: route → middleware → controller → view | ⬜ | Dipelajari sambil mengerjakan V.6 |
| 1.3 | Model & Eloquent: tabel, migrasi, relasi | ⬜ | |
| 1.4 | Validasi input (Form Request) dan pesan error | ⬜ | |
| 1.5 | Login: session (web) vs token Sanctum (API) | ⬜ | |
| 1.6 | API untuk mobile: `routes/api.php`, prefix `/api/v1`, format JSON | ⬜ | |
| 1.7 | Mencoba API secara manual (curl / Postman) | ⬜ | |
| 1.8 | Fitur kecil pertama di API, diketik sendiri | ⬜ | |

## Fase V — Migrasi bertahap ke Vue 3 + Inertia (prioritas)

Prinsip: halaman Blade lama tetap jalan. Halaman dipindah ke Vue **satu per satu**.
Halaman Inertia memakai root template sendiri (`resources/views/app.blade.php`) dan entry JS sendiri
(`resources/js/inertia.ts`), jadi isi `layouts/app.blade.php` dan Alpine tidak diubah.
**TypeScript dulu:** atas permintaan pengguna, file JS yang ada diubah ke TS **sebelum** membuat halaman Vue (lihat Fase T). Semua kode Vue baru ditulis TS (`<script setup lang="ts">`). Vite tidak memeriksa tipe; pemeriksa tipe = `npm run type-check` (`vue-tsc --build`).
Package Composer dipasang **di dalam container** (`docker compose exec jars-app ...`), karena `vendor/` dan `node_modules/` ada di volume Docker.
Sumber: https://inertiajs.com/server-side-setup · https://inertiajs.com/client-side-setup (Inertia v3)

| # | Topik | Status | Catatan |
|---|---|---|---|
| V.1 | Branch fitur `feat/inertia-vue` dari `main` terbaru (pekerjaan nyata, lewat PR); `composer require inertiajs/inertia-laravel` | ✅ | inertia-laravel v3.8.0 di container; `composer install` di Windows agar PhpStorm mengenali package. Pola: pasang di container → `composer install`/`npm install` di Windows |
| V.2 | Root template `resources/views/app.blade.php` | ✅ | Dibuat dengan `make:view app`. Judul cadangan di slot `<x-inertia::head>`. Peringatan PhpStorm "Missing required 'title'" = salah baca IDE, aman diabaikan. Hati-hati typo `assert` vs `asset` |
| V.3 | Middleware `HandleInertiaRequests` + daftar di `bootstrap/app.php` | ✅ | `inertia:middleware` + `$middleware->web(append: HandleInertiaRequests::class)`. Dicek lewat tinker (bukan `route:list`, yang hanya menampilkan nama grup). Pint PASS |
| V.4 | Pasang `vue`, `@vitejs/plugin-vue`, `@inertiajs/vue3`; atur `vite.config.js` | ✅ (plugin `vue()` dipasang di T.2) | vue 3.5.47, @vitejs/plugin-vue 6.1.1, @inertiajs/vue3 3.11.0. **Pola npm berbeda dengan Composer:** `package-lock.json` ditulis di Windows (npm 11), container memakai `npm ci` (tidak mengubah lock). Alasannya: npm 10 di container menghapus field `libc` dan mengganti `name` jadi `html`. Jika lock sudah rusak: `git restore package-lock.json` lalu `npm install` di Windows. Package terpasang ✅; sisa: `vite.config.js` |
| **T** | **Konversi ke TypeScript (didahulukan, sudah diuji coba di scratchpad: type-check lolos, `vite build` berhasil)** | | |
| T.1 | Pasang `typescript` `vue-tsc` `@vue/tsconfig` `@tsconfig/node22` `@types/node@22` `@types/alpinejs` (Windows), lalu `npm ci` di container | ✅ | typescript 6.0.3, vue-tsc 3.3.14, @vue/tsconfig 0.9.1, @tsconfig/node22 22.0.7, @types/node 22.20.7, @types/alpinejs 3.17.0. libc 19, container sama dengan lock |
| T.2 | `tsconfig.json` + `tsconfig.node.json`; `vite.config.js` → `vite.config.ts` (+ plugin `vue()`); script `type-check`; `Dockerfile.prod` `COPY vite.config.ts` | ✅ | Git mengenali sebagai rename (`R`), hanya 2 baris berubah. Pelajaran: (1) PhpStorm *Reformat on paste* & Ctrl+Alt+L mengubah indentasi → git tidak mengenali rename; matikan *Settings → Editor → General → Smart Keys → Reformat on paste*. (2) Setelah mengubah `vite.config.ts`, **selalu** `docker compose restart jars-app`: restart otomatis Vite kehilangan `host: 0.0.0.0` sehingga localhost:5173 tidak bisa diakses dari Windows |
| T.3 | `tsconfig.app.json`; `bootstrap.js`/`app.js` → `.ts`; `global.d.ts` (tipe `window.Alpine`, `window.axios`; `window.pdfjsLib` ditambah di T.4); `@vite` di `layouts/app.blade.php` | ✅ (dibuat Claude, perlu dibaca) | `tsconfig.app.json` (+ alias `@/*` → `resources/js/*`, alias yang sama sudah disediakan laravel-vite-plugin), `resources/js/types/global.d.ts` |
| T.4 | `pdfjs.js` → `pdfjs.ts`; ubah 8 referensi di Blade (`@vite` / `Vite::asset`) | ✅ (dibuat Claude) | Diuji di /sk/create: `window.pdfjsLib` ada |
| T.5 | `pagination-mixin.js`: tidak ditemukan pemakaiannya, putuskan hapus atau ubah | ✅ | Dihapus (tidak dipakai, tidak ada di input Vite) |
| V.5 | Entry `resources/js/inertia.ts` (`createInertiaApp`) + ubah `@vite` di `app.blade.php` ke `inertia.ts` | ✅ (dibuat Claude) | Halaman dicari dengan `import.meta.glob('./pages/**/*.vue')`; layout bawaan `layouts/AppLayout.vue`. Tipe shared props (`auth.user`, `flash`) di `types/inertia.d.ts`, diisi `HandleInertiaRequests::share()`. `vite.config.ts`: `transformAssetUrls` agar `/assets/...` tidak di-import |
| V.6 | Halaman Vue pertama: route latihan → controller → `Inertia::render` (sekaligus materi 1.2) | ✅ (dibuat Claude) | `GET /vue` (super admin, `can:viewMonitoring`) → `pages/Welcome.vue`. Materi 1.2 bisa dipelajari dari route ini |
| V.7 | Dasar Vue + TS: `defineProps<...>()`, `ref`, event, `v-if`/`v-for`, tipe data halaman | ⬜ | |
| V.8 | Layout Vue (sidebar/navbar) dan link antara halaman Blade ↔ Inertia | ⬜ | |
| V.9 | Migrasi halaman nyata pertama (sederhana, hanya baca data) | ⬜ | |
| V.10 | Build produksi: `npm run build`, cek `Dockerfile.prod` | ⬜ | |

### Komponen global Vue (inspeksi + dibuat Claude 2026-12-05)

Tanpa barrel file: import langsung ke file, mis. `import BaseModal from '@/components/ui/BaseModal.vue'`.
**Status: sudah dibuat** (atas permintaan pengguna, sekaligus), kecuali `BaSignatureCard`. Semua bisa dicoba di
`/vue/components` (super admin) → `resources/js/pages/ComponentGallery.vue`. `ToastContainer` + `ConfirmDialog` sudah dipasang di `AppLayout.vue`.
Catatan: `usePageState` diganti `composables/useListFilters.ts` (filter + halaman disimpan di URL, cara Inertia).
`BaSignatureCard` ditunda: bergantung pada `ba-signature-modal` (706 baris) + `BaSignatureService`, dipindah bersama halaman SK/SR.

| Prioritas | Komponen / fungsi | Lokasi rencana | Bukti duplikasi di Blade |
|---|---|---|---|
| 1 | `useToast` + `ToastContainer.vue` | `composables/`, `components/ui/` | `showToast` 362× di 33 file (`layouts/app.blade.php:725`) |
| 1 | `StatusBadge.vue` + `utils/status.ts` (label & warna status) | `components/ui/`, `utils/` | badge 132× di 34 file; `getStatusClass` di 6 file |
| 1 | `BaseModal.vue` + `ConfirmDialog.vue` (`useConfirm`) | `components/ui/`, `composables/` | overlay modal 51× di 34 file; `confirm()` 56× di 32 file |
| 1 | `PageHeader.vue` | `components/ui/` | `<x-page-header>` dipakai 16 file |
| 2 | `DataTable.vue` + `Pagination.vue` | `components/ui/` | `<table>` 45 file; `goToPage/nextPage` 12 file; `<x-pagination>` 6 file |
| 2 | `usePageState` (simpan filter/halaman saat kembali) | `composables/` | `savePageState/restorePageState` 12 file index |
| 2 | `SearchInput.vue`, `FilterSelect.vue`, `EmptyState.vue`, `LoadingSpinner.vue` | `components/ui/` | 16 / 20 / 22 / 32 file |
| 2 | `utils/format.ts` (`formatDate`, `formatFileSize`) | `utils/` | 8 file / 6 file |
| 3 | `PhotoViewer.vue` (`useZoom`: zoomIn/zoomOut/reset) | `components/photo/` | 13 file (approvals, show SK/SR/Gas In, lowering) |
| 3 | `PhotoUploadField.vue` (pilih file, drag-drop, thumbnail PDF) | `components/photo/` | `onPick`/`generatePdfThumbnail` di create/edit SK, SR, Gas In |
| 3 | `GeoCamera.vue`, `ExistingPhoto.vue`, `BaSignatureCard.vue` | `components/photo/`, `components/ba/` | `<x-geo-camera>` 9, `<x-existing-photo>` 3, `<x-ba-signature-card>` 4 file |
| 3 | `ApprovalActions.vue` (approve/reject + alasan) | `components/approval/` | `confirmApprove/openRejectModal` di 4 file evidence |
| — | Tidak perlu: `fetch` + header `X-CSRF-TOKEN` manual (132×) | — | diganti `router`/`useForm` Inertia |
| — | Bukan global (khusus satu fitur): `maps-view`, `jalur-maps-view`, `isometric-editor` | `components/<fitur>/` | masing-masing dipakai 1–4 halaman |
| — | Sisa Breeze tidak dipakai (0×): `primary/secondary/danger-button`, `text-input`, `input-label`, `input-error`, `modal`, `dropdown*`, `nav-link`, `responsive-nav-link`, `auth-session-status`, `action-message`, `application-logo`, `approval-status`, `progress-chart`, `progress-tracker`, `reference-id-validator` | — | kandidat dihapus (terpisah) |

### Struktur DDD frontend + migrasi Blade → Vue per domain (dimulai 2026-12-05)

```
resources/js/
├─ inertia.ts                  Inertia::render('<domain>/<Page>') → domains/<domain>/pages/<Page>.vue
├─ shared/                     "shared kernel": dipakai banyak domain
│  ├─ components/ui|photo|form|pdf|signature|broadcast/
│  │                            komponen global (BaseModal, DataTable, FormField, PdfPagesViewer, SignaturePad, ...)
│  ├─ composables/             useToast, useConfirm, useListFilters, useDropdown, ...
│  ├─ layouts/                 AppLayout.vue + layouts/components (sidebar, header)
│  ├─ types/  utils/           utils/api.ts = panggil endpoint JSON tanpa try/catch berulang
└─ domains/<domain>/
   ├─ pages/        halaman Inertia (tipis: merangkai komponen)
   ├─ components/   komponen khusus domain
   ├─ composables/  logika/aksi domain (mis. useNotificationActions)
   ├─ services/     panggilan endpoint JSON domain (mis. notificationApi)
   └─ types/        tipe data domain
```
Aturan: tanpa barrel file; domain boleh import `shared/`, `shared/` tidak import domain; domain tidak saling import
(kecuali lewat `shared/`). Sidebar dibangun di PHP: `app/Support/Navigation/SidebarNavigation.php` (aturan role sama
dengan `layouts/sidebar.blade.php`, yang tetap dipakai halaman Blade sampai semua pindah).
Pola backend per halaman: `return view(...)` → `Inertia::render('<domain>/<Page>', [...])`; endpoint JSON lama tetap.
Test: `assertInertia(fn ($page) => $page->component('<domain>/Index', false))` (`false`: path halaman bukan default).

Status resmi untuk tim ada di [FRONTEND_MIGRATION.md](FRONTEND_MIGRATION.md) (ikut di-commit). Tabel di bawah catatan belajar; perbarui keduanya saat satu grup selesai.

| Urutan | Domain (folder Blade) | Baris Blade | Status |
|---|---|---|---|
| 0 | Layout (sidebar, header) | 1.950 | ✅ Vue (Blade tetap untuk halaman lama) |
| 1 | notifications | 413 | ✅ `domains/notifications` + `NotificationPageTest` |
| 2 | projects, tasks, profile, modules | ~2.400 | ✅ `domains/{projects,tasks,profile,modules}` + tes Project/Task/ModuleSelector/Profile |
| 3 | admin, documents, imports | ~7.800 | ✅ `domains/admin` (Users, Settings, Broadcasts, SyncSheets) + `domains/imports` (SimpleImport, Evidence, CustomerBulk). `documents/*` tetap Blade (template PDF dompdf) |
| 4 | customers | 4.954 | ✅ `domains/customers` (Index, Show, Form untuk create+edit). Kartu & modal tanda tangan BA jadi komponen bersama `shared/components/ba-signature` (modal dipasang sekali di AppLayout). `maps-view` (2.770) pindah ke Grup 6 bersama dashboard |
| 5 | sk, sr, gas-in (+ BaSignatureCard/modal) | ~11.100 | ⬜ |
| 6 | hse, reports, pilot-comparison, dashboard | ~8.400 | ⬜ |
| 7 | approvals (tracer, cgp) | 14.511 | ⬜ |
| 8 | jalur (+ jalur-maps-view, isometric-editor) | 14.075 | ⬜ |
| 9 | auth (login, guest layout) | 2.068 | ⬜ terakhir: halaman tanpa AppLayout |

### Fase R — Realtime dengan Laravel Reverb (dimulai 2026-12-05, diketik pengguna)

Alur: `CalonPelanggan` created/updated/deleted → event `App\Events\CustomersChanged` (`ShouldBroadcast`,
`ShouldDispatchAfterCommit`, nama `customers.changed`) → Reverb → channel private `customers` →
`useRealtimeRefresh()` di halaman Vue memanggil `router.reload({ only: [...] })` (debounce 1 detik).

| # | Topik | Status | Catatan |
|---|---|---|---|
| R.1 | `install:broadcasting --reverb` | ✅ | Echo dari installer dipindah dari `app.ts` (Blade/Alpine) ke `inertia.ts` (Vue), dengan pengaman `if (VITE_REVERB_APP_KEY)`. `@laravel/echo-vue` *lazy*: koneksi baru dibuka saat ada `useEcho` |
| R.2 | Reverb lokal: port `8080:8080` di `docker-compose.yml`, `reverb:start --debug` di terminal terpisah | ✅ | Tidak menyala otomatis. `Address already in use` = sudah jalan; matikan dengan `sh -c "kill PID"` (image tidak punya `kill`/`ps`) |
| R.3 | Event + izin channel (`routes/channels.php`: role sama dengan route `customers.index`, user aktif) | ✅ | Event berisi `reffId` + `action` saja; data diambil ulang lewat endpoint biasa (filter proyek tetap di server) |
| R.4 | Model event di `CalonPelanggan::booted()` | ✅ | Pakai `created`/`updated`/`deleted`, bukan `saved` (`wasRecentlyCreated` tetap `true` → event ganda; ditemukan oleh test) |
| R.5 | `phpunit.xml`: `BROADCAST_CONNECTION=null` | ✅ | Test tidak bergantung pada Reverb |
| R.6 | `useRealtimeRefresh` + halaman `customers/Index` | ✅ | Nama event di klien diawali titik: `.customers.changed`. Diuji 2 jendela browser |
| R.7 | Feature test | ⏭️ dilewati | Draft lulus (3 test) ada di scratchpad sesi; perlu ditulis ulang bila dibutuhkan |
| R.8 | Produksi: `Dockerfile.prod` ARG `VITE_REVERB_*`, `build-args` di `deploy.yml`, service `reverb` (127.0.0.1:8092), `.env.example`; GitHub Variables, `.env` server (`REVERB_HOST=reverb`), nginx `location /app/` | ✅ | `curl /app/test` = 502 sebelum deploy (wajar). Port host 8080 dipakai proyek jargas |
| R.9 | Merge/deploy, lalu `BROADCAST_CONNECTION=reverb` + recreate container di server | ✅ | PR #21 di-deploy; wss 101 + uji 2 browser di produksi berhasil (2026-12-06) |
| R.10 | jars-mobile: otorisasi channel dengan token Sanctum + klien WebSocket sendiri | ✅ | aergas (PR #22): `POST /api/v1/broadcasting/auth` (grup `auth:sanctum`, `Illuminate\Broadcasting\BroadcastController`; web tetap `/broadcasting/auth`). jars-mobile: `src/lib/realtime.ts` (protokol Pusher v7 di atas `WebSocket` bawaan RN, tanpa package: `pusher-js` RN deprecated, SDK resmi Pusher RN native & belum New Architecture), `src/lib/use-realtime-refresh.ts`, dipakai di `customer-list.tsx`. Event di kabel tanpa titik: `customers.changed`. EAS env `preview`: `EXPO_PUBLIC_REVERB_APP_KEY` = key produksi. APK preview (build `59650a3b`, v1.0.0) terpasang di HP; uji produksi berhasil |

Rilis mobile: kode di `src/` → `eas update --channel preview --environment preview` (dipakai setelah app dibuka ulang, tanpa notifikasi). Package native / izin baru / naik `version` → `eas build` + pasang APK baru. Backend selalu di-deploy lebih dulu, dan perubahan API jangan merusak versi app lama.

Pelajaran alat: PhpStorm *Reformat code / Optimize imports on save* mengubah seluruh file (matikan di
*Tools → Actions on Save*). Pint selalu dengan nama file atau `--dirty`; tanpa argumen merapikan seluruh
proyek (231 file sempat berubah, dikembalikan dengan `git restore --pathspec-from-file`). Lock npm jangan
dibuat ulang di container (npm 10 membuang biner OS lain); `npm install --package-lock-only` di Windows.
Expo: kalau muncul `Cannot connect to Expo CLI`, hot reload tidak sampai ke emulator dan state aplikasi
bisa basi; muat ulang penuh (`r`) sebelum mencurigai kode. PhpStorm *Reformat code* boleh tetap aktif,
asal cakupannya *Changed lines*.

## Fase 2 — Memahami mobile jars-mobile (Expo / React Native)

| # | Topik | Status | Catatan |
|---|---|---|---|
| 2.1 | Dasar TypeScript & React yang dipakai di proyek | ⬜ | |
| 2.2 | Menjalankan aplikasi (`npx expo start`), struktur `src/` | ⬜ | |
| 2.3 | Expo Router: file di `src/app` = layar, `_layout.tsx` = navigator | ⬜ | |
| 2.4 | Memanggil API dan menyimpan token: `src/lib/api.ts`, `src/lib/auth.tsx` | ⬜ | |
| 2.5 | Antrean offline: `src/lib/offline-queue.ts` | ⬜ | |
| 2.6 | Layar kecil pertama yang memakai endpoint dari Fase 1, diketik sendiri | ⬜ | |

## Fase 3 — Fitur ujung ke ujung

Satu fitur dikerjakan dari API (aergas) sampai layar (jars-mobile).
Kandidat dari roadmap `jars-mobile/PROJECT_DIRECTION.md` bagian 16: daftar data, form input SK/SR/Gas In.

### 3.1 Form SK dummy + kamera ber-stamp (jars-mobile, branch `feat/sk-form-camera`, dimulai 2026-12-08) — ✅ selesai

**Dicek 2026-12-10: selesai.** Alur input SK/SR/Gas In sampai kirim ke server masuk master lewat PR #14 dan #15 (`src/app/create/[module].tsx` → `material/[module]` → `photos/[module]`, kirim lewat `sendOrQueue`). Rilis: EAS Build (APK) sukses 2026-12-09, EAS Update sukses 2026-12-10, versi app 1.2.0. Sisa dibereskan 2026-12-10 (mode kerja, branch `chore/remove-unused-sk-form`, belum di-commit): folder `src/domains/sk` (kode mati, termasuk typo `galvanish`) dihapus; date-time-picker memakai `onValueChange` + `onDismiss` (bukan `onChange` yang deprecated). `onDismiss` harus referensi stabil (`useCallback`): di Android picker membuka ulang dialog setiap `onDismiss` berubah.

WIP di-commit (`44f4a3c`) dan di-push ke `origin/feat/sk-form-camera` (tanpa PR, tanpa build). Form belum mengirim ke server (dummy: hasil ditampilkan dengan `notify`).
Saat dijalankan: Expo Go di emulator/HP (tidak perlu dev build).

| # | Langkah | Status | Catatan |
|---|---|---|---|
| 1 | `src/domains/sk/type.ts` (`SkFormValues`) | ✅ | Nama field = backend (`SkDataController@store`, `SkData::getMaterialValidationRules`). **Typo `qty_elbow_1_2_galvanish` → `galvanis` belum diperbaiki** (juga di `sk-form.tsx`) |
| 2 | Layar `src/app/sk/create.tsx` + `Stack.Screen` di `_layout.tsx` + kartu modul SK di `(app)/index.tsx` → `/sk/create` | ✅ | Form: Reff ID + tombol Cari (dummy), data pelanggan dummy (`Row`), tanggal instalasi, keterangan (`notes`) |
| 3 | `FormDateField`: `flex-1`, `size="sm"`, `px-3`; `FormTextField`: `multiline` → `h-24` + `textAlignVertical="top"` | ✅ | Peringatan deprecated `onChange` (datetimepicker 9.2.1) **belum** diperbaiki: ubah di `components/ui/date-time-picker/index.tsx` (`DateTimePickerNativeWrapper`): `onValueChange={handleChange}` + `onDismiss={() => setIsOpen(false)}` |
| 4 | `src/lib/stamp/use-live-clock.ts`, `src/components/camera/photo-stamp.tsx` | ✅ | Nama petugas dari `useAuth()` (`full_name || name`) |
| 5 | `src/components/camera/stamp-camera.tsx`: izin, `CameraView`, tombol Foto + Ulangi (sebelahan) + Lanjutkan, pinch zoom (`usePinchGesture`, RNGH v3, `runOnJS: true`, `GestureHandlerRootView style={{flex: 1}}`) | ✅ | Dibuka sebagai `Modal` dari tombol Lanjutkan di form. Tap-to-focus: tidak ada di expo-camera 58 (Android autofocus kontinu) |
| 6 | Kamera bisa dimiringkan (ikut posisi HP) + bingkai foto utuh | ✅ | `unlockAsync()` **tidak** memutar layar di Expo Go (Android) → pakai `lockPlatformAsync({screenOrientationConstantAndroid: 10})` (`FULL_SENSOR`, abaikan tombol rotasi otomatis); cleanup `lockAsync(PORTRAIT_UP)`; `void` untuk Promise yang sengaja tidak ditunggu. `Modal statusBarTranslucent navigationBarTranslucent` (tanpa celah bilah sistem) + `useSafeAreaInsets` untuk padding tombol. Landscape (`useWindowDimensions`, `width > height`): `flex-row`, tombol kolom kanan `w-60`. Bingkai `aspectRatio` 4:3/3:4 di tengah + `CameraView ratio="4:3"` (preview tidak terpotong); setelah memotret bingkai ikut `photo.width / photo.height` (foto miring tetap utuh saat HP ditegakkan). Overlay stamp: `bg-black/60` **tidak tampil di native** (Tailwind v4 `color-mix`) → `style={{backgroundColor: 'rgba(0, 0, 0, 0.6)'}}`. Log `[camera] orientation lock` sementara, hapus sebelum commit |
| 7 | Stamp ditanam ke file: `captureRef` (`react-native-view-shot` 6.1.1) pada bingkai `View ref={frame} collapsable={false}` | ✅ | `confirm()`: `captureRef(frame, {format: 'jpg', quality: 0.8})` → uri baru; `try/catch/finally` + state `saving` (tombol 'Menyimpan...'). Tipe ref: `useRef<ComponentRef<typeof View>>` (bukan `useRef<View>`: di RN ini `View` fungsi komponen → TS2345/TS2322). Prop `stamp?: boolean` (default `true`): `false` = tanpa stamp, pakai file asli resolusi penuh (untuk isometrik). Logo JARS di kanan atas stamp (`require('@/assets/images/jars-logo.png')`, Fragment `<>`). Hasil rekam = resolusi bingkai di layar (±1080 px) |
| 8 | Halaman foto reusable `src/app/photos/[module].tsx` (`/photos/sk`) + config `src/domains/photos/slots.ts` (key = `slot_type` aergas, `stamp?`, `pdf?`) | ✅ | Form SK → `router.push({pathname: '/photos/[module]', params: {module: 'sk', reff}})` (`handleSubmit(fn)()`). Kartu per slot: **Kamera** (`StampCamera` dalam Modal, `{cameraSlot && …}`) dan **Upload** (galeri `pickPhoto`; slot `pdf: true` = `expo-document-picker` ~58.0.5, gambar atau PDF). State `Record<string, SlotFile>` (`{uri, pdfName?}`); tampil thumbnail / ikon PDF. PDF hanya isometrik (ikut `accept` web). Hati-hati: `photos[key]?.x` wajib `?.` (tanpa `noUncheckedIndexedAccess`, tsc tidak menangkap). Typed routes: `npx expo start` harus jalan agar `.expo/types/router.d.ts` memuat route baru. Hanya SK; SR/Gas In tinggal tambah config |
| 9 | Rilis | ✅ | Modul native baru (view-shot, screen-orientation): setelah merge, `eas-update.yml` melewati update (*Native code changed*) → jalankan workflow **EAS Build (APK)**. Dev build & APK preview satu package (`com.jargas.jarsbyjargas`): jangan pasang dev build di HP lapangan |

### 3.2 Halaman input material (jars-mobile, branch `feat/material-form`, dimulai 2026-12-09)

Keputusan: HP **tidak menggambar** isometrik. Petugas mengisi qty material; gambar + PDF isometrik dibuat server dari qty itu.
Alur: `sk/create` → **`material/[module]`** → `photos/[module]` (material dulu karena `isometrik_scan` butuh PDF bertanda tangan yang dibuat dari qty).

| # | Langkah | Status | Catatan |
|---|---|---|---|
| 1 | Halaman kosong `src/app/material/[module].tsx` (`useLocalSearchParams` `module`, `reff`, `name`; judul lewat `Stack.Screen`) | ✅ | `Stack.Screen` di dalam halaman hanya mengatur header dan **tidak menggambar children** → harus tag tunggal `/>`, isi halaman di sebelahnya |
| 2 | Daftarkan `material/[module]` di root `_layout.tsx` (dalam `Stack.Protected guard={!!user}`) | ✅ | Restart Metro agar typed routes kenal path baru |
| 3 | Tombol Lanjutkan di `sk/create.tsx` → `/material/[module]` | ✅ | `name` belum dikirim (data pelanggan masih dummy) |
| 4 | Config item material `src/domains/material/items.ts` (pola sama dengan `domains/photos/slots.ts`) | ✅ | Bersarang `groups → items` (urutan file = urutan layar). 12 key cocok dengan `SkData::$fillable`. Pengguna memilih `interface` (sisa proyek pakai `type`; pengecekan sama). Baris item dibuat dari Excel: `="{key: '"&A10&"', label: '"&C10&"', unit: '"&D10&"'},"` (rumus per baris, hindari `CHAR(10)` karena copy Excel menggandakan `"`) |
| 5 | Tampilkan grup + item dari config di `material/[module].tsx` | ✅ | Dikerjakan Claude (mode kerja). `config.groups.map` → judul + `Card`; `key` React = `group.title` / `item.key` |
| 6 | Input per baris: `src/domains/material/components/material-field.tsx` (`Controller`; `pcs` = stepper − / + min 0, `m` = `decimal-pad`, koma → titik, wajib + `isDecimal`). `defaultMaterialValues()` di `items.ts` (pcs `'0'`, m `''`). Lanjutkan → `/photos/[module]` | ✅ | Dikerjakan Claude (mode kerja). Nilai **belum dikirim** ke server. `onPress={() => next()}` (bukan `onPress={next}`): `handleSubmit` menerima event web, tipe event RN beda → TS2322. Crash `TypeError: undefined is not a function` (`path.split`) di `TextInput`: class `text-right`/`text-center`/`text-left` di `InputField` memicu bug `react-native-css` (`nativeStyleMapping: {textAlign: true}`). Obat: prop `textAlign="right"`, bukan class. Revisi: stepper dihapus, **semua item pakai input** (`pcs` = `number-pad` + angka bulat, `m` = `decimal-pad`), semua wajib. Angka terpotong setengah karena `h-9` + Android → hapus `h-9`, tambah `textAlignVertical="bottom"` (sama dengan `FormTextField`) |
| 6b | Halaman create reusable SK / SR / Gas In | ✅ | Claude (mode kerja, 2026-12-10). `src/domains/modules/config.ts` (`INPUT_MODULES`: key = slug API `sk`/`sr`/`gas-in`, `dateField`, `dateLabel`, `hasMaterial`; `inputModuleOf('gas_in')` → `'gas-in'`). `src/app/create/[module].tsx` menggantikan `sk/create.tsx` (dihapus); field tanggal di form bernama `tanggal`, nama kolom aslinya dari `dateField` saat POST. Gas In tanpa material → langsung `/photos/gas-in`. Material SR (16 field wajib `SrData`, field teks opsional belum) + slot foto SR & Gas In (dari `config/aergas_photos.php`). Beranda: kartu SK/SR/Gas In → `/create/[module]`. Params `tanggal`, `notes` diteruskan sampai halaman foto |
| 7 | Kirim material ke server (endpoint aergas) | ✅ | Rencana: `createModuleRequest(module, header, materials)` shared di `src/domains/material/api.ts` → `NewQueueItem` → `sendOrQueue`. `POST /sk` menerima data SK + material dalam satu request |
| 8 | Pencarian pelanggan shared (domain `customers`) | ✅ | Dikerjakan Claude (mode kerja, 2026-12-10). Tipe `CustomerLookup`; `lookupCustomer()` di `api.ts` (axios ke `validate-reff`, atau `lookupCustomerDummy` bila `USE_DUMMY`); `dummy.ts` (1 data `00001234`, `setTimeout` 500 ms, `ApiError` 404); `components/customer-lookup-card.tsx` (input + Cari sebaris, `useWatch` membaca Reff ID, state `customer` dipegang halaman). `sk/create`: Lanjutkan ditolak bila belum Cari / Reff ID diubah setelah Cari; kirim `reff`, `name`, `tanggal_instalasi`, `notes` ke `/material/sk`. Backend: `validateReff` ditambah `kecamatan` + `provinsi` (aergas branch **`feat/api-mobile`**, dikerjakan Claude mode kerja, belum di-commit) |
| 9 | Data Offline pelanggan (menu Management → `/offline`) | ✅ | Dikerjakan Claude (mode kerja, 2026-12-10). `src/domains/offline-customers/storage.ts`: simpan di `expo-secure-store` (terenkripsi), 1 kunci indeks (metadata semua akun) + 1 kunci per data. Aturan: 5 data **per akun**, tidak terhapus saat logout, terhapus 3 hari setelah disimpan (dibuang saat dibaca, termasuk milik akun lain), hanya terlihat oleh akun penyimpan dan bila `project_id` masih proyek akun itu (super admin semua proyek). `lookupCustomer()`: bila `ApiError` status 0 (tanpa koneksi) → cari di HP, hasil diberi `offline_saved_at` (tanda kuning di kartu); jawaban server 404/403 tidak diganti. `components/copy-button.tsx` (`expo-clipboard`, `setStringAsync`) untuk salin Reff ID. Menu hanya untuk role `validate-reff`. Backend: `validateReff` ditambah `project_id` (branch `feat/api-mobile`). Uji scope proyek: akun terbatas tidak melihat pelanggan proyek lain di `/customers`, `validate-reff`, `/sk|sr|gas-in` + `by-reff`; super admin melihat semua |
| 10 | Daftar SK / SR / Gas In live (sidebar → `/page/[key]`) | ✅ | Dikerjakan Claude (mode kerja, 2026-12-10). Backend: `GET /api/v1/{sk|sr|gas-in}/list` (`Api\ModuleController@index`, ringan, paginasi 20, `search` Reff ID/nama, `status` draft|review|rejected|completed → `module_status`, foto terisi/total dari `aergas_photos`). Event `ModuleDataChanged` (`module.changed`) dari hook `created/updated/deleted` di `BaseModuleModel` lewat `Realtime::send()`; hanya sinyal, data diambil ulang lewat API sehingga scope proyek tetap berlaku. Channel `private-sk-data|sr-data|gas-in-data` (role modul, tracer, admin, super_admin). Mobile: `src/domains/modules/` (`types.ts` `MODULE_LISTS`, `api.ts`, `queries.ts` `useInfiniteQuery`, `components/module-list.tsx` cari + filter + `useRealtimeRefresh`, `module-card.tsx` badge status + copy Reff ID + foto x/y). Menu modul juga untuk `tracer`. Uji (rollback): akun terbatas hanya melihat proyeknya, super admin semua; channel auth sesuai role |

Catatan error emulator: `Cannot read property 'EventEmitter' of undefined` / `React Native Runtime is shutting down` muncul saat Expo Go me-reload ketika Metro sedang restart. Bukan bug kode (stack trace tanpa file `src/`). Obat: tutup paksa Expo Go, buka lagi. `npx expo lint` tanpa argumen gagal (folder `components` di-ignore) → pakai `npx expo lint src`.

## Parkir (topik di luar jalur, dibahas nanti)

- **Refactor backend Repository → Service → Controller** (+ Form Request, Resource, `ApiResponse`): rencana lengkap di [BACKEND_MIGRATION.md](BACKEND_MIGRATION.md). **Fase 0 (fondasi) selesai** (PR #29). **Fase 1 (pilot Broadcast)** diterapkan Claude di branch `feat/broadcast-layers` (160 test lolos), sudah di-commit (PR #30). **Fase 2 (Auth API + Projects)** diterapkan Claude di branch `feat/auth-projects-layers` (ditumpuk di atas PR #30, 164 test lolos), plus mobile `feat/login-response-data`; menunggu review + commit pengguna. Login sekarang mengembalikan `token`/`user` di dalam `data`, jadi deploy backend harus bersamaan dengan `eas update` mobile. `app/Repository/Domain/SkDataRepository.php` (belum dipakai) dipindah ke `app/Repositories` saat Fase 4.
-

## Glosarium

| Istilah | Arti singkat |
|---|---|
| Framework | Kerangka kode siap pakai; kita tinggal mengisi bagian khusus aplikasi kita (Laravel, Expo) |
| MVC | Model (data) – View (tampilan) – Controller (pengatur alur) |
| Route | Aturan "alamat URL ini ditangani oleh fungsi ini" |
| Controller | Kelas berisi fungsi yang menerima request dan memutuskan balasannya |
| Model | Kelas PHP yang mewakili satu tabel database |
| Migration | File PHP yang membuat/mengubah struktur tabel, tersimpan seperti riwayat |
| Blade | Template HTML Laravel (`*.blade.php`) |
| Docker / container | Program yang menjalankan aplikasi di "wadah" berisi semua yang dibutuhkan (PHP, MySQL), tanpa memasangnya di Windows |
| Port | "Nomor pintu" di komputer; `localhost:8000` = pintu 8000 di komputer sendiri |
| Volume Docker | Tempat penyimpanan milik Docker; `vendor/` dan `node_modules/` aplikasi ada di sini, bukan di Windows |
| Root template | Satu file Blade "cangkang" HTML tempat semua halaman Vue/Inertia ditampilkan |
| Middleware | Penjaga yang memeriksa request sebelum sampai ke controller (mis. sudah login? punya role?) |
| WebSocket | Koneksi yang tetap terbuka sehingga server bisa mengirim pesan ke browser kapan saja (status 101 saat dibuka) |
| Protokol Pusher | Aturan format pesan di atas WebSocket (`pusher:subscribe`, `pusher:ping`, dst.) yang dipakai Reverb |
| `socket_id` | Nomor unik koneksi dari Reverb; dikirim ke route auth untuk ditandatangani |
| Closure | Fungsi yang "mengingat" variabel di sekitarnya (mis. `socket`, `stopped` di `listenPrivate`) |
| Laravel Reverb | Server WebSocket resmi Laravel, proses terpisah (`php artisan reverb:start`) |
| Broadcast event | Event Laravel (`ShouldBroadcast`) yang diteruskan ke Reverb lalu ke klien yang mendengarkan |
| Channel private | Saluran yang hanya boleh didengarkan user yang lolos aturan di `routes/channels.php` (`/broadcasting/auth`) |
| Laravel Echo | Library klien (web/HP) untuk mendengarkan channel; `@laravel/echo-vue` menyediakan `useEcho` |
| Debounce | Menunda aksi sampai tidak ada pemicu baru selama X ms, agar banyak pemicu beruntun jadi satu aksi |
| Build argument (`ARG`) | Nilai yang dikirim saat `docker build`; dipakai Vite untuk menanam `VITE_*` ke JS |
| Symlink | Jalan pintas ke file lain (mis. `sites-enabled` → `sites-available`); `grep -r` tidak mengikutinya, `grep -R` iya |
| Repository | Kelas berisi query database untuk satu model (filter, eager load, pagination), supaya controller tidak menulis query |
| Service | Kelas berisi aturan bisnis (transaksi, notifikasi); tidak tahu soal HTTP request/response |
| Form Request | Kelas validasi + izin untuk satu aksi; controller cukup memakai `$request->validated()` |
| API Resource | Kelas yang menentukan bentuk data keluar (JSON / props Inertia) dari sebuah model |
| Exception handler | Satu tempat yang mengubah error (validasi, 404, 500, dll.) menjadi respons, pengganti `try/catch` di setiap method |
| Hook (React) | Fungsi berawalan `use` yang memakai fitur React (`useState`, `useEffect`); harus dipanggil sebelum `return` lebih awal |
| Cleanup `useEffect` | Fungsi yang dikembalikan efek; dijalankan saat komponen hilang (mis. `clearInterval`, kunci orientasi lagi) |
| `useRef` | Wadah nilai yang bertahan antar render tanpa memicu render ulang (pegangan ke kamera, nilai zoom terbaru) |
| Modal | Lapisan layar penuh di atas layar yang sedang tampil; tombol *back* Android memanggil `onRequestClose` |
| `flex-1` | Ambil sisa ruang di dalam induk; induk yang tingginya 0 membuat anaknya juga 0 |
| Gesture (pinch) | Deteksi gerakan dua jari; `event.scale` = rasio jarak jari terhadap awal |
| `captureRef` | Merekam sebuah `View` (beserta isinya) menjadi file gambar |

## Pertanyaan terbuka

-

## Log sesi

| Tanggal | Yang dipelajari |
|---|---|
| 2026-12-05 | Membuat aturan belajar dan roadmap |
| 2026-12-05 | 1.1 selesai: peta folder (MVC), menjalankan aergas di Docker |
| 2026-12-05 | Roadmap diubah: migrasi Vue + Inertia jadi prioritas |
| 2026-12-05 | V.1–V.3 selesai; V.4 package Vue terpasang. Diputuskan: kode Vue baru pakai TypeScript, JS lama diubah bertahap |
| 2026-12-05 | Pelajaran dilewati: Claude membuat fondasi TS + Inertia/Vue (T.3–T.5, V.5–V.6). type-check, build, 108 test lolos |
| 2026-12-05 | Pelajaran dilewati: Claude membuat komponen global Vue (`components/ui`, `photo`, `approval`, `composables/`, `utils/`) + galeri `/vue/components` |
| 2026-12-05 | Struktur DDD (`shared/` + `domains/`), AppLayout Vue lengkap (sidebar dari PHP), domain notifications dimigrasi. 111 test lolos |
| 2026-12-05 | Grup 2 (projects, tasks, profile, modules) ke Vue. Komponen form global, PdfPagesViewer, SignaturePad, popup broadcast di layout Vue. Tes lama yang cek HTML diganti `assertInertia`. 119 test lolos |
| 2026-12-05 | Grup 3 (admin + imports) ke Vue. `admin/users` jadi halaman Inertia (data dari server, aksi lewat JSON lama). `sk-berita-acara.blade.php` dihapus (route-nya hanya redirect). 126 test lolos. **Lanjut berikutnya: Grup 4 (customers)**, satu domain per sesi karena limit pemakaian |
| 2026-12-05 | Grup 4 (customers) ke Vue. Satu `Form.vue` untuk tambah & edit (Inertia `useForm`; `update` tidak lagi membalas JSON ke request Inertia). Detail memakai `BaSignatureCard` + `useBaSignature()` (pengganti `window.requireBaSignatureAndRun`). Blade kartu/modal TTD masih dipakai halaman detail SK/SR/Gas In sampai Grup 5. 131 test lolos. **Lanjut berikutnya: Grup 5 (sk, sr, gas-in)** |
| 2026-12-06 | Fase R: realtime web dengan Reverb (event CustomersChanged, channel private, useRealtimeRefresh) jalan di lokal; persiapan produksi di repo + server selesai (Variables, .env, nginx). Test fitur dilewati atas permintaan; test lama lulus. PR #21 merge + deploy, Reverb aktif di produksi, uji 2 browser berhasil. R.10: route API auth channel (token Sanctum) + klien WebSocket di jars-mobile; uji lokal emulator berhasil (event → reload otomatis). PR #22 ter-deploy; APK preview dibangun, dipasang, realtime produksi berhasil. **Lanjut: form offline** |
| 2026-12-07 | Refactor backend Fase 0 diterapkan Claude atas permintaan: `ApiResponse`, `Paginated`, `BusinessException`, exception handler di `bootstrap/app.php`, `BaseRepository`, `BaseService`, `BaseFormRequest`, `ApiController`, test kontrak format (10 test). Test dijalankan pengguna. `CLAUDE.md`/`AGENTS.md` tidak lagi dilacak git di kedua repo. Mobile: perubahan offline/cache di-commit ke `feat/offline-hardening` |
| 2026-12-07 | Fase 1 (Broadcast) diterapkan Claude atas permintaan: `BroadcastRepository`, `UserRepository`, `BroadcastService` di atas repository, `StoreBroadcastRequest` (cek tanggal di `after()`), Resource popup/admin/opsi user, `Api\V1\BroadcastController`. Respons API `seen` sekarang `data.recorded`. 160 test lolos |
| 2026-12-07 | Fase 2 (Auth API + Projects) diterapkan Claude atas permintaan: `AuthService`, `LoginRequest`, `AuthUserResource`, `Api\V1\AuthController`; `ProjectRepository`, `ProjectService`, `Store/UpdateProjectRequest`, Resource proyek, `Api\V1\ProjectController`; controller web proyek dirampingkan. Login: `token`/`user` pindah ke `data` (mobile ikut diubah). Diuji ujung ke ujung lewat Expo web: login, `/auth/me`, `/projects`, broadcast, semua 200. 164 test lolos |
| 2026-12-08/09 | Mobile, diketik pengguna: form SK dummy (route, Card data pelanggan, tanggal, keterangan), perbaikan `FormDateField`/`FormTextField`, kamera ber-stamp live (Modal, izin, tombol Foto/Ulangi/Lanjutkan, pinch zoom RNGH v3). `react-native-view-shot` diinstal. Format arahan baru: blok kode dengan penanda `// ---- kode sebelum / ketik di sini / ganti dengan / kode sesudahnya`. Orientasi kamera, bingkai 4:3, overlay stamp `rgba`, logo, opsi `stamp`, `captureRef` selesai (2026-12-09). Halaman foto reusable `photos/[module]` (kamera + upload galeri/PDF isometrik) selesai. Struktur: config fitur di `src/domains/<fitur>`, bukan `src/lib`; class pendek ditulis inline. **Lanjut: commit, kirim foto ke server** |
| 2026-12-10 | Mode kerja (Claude mengedit langsung): validasi AI foto dihapus (PR #36, mobile #16); test approval tracer/CGP per proyek; Gotenberg dipasang (PR #37) dan terverifikasi di produksi; `DocumentTemplateService` (kode mati) dihapus. Rancangan BA per SPK disepakati. Kembali ke **Mode Belajar**. Mobile: `src/domains/sk` (kode mati) dihapus, date picker pakai `onValueChange`/`onDismiss` (mobile PR #17). Diketik pengguna: halaman Vue V2 percobaan dihapus (cadangan di stash `vue-v2-backup`); fitur push notification Expo di-commit di branch `feat/push-notifications`. Pelajaran git: `git switch` gagal bila file yang diubah berbeda di branch tujuan; `git fetch origin main:main` memperbarui `main` tanpa pindah branch; di PowerShell pesan commit banyak baris dikirim lewat `@'...'@ | git commit -F -`. Commit tanpa baris `Co-Authored-By` |
