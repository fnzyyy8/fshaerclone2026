# Catatan Belajar — jars + jars-mobile

Roadmap dan progres belajar. Dibaca Claude setiap awal sesi (lihat [CLAUDE.md](CLAUDE.md)).
Status: ⬜ belum · 🟡 sedang · ✅ selesai
Dirangkum 2026-12-10: fokus ke yang akan dikerjakan. Catatan lengkap sebelumnya ada di riwayat git
(`git log -p -- LEARNING.md`).

## Posisi sekarang

- **Sedang dikerjakan (sejak 2026-12-21): alat konversi tambahan per proyek** (kompor, water heater, dll.),
  branch `feat/project-conversion-items`. Kode + test selesai (Mode Kerja). Sisa: `migrate` (container), full test,
  Pint, commit, PR, deploy + `php artisan migrate` di server.
- **Sedang dikerjakan (sejak 2026-12-21): link Drive di spreadsheet stakeholder**, branch `feat/drive-sheet-links`.
  Tab `Laporan` di `04. Excel Calon Pelanggan`: setelah kolom `Tgl CGP Approval` tiap pekerjaan (SK, SR, Gas In) disisipkan
  kolom link foto dokumentasi di Drive stakeholder itu (daftar manual `DriveSyncService::DOC_COLUMNS`, hanya gambar, tanpa
  PDF/BA/isometrik). Export Excel web tidak berubah. Kode selesai; sisa: test, Pint, commit, PR.
- **Sedang dikerjakan (sejak 2026-12-20): pengingat versi APK**, branch `feat/app-version`.
  Alur: build APK → GitHub Release `apk-preview-<versi>` → `mobile-app:sync` tiap 10 menit mengunduh APK ke
  `storage/app/public/mobile-app/JarsByJargas-v<versi>.apk`, cek SHA-256, simpan 2 APK → `GET /api/v1/app-version`.
  - Backend selesai (`MobileAppVersionService`, `SyncMobileApp`, `AppVersionController`, `MobileAppSyncTest`,
    `AppVersionApiTest`). Sisa: PR, deploy, isi `MOBILE_APP_REPO` (dan token jika repo private) di `.env` server.
  - Berikutnya di jars-mobile: dialog pengingat lewat OTA selagi versi masih 1.4.2 + isian `min_version` di
    `eas-build.yml`, baru logo Jarvis + APK 1.5.0.
- **Sedang dikerjakan (sejak 2026-12-18): halaman login Blade → Vue** (Grup 9, atas permintaan pengguna mendahului Grup 5), branch `feat/vue-login`. Sesudah itu kembali ke daftar di bawah.
- **Sedang dikerjakan: helper controller web (Inertia) di samping `ApiController`**, branch `refactor/web-controller`. Sesudah itu Fase 3.3 BA per SPK. Kode mati backend sudah dihapus (PR #40).
- Baru selesai 2026-12-15 (mode kerja): pilihan sumber isometrik SK/SR di form web: `aplikasi` (editor web, TTD digital),
  `gambar` (upload gambar), `scan` (scan/foto gambar, juga PDF). Kolom `isometric_source` di `sk_data`/`sr_data`, trait
  `App\Models\Concerns\HasIsometricSource`; hanya sumber terpilih yang wajib; gambar/scan tanpa TTD digital. `null` = data
  lama (perilaku lama). Test `tests/Feature/Modules/IsometricSourceTest.php`. Mobile: pilihan wajib di langkah 1 SK/SR
  (`src/domains/modules/isometric.ts`); "aplikasi" langsung memberi pesan "Silakan menggunakan aplikasi web" dan slot
  isometrik hilang dari Dokumentasi; API `/{sk|sr}/{id}/detail` mengirim `isometric_source`. Belum dicek di HP.
- Baru selesai 2026-12-15 (mode kerja): pratinjau BA offline di HP. Upload template membuat PDF dasar (penanda putih) +
  posisi penanda (`smalot/pdfparser`, job `BuildBaTemplateFieldsJob`, `php artisan ba-templates:build-fields`); API
  `/api/v1/ba-templates` dan `/signatures/{reff}/ba-data`; HP mengisi PDF dasar dengan `pdf-lib`; tanda tangan atas
  pratinjau dicatat `ba_signatures.signed_on_preview`. Dokumen resmi tetap dari Word. Belum diuji di HP.
- Baru selesai 2026-12-15 (mode kerja): tanda tangan BA pelanggan di mobile, juga offline. API `/api/v1/signatures`
  memakai `Web/BaSignatureController` (+ `signed_at` opsional, dipercaya ≤ 30 hari). Pad mobile mengirim SVG; server
  mengubahnya ke PNG dengan GD (`App\Support\Signature\SvgSignatureRasterizer`, hanya `viewBox` + path `M`/`L`).
  PDF BA di-cache di HP saat "Simpan offline" dan saat halaman TTD dibuka online. Test `tests/Feature/Api/BaSignatureApiTest.php`.
- Baru selesai 2026-12-15 (mode kerja): "Tugas Anda" di mobile. API `GET /api/v1/tasks`, `POST /tasks/sign`,
  `GET /tasks/{reff}/{baType}/preview` (`Api/V1/TaskController`, test `tests/Feature/Api/TaskApiTest.php`);
  mobile `src/domains/tasks` + route `/tasks` + titik merah di sidebar. Batal TTD tetap di web. Belum dicek di HP.
- Baru selesai 2026-12-11 (mode kerja): integrasi Google Drive + Sheets dihapus total (PR #41); foto Jalur/HSE/Test Package
  kini di disk `public`; foto lama yang hanya ada di Drive tidak tampil lagi. Kolom `drive_*` di DB belum di-drop.
  Test AI sekali-pakai dihapus (PR #42).
- Baru selesai 2026-12-11: komponen UI web pindah dari shadcn-vue ke Vuetify 4 (PR #43).
- Baru selesai 2026-12-10: push notification Expo, backend saja (PR #38; mobile belum mendaftarkan token);
  Laravel 13.46.0 (PR #39, 6 advisory keamanan); Gotenberg di produksi (PR #37);
  validasi AI foto dihapus (PR #36); mobile: kode mati `src/domains/sk` dihapus + date picker `onValueChange` (PR #17).
- **Pengingat (diminta pengguna):** saat ditanya "pekerjaan terakhir", ingatkan pratinjau PDF isometrik di
  `photos/[module]` (`react-native-pdf-thumbnail`, butuh dev build). Kodenya sudah masuk PR #13; pastikan sudah dicek di HP.

## Yang akan dilakukan

### Stamp pneumatic SK/SR di HP (mode kerja, 2026-12-22)

Branch `feat/pneumatic-stamp` di web dan mobile (worktree `../jars-mobile-tungku`).

| Langkah | Isi | Status |
|---|---|---|
| P1 | Kolom `tekanan_uji` (bar), `holding_time` (menit), `pneumatic_start_at` di `sk_data` + `sr_data` (trait `HasPneumaticTest`). Tidak masuk Excel | ✅ |
| P2 | Wajib di form web (`PneumaticFields.vue`); dari app hanya jika dikirim (`sometimes`), supaya build lama tidak gagal | ✅ |
| P3 | `validate-reff` + `nama_proyek`; detail API + `pneumatic_start_at` | ✅ |
| P4 | Mobile: isian di langkah 1 SK/SR; template stamp per slot (`src/domains/photos/stamps.ts`), logo PGN kiri + PGAS kanan di semua stamp; jam foto Start dikirim sebagai `pneumatic_start_at` | ✅ |
| P5 | Migrate dev, test, cek di HP, commit, PR, OTA | ⬜ |

### Alat konversi tambahan per proyek (dimulai 2026-12-21)

Tiap proyek punya daftar alat konversi sendiri (`kode` → `nama`, mis. `water_heater` → Water Heater). Jumlah tiap alat
diisi di form SK web dan (sejak 2026-12-22) di langkah material SK jars-mobile. Request tanpa `konversi` tidak mengubah nilai. Tabel di BA SK ditulis manual oleh admin; nilainya lewat penanda `{{konversi.<kode>}}`,
dicek terhadap daftar alat proyek saat template diunggah (template terikat ke SPK → proyek).

- Tabel `project_conversion_items` (`project_id`, `kode`, `nama`, `satuan`, `urutan`, `is_active`; unik `project_id`+`kode`)
  dan `sk_conversion_values` (`sk_data_id`, `project_conversion_item_id`, `jumlah`; unik pasangan keduanya).
- `kode`: huruf kecil, angka, `_`. Item yang sudah dipakai SK tidak bisa dihapus, hanya dinonaktifkan.
- Nilai terkunci setelah BA SK ditandatangani (seperti `material_lock`).
- Penanda BA memakai **kode**, bukan nama: `water_heater` → `{{konversi.water_heater}}` (daftar di detail proyek).

| # | Langkah | Status | Catatan |
|---|---|---|---|
| K1 | Branch + 2 migration | ✅ | |
| K2 | Model + relasi (`ProjectConversionItem`, `SkConversionValue`) | ✅ | |
| K3 | Kelola daftar alat di form + detail proyek | ✅ | `ProjectService::syncConversionItems`; test `tests/Feature/Projects/ProjectConversionItemTest.php` |
| K4 | Isian di form SK web, simpan, kunci setelah TTD | ✅ | `SkConversionService`; daftar alat ikut `validate-reff`; test `tests/Feature/Modules/SkConversionTest.php` |
| K5 | Penanda BA `konversi.*` | ✅ | Kosong tercetak `-` dan tidak dihitung data kosong; test di `BaTemplateTest` |
| K6 | Tampil di detail SK | ✅ | Kartu "Alat Konversi" (`MaterialCard`) |
| K7 | Kolom export Excel SK | ✅ | `ComprehensiveExportService`: kolom `SK Konversi - Nama (satuan)` di **ujung** tabel (indeks kolom lama tetap) |
| K8 | Sembunyikan isian lama "Jumlah Tungku" (web + mobile) | ✅ | Kompor dihitung lewat alat konversi (`{{konversi.kompor}}`). Kolom `sk_data.jumlah_tungku`, nilai lama, rule validasi (untuk APK lama) dan `{{sk_data.jumlah_tungku}}` tetap. Mobile: branch `feat/hide-jumlah-tungku` di worktree `../jars-mobile-tungku` (dari `origin/master`), butuh OTA |
| K9 | Full test, Pint, commit, PR | ✅ | PR #84 (web), jars-mobile PR #33 |
| K10 | Isian alat konversi di jars-mobile (diminta 2026-12-22) | ✅ | API `GET /api/v1/sk/{id}/detail` + `conversion_items`. Mobile: grup "Alat Konversi" di langkah material (`src/domains/material/conversion.ts`), kunci form `konversi__kode` → field `konversi[kode]` (form data); daftar dari `validate-reff` (SK baru) atau detail (edit); tampil di detail SK. Branch `feat/sk-conversion-mobile` di web dan mobile. Butuh OTA. Belum dicek di HP |

### Login Blade → Vue (dimulai 2026-12-18)

Tampilan semirip mungkin dan perilaku sama dengan `resources/views/auth/login.blade.php`. `POST /login` (JSON) tidak berubah;
yang pindah hanya tampilannya, ke `resources/js/domains/auth/pages/Login.vue`.

| # | Langkah | Status | Catatan |
|---|---|---|---|
| L1 | Branch + halaman `auth/*` tanpa `AppLayout` (`inertia.ts`) | ✅ | `layout: (name) => ...`; `layout: null` di halaman tidak cukup. |
| L2 | `Login.vue`: latar video, kartu, judul, footer | ✅ | Vuetify + Tailwind (permintaan pengguna 2026-12-18), tanpa `<style>`. Warna tema baru `primary-deep`, `secondary-deep`. |
| L3 | Form: username, password, ikon mata, "Remember me" | ✅ | `v-text-field`, `v-checkbox`, `v-btn` |
| L4 | `showLoginForm()` merender `auth/Login` + test | ✅ | Didahulukan sebelum L3 supaya desain terlihat. `tests/Feature/Auth/AuthenticationTest.php` |
| L5 | Detail tampilan: animasi, layar kecil, hover | ✅ | Dicocokkan dengan versi Blade |
| L6 | Sambungan ke `POST /login` + token CSRF kedaluwarsa | ✅ | `domains/auth/services/authApi.ts`, pakai `shared/utils/api.ts`; `/csrf-token` dipanggil sebelum login |
| L7 | Pesan error/sukses, loading, redirect | ✅ | Error lewat toast (`useToast` + `ToastContainer`) |
| L8 | Cek sesi aktif, fokus otomatis, Ctrl+Enter | ✅ | Cek sesi tidak perlu di Vue: server sudah mengalihkan pengguna yang login |
| L9 | Hapus Blade lama, full test, perbarui `FRONTEND_MIGRATION.md`, commit + PR | ✅ | Pint merapikan PHP. Format ulang PhpStorm di `app.css` dan `inertia.ts` dibiarkan (keputusan pengguna); matikan Actions on Save → Reformat code. Sisa Grup 9: `auth/signature-setup` |
| L10 | Logo Jarvis di sidebar Vue + Blade; tinggi kotak logo dan navbar disamakan (`h-18`) | ✅ | Penyamaan tinggi: mode kerja. Sisa: ikon tab di `layouts/app.blade.php` dan `pdf-view.blade.php` masih JARS |

### Rapikan backend: helper controller web + API (dimulai 2026-12-11)

Tujuan: controller web dan API tetap terpisah (`Web/*` dan `Api/V1/*`), tetapi memakai Service + Resource yang sama,
dan masing-masing punya base class dengan helper pendek. Opsi satu controller untuk web + API (`expectsJson()`) ditolak 2026-12-12: login, respons, dan
stabilitas `/api/v1` (APK lama) berbeda. Dikonfirmasi ulang: tambahan kerja A hanya controller tipis (Broadcast: 38 dari 527 baris);
logika yang terulang di dua controller → pindahkan ke Service. API sudah punya `Api/ApiController` (`ok`, `created`,
`paginated`, `noContent` → `ApiResponse`). Yang dibuat: `Web/WebController` untuk Inertia.

| # | Langkah | Status | Catatan |
|---|---|---|---|
| H1 | Branch `refactor/web-controller` dari `main` | ✅ | |
| H2 | `Web/WebController` + `render()` (props boleh Resource / paginator, di-resolve otomatis) | ✅ | `php artisan make:class Http/Controllers/Web/WebController` |
| H3 | Helper redirect: `success()` dan `failure()` (flash `success` / `error` yang sudah dibagikan `HandleInertiaRequests`) | ✅ | |
| H4 | Test helper | ✅ | `tests/Unit/WebControllerTest.php` (ditulis Claude), 5 test lolos |
| H5 | Pilot: `Web/BroadcastController` memakai `WebController` | ✅ | Broadcast selesai 2026-12-12. `Web/ProjectController` dipindah ke PR terpisah (lihat Antrean) |
| H6 | Test, Pint, commit, PR | ✅ | PR #44 merged 2026-12-12 |

### Rapikan backend: hapus kode mati (dimulai 2026-12-11)

Dicari dengan: nama class yang tidak dirujuk file lain (`grep -rlw`), view Blade yang tidak dipanggil
(`view('...')`, `@include`, `<x-...>`). Setiap kandidat dicek ulang satu per satu.

| # | Langkah | Status | Catatan |
|---|---|---|---|
| D1 | Branch `chore/remove-dead-code` dari `main` | ✅ | |
| D2 | Hapus class PHP mati (6 file) | ✅ | `PilotController` (kosong), `Auth/VerifyEmailController` (tanpa route), `Jobs/ProcessJalurLoweringImport` (kosong), `Repository/Domain/SkDataRepository`, `View/Components/GuestLayout` (+ `layouts/guest.blade.php`), `Models/HseData` |
| D3 | Hapus view Blade mati (23 file) | ✅ | 20 komponen sisa Breeze/lama di `resources/views/components/`, `auth/forgot-password` (0 byte), `documents/berita-acara-mgrt` (BA MGRT kini dari PDF template), `layouts/navbar` |
| D4 | Bukti: `view:cache`, `route:list`, full test, Pint | ✅ | 204 test lolos, Pint PASS 418 file. Dikerjakan Claude (mode kerja) |
| D5 | Commit + PR | ✅ | PR #40, di-merge 2026-12-11 |

### 3.3 BA per SPK (jars + jars-mobile, dimulai 2026-12-10)

**Rancangan (disepakati):** template dibuat online, dokumen dirender offline di HP.
1. Admin upload Word klien di web (Vue). Gotenberg mengubahnya **sekali** jadi `base.pdf`.
2. Admin menaruh posisi field di atas PDF (editor Vue) → `fields` JSON. Disimpan per SPK + modul + versi.
3. HP mengunduh template SPK proyeknya. Di lapangan (offline) `pdf-lib` mengisi PDF, pelanggan me-review PDF itu,
   lalu tanda tangan. PDF bertanda tangan masuk outbox + hash SHA-256; server menyimpannya apa adanya.
4. Penanda tangan bebas: cukup **nama** yang bisa diubah di lapangan (default nama pelanggan).
5. Font: Arial → Liberation Sans, Calibri → Carlito (ukuran huruf identik, lisensi bebas).

| # | Langkah | Status | Catatan |
|---|---|---|---|
| A1 | Branch `feat/ba-templates` dari `main` | 🟡 | |
| A2 | Migration `ba_templates` (`project_spk_id`, `module`, `version`, `source_docx_path`, `base_pdf_path`, `fields` JSON, `is_active`, `uploaded_by`) | ⬜ | `php artisan make:migration create_ba_templates_table`. Contoh gaya: `database/migrations/2026_12_03_000002_create_project_spks_table.php` |
| A3 | Model `BaTemplate` + relasi `ProjectSpk::baTemplates()` | ⬜ | `php artisan make:model BaTemplate` |
| A4 | Kolom `project_spk_id` di `calon_pelanggan` (default SPK terbaru proyeknya) | ⬜ | |
| A5 | Upload .docx → `GotenbergService::docxToPdf()` → simpan `base.pdf` (Repository → Service → Controller, Form Request) | ⬜ | Hanya admin/super_admin; maks 5 MB |
| A6 | Test fitur upload (Gotenberg di-fake dengan `Http::fake`) | ⬜ | Contoh: `tests/Unit/GotenbergServiceTest.php` |
| A7 | Halaman Vue: daftar template per SPK + upload + preview PDF | ⬜ | |
| A8 | Editor posisi field di Vue (klik di atas PDF → simpan `fields`) | ⬜ | |
| A9 | API mobile: unduh template aktif SPK (`base.pdf` + `fields`) | ⬜ | |
| B1 | Simpan template di HP (`expo-file-system`), perbarui bila versi baru | ⬜ | |
| B2 | Isi PDF offline dengan `pdf-lib` + font Liberation Sans / Carlito | ⬜ | |
| B3 | Layar review + tanda tangan, nama penanda tangan bisa diubah | ⬜ | |
| B4 | PDF bertanda tangan masuk outbox (`sendOrQueue`) + hash SHA-256 | ⬜ | |
| A10 | API terima PDF bertanda tangan, simpan apa adanya | ⬜ | |

Bahan yang sudah ada: `app/Models/ProjectSpk.php` (relasi `Project::spks()`), `app/Services/GotenbergService.php`,
`app/Models/BaSignature.php` (`signer_name`), `app/Services/PdfTemplateService.php` (BA lama: FPDI di koordinat tetap).
Gotenberg: container `jars-prod-gotenberg` (tanpa port publik, `mem_limit 768m`), lokal `jars-gotenberg`.

### Antrean berikutnya (urut)

0. **Sesudah PR helper:** (a) ✅ `chore/faster-local-mysql` (2026-12-12): service `jars-db-test` (tmpfs, port 3308)
   + `.env.testing` (gitignored, salinan `.env` dengan `DB_PORT=3308`) + `command` MySQL dev; (b) `Web/ProjectController` memakai `WebController` (`paginated()`, `render()`, `success()`),
   langkahnya sudah pernah diberikan; test `ProjectPageTest`, `ProjectScopedApprovalTest`.
1. **Push notification di mobile:** `expo-notifications`, minta izin, ambil token, `POST /api/v1/push-tokens`
   setelah login dan `DELETE` sebelum logout. Modul native → perlu APK baru. Backend sudah ada (PR #38).
2. **Migrasi Vue, Grup 5–9** (sk/sr/gas-in, hse/reports/dashboard, approvals, jalur, auth). Status di
   [FRONTEND_MIGRATION.md](FRONTEND_MIGRATION.md). Grup 5 didahului refactor backend Fase 4 (lihat Parkir).
3. **Membaca ulang** fondasi yang dibuat Claude: TS + Inertia (`resources/js/inertia.ts`, `types/`),
   komponen global `resources/js/shared/`, lalu dasar Vue + TS (props, `ref`, event, `v-if`/`v-for`).
4. **Pemahaman dasar yang belum dicentang:** backend (alur request, Eloquent, Form Request, session vs Sanctum,
   API `/api/v1`, coba API manual) dan mobile (Expo Router, `src/lib/api.ts`, `src/lib/offline-queue.ts`).
5. **Keamanan VPS:** selesai 2026-12-12 (detail di catatan lokal `LEARNING.local.md`).

## Kesepakatan cara belajar

- **Mode Belajar** default: Claude memberi kode di chat, pengguna mengetik. **Mode kerja** hanya bila pengguna menulisnya.
- **Pertanyaan / interupsi di tengah proses:** jawab dulu, lalu tampilkan ulang **seluruh** jawaban sebelumnya
  (bukan ringkasan, bukan "lihat di atas").
- **Sarankan CLI generator** dulu (`php artisan make:...` di laptop), baru isi kodenya.
- **Laptop vs Docker:** `make:*` dan Pint di laptop. Test, `migrate`, `tinker`, `route:list` (butuh DB `jars-db`)
  tetap di container. **Semua test di laptop** (disepakati 2026-12-12): `php artisan test --filter=...`.
  Test membaca `.env.testing` (`127.0.0.1:3308`). `.env` tetap `jars-db:3306`: `artisan serve` di container membuang env
  compose (`ServeCommand::$passthroughVariables`) lalu membaca `.env`.
  PHP laptop 8.5, container/produksi 8.4.
- **Posisi kode di file yang sudah ada:** satu blok kode berisi `// ---- kode sebelum` (1–3 baris asli),
  `// ---- ketik di sini` / `// ---- ganti dengan` (kode baru), `// ---- kode sesudahnya` (1–3 baris asli).
  Baris yang diganti disebut di teks, bukan di blok. File baru ditulis utuh. Berlaku juga untuk `use` import.
- **Class NativeWind:** class pendek/sekali pakai langsung di `className`; objek `styles` hanya untuk yang panjang/berulang.
- **Commit:** tanpa baris `Co-Authored-By`. Satu pekerjaan = satu branch (`feat/...`, `fix/...`, `chore/...`) dari `main`.
- **`LEARNING.md` ikut branch kerja aktif:** di-commit dan di-push bersama pekerjaannya, satu PR (disepakati 2026-12-11).
- **Pengingat test:** setiap langkah yang punya test (baru atau terdampak) diberi pengingat + perintahnya; full test sebelum commit.
- **Test ditulis Claude** (juga di Mode Belajar), langsung ke `tests/`; pengguna menjalankan dan membaca penjelasannya.
- **Hasil test/Pint dipercayakan ke pengguna:** Claude tidak menjalankan ulang, hanya me-review kode.

### Contekan CLI generator (Laravel 13)

`make:*` dan Pint dijalankan di laptop dari folder jars. Perintah yang butuh database diawali
`docker compose exec jars-app`.

| Membuat | Perintah | Hasil |
|---|---|---|
| Controller | `php artisan make:controller Web/NamaController` | `app/Http/Controllers/Web/NamaController.php` |
| Model + migration | `php artisan make:model Nama -m` | `app/Models/Nama.php` + file di `database/migrations/` |
| Migration saja | `php artisan make:migration add_kolom_to_tabel_table` | file di `database/migrations/` |
| Form Request (validasi) | `php artisan make:request SimpanNamaRequest` | `app/Http/Requests/SimpanNamaRequest.php` |
| Middleware | `php artisan make:middleware NamaMiddleware` | `app/Http/Middleware/NamaMiddleware.php` |
| Test | `php artisan make:test NamaTest` | `tests/Feature/NamaTest.php` |
| View Blade | `php artisan make:view nama` | `resources/views/nama.blade.php` |
| Cek gaya kode | `./vendor/bin/pint --test path/file.php` | daftar masalah gaya, tanpa mengubah |
| Rapikan gaya kode | `./vendor/bin/pint path/file.php` | file dirapikan |

Bantuan: tambahkan `--help`. Dokumentasi: https://laravel.com/docs/13.x/artisan

### Contekan git (PowerShell)

| Keperluan | Perintah |
|---|---|
| Perbarui `main` tanpa pindah branch | `git fetch origin main:main` |
| Pesan commit banyak baris | `@'` ... `'@ \| git commit -F -` (`'@` di awal baris) |
| Isi PR dari terminal | `@'` ... `'@ \| gh pr create --base main --head <branch> --title "..." --body-file -` |
| Hapus file + catat ke git | `git rm path` |
| Simpan perubahan sementara | `git stash push --include-untracked -m "nama" -- path` |

`git switch` gagal bila file yang sedang diubah berbeda isinya di branch tujuan; perubahan yang belum di-commit ikut pindah.

## Catatan teknis yang masih berlaku

**Backend jars**
- Test di laptop: `php artisan test ...` (pakai `.env.testing`, `127.0.0.1:3308`). `.env` tetap `jars-db:3306` untuk container.
- Pint selalu dengan nama file atau `--dirty`; tanpa argumen merapikan seluruh proyek.
- IntelliJ IDEA (sejak 2026-12-21): Pint jadi *external formatter* (PHP → Quality Tools → External Formatters: Laravel Pint, Ruleset `laravel`, path `vendor\bin\pint.bat`) + Actions on Save → Reformat code. Format on save tetap nyala tanpa merusak gaya proyek. CI menjalankan `pint --test` (`deploy.yml`), jadi gaya PSR-12 ditolak.
- Pola lapisan baru: Repository → Service → Controller + Form Request + Resource + `ApiResponse`
  (rencana: [BACKEND_MIGRATION.md](BACKEND_MIGRATION.md)).
- Akses data dibatasi per proyek oleh global scope `App\Support\ProjectScope` (super admin bebas).
  Tracer/CGP hanya bisa approve pelanggan proyeknya (`tests/Feature/ProjectScopedApprovalTest.php`).
  Validasi pelanggan baru hanya admin, tracer, super_admin (CGP tidak, memang disengaja).
- Deploy: merge ke `main` → workflow "CI & Auto-Deploy Production" → perlu **Review deployments** di GitHub.

**Frontend web (Vue + Inertia)**
- Struktur: `resources/js/shared/` (komponen, composables, layouts, utils) + `resources/js/domains/<domain>/`
  (`pages/`, `components/`, `composables/`, `services/`, `types/`). Tanpa barrel file; domain tidak saling import.
- Backend per halaman: `Inertia::render('<domain>/<Page>', [...])`. Test: `assertInertia(...)`.
- Lock npm ditulis di Windows (`npm install --package-lock-only`), container memakai `npm ci`.
- Setelah mengubah `vite.config.ts`: `docker compose restart jars-app`.
- PhpStorm: *Reformat on paste* mati; *Reformat code* hanya *Changed lines*.

**Realtime (Reverb)**
- Model event → `ShouldBroadcast` → channel private → `useRealtimeRefresh()` memuat ulang data lewat endpoint biasa
  (scope proyek tetap di server). Nama event di klien web diawali titik (`.customers.changed`), di mobile tanpa titik.

**Mobile jars-mobile**
- Rilis: kode `src/` → `eas update` (terpakai setelah app dibuka ulang). Package native / izin baru → naikkan
  `version` + workflow **EAS Build (APK)**. Backend selalu di-deploy lebih dulu; API jangan merusak app lama.
- Cek: `npx tsc --noEmit` dan `npm run lint` (`npx expo lint` tanpa `src` gagal).
- Jebakan: `bg-black/60` tidak tampil di native → `style={{backgroundColor: 'rgba(...)'}}`; class `text-right` di
  `InputField` bikin crash → prop `textAlign="right"`; route baru butuh `npx expo start` jalan agar typed routes kenal;
  `onDismiss` date picker harus referensi stabil (`useCallback`).
- Error `EventEmitter of undefined` saat Metro restart bukan bug kode: tutup paksa Expo Go, buka lagi.

## Sudah selesai (ringkas)

| Fase | Isi | Bukti |
|---|---|---|
| 1.1 | Peta folder jars, menjalankan di Docker | — |
| V, T | Fondasi Vue 3 + Inertia + TypeScript, komponen global, Grup 0–4 migrasi Vue (layout, notifications, projects/tasks/profile/modules, admin/imports, customers) | FRONTEND_MIGRATION.md |
| R | Realtime Reverb web + mobile, produksi | PR #21, #22 |
| Refactor 0–2 | Fondasi lapisan, Broadcast, Auth API + Projects | PR #29, #30 |
| 3.1 | Form SK, kamera ber-stamp, halaman foto reusable | PR #10, #14, #15 |
| 3.2 | Input material, create SK/SR/Gas In reusable, data offline pelanggan, daftar modul live, kirim ke server | PR #14, #15 |
| — | Hapus validasi AI, Gotenberg, push notification (backend), Laravel 13.46.0 | PR #36, #37, #38, #39 |

## Parkir (topik di luar jalur, dibahas nanti)


- **Landing page Jarvis dengan Nuxt** (dibahas 2026-12-19): portal berisi form/prosedur, kartu aplikasi, dan halaman status.
  Desain: https://claude.ai/artifact/VPjx2JT4RK5CTKyASdW6Nz. Rancangan: isi di `app/data`, diakses lewat composable,
  komponen hanya menerima props. Belum diputuskan: proyek Nuxt terpisah atau halaman Inertia di repo ini.
- **Refactor backend Fase 3–8** (Customers, SK/SR/Gas In, Approvals, Jalur, sisanya, pembersihan):
  rencana di [BACKEND_MIGRATION.md](BACKEND_MIGRATION.md) bagian 7. Fase 4 dikerjakan sebelum Vue Grup 5.
- `app/Repository/Domain/SkDataRepository.php` (belum dipakai) dipindah ke `app/Repositories` saat Fase 4.
- `npm audit` mobile: 3 moderate (`css-what` lewat `react-native-svg`). Jangan ikuti saran turun ke v10;
  tunggu versi baru lewat `npx expo install --fix`.
- Stash `vue-v2-backup` (halaman Vue V2 percobaan yang dihapus) boleh di-`git stash drop` bila tidak dipakai.
- **Koneksi data ke Excel/Spreadsheet** (pengganti sync Google Sheets, PR #41). Usulan: endpoint rekap read-only
  `GET /api/v1/recap/customers` (1 baris per pelanggan CP→SK→SR→Gas In); Google Sheets menarik tiap 1–5 menit lewat
  Apps Script + time-driven trigger. Excel Microsoft: desktop Power Query (hanya saat file dibuka) atau Power Automate
  premium / Microsoft Graph. Foto tetap di disk server; backup terpisah (mis. `rclone`).
- **Token per akses (Sanctum abilities):** token mobile tetap `['*']` (`AuthService.php:40`); token integrasi hanya
  1 ability (mis. `recap.read`). Grup mobile di `routes/api.php:41` diberi `abilities:mobile` agar token integrasi
  ditolak di sana. Daftarkan alias `abilities`/`ability` (Sanctum `CheckAbilities`/`CheckForAnyAbility`) di
  `bootstrap/app.php`. Token dikirim lewat header `Authorization: Bearer`, bukan URL.
- **Percepat test DB:** `php artisan schema:dump` meringkas 118 migration jadi satu SQL (belum ada `database/schema/`).
  Catatan: memuat dump butuh program `mysql` (CLI) di mesin yang menjalankan test; di laptop belum terpasang.
- Bug lama: `HseDailyReportController` memanggil `route('hse.index')` yang tidak ada.
- **VPS dan monitoring (2026-12-12):** kerapian Docker, audit keamanan P1–P3, dan backup database jargas selesai
  (PR #46, #47; konfigurasi server dicatat di catatan lokal `LEARNING.local.md`, tidak di-commit). Cache aset
  `/build/assets/` (jars #50, jargas #7). Error monitoring Sentry untuk jars, jargas, jars-mobile (jars #48,
  jargas #5, mobile #18/#19/#21); uptime lewat UptimeRobot.
- **Satu login untuk jars + dashboard-jargas (SSO)** (ditanya 2026-12-12). Keduanya Laravel 13, di VPS yang sama:
  `aer.jargas-pgas.my.id` (jars) dan `app.jargas-pgas.my.id` (jargas-app = repo dashboard-jargas), tabel user
  masing-masing. Usulan: satu aplikasi jadi pusat login (Laravel Passport, OAuth2), aplikasi lain jadi client
  (Laravel Socialite, driver custom). Akun dicocokkan lewat email; role tetap di masing-masing aplikasi. Alternatif
  ringan tapi rapuh: cookie session bersama (`SESSION_DOMAIN=.jargas-pgas.my.id`, APP_KEY + DB session + tabel user
  sama). Alternatif berat: Keycloak/Authentik di Docker. Sebelum mulai: putuskan aplikasi pusat dan sumber data user.
  **Keputusan pengguna (2026-12-12): pusat login = aplikasi baru sendiri.** Usulan: repo Laravel 13 baru + Passport
  di `auth.jargas-pgas.my.id`, DB sendiri, deploy pola sama (Docker + GHCR + nginx). Isi: tabel user induk, login,
  kelola user, daftar client. jars/jargas: Socialite, cocokkan lewat kolom `sso_id` (awal: email), role tetap lokal.
  Urutan: buat app → gabung user kedua app (per email) → sambungkan jargas → jars → login lama dimatikan terakhir.
  Mobile (Sanctum ke jars) perlu OAuth + PKCE (`expo-auth-session`) atau tetap login lewat jars; putuskan nanti.
  Varian lebih kecil (ditanya 2026-12-12): SSO **hanya untuk super_admin**; user lain tetap login lokal. Kedua app
  sudah punya role `super_admin` (jars: tabel `user_roles`; jargas: kolom `users.role` enum, `app/Models/Auth/User.php`).
  Callback SSO di tiap app: cari user lokal per email, tolak bila tidak aktif atau bukan `super_admin`.
  **Dipilih (2026-12-12): aplikasi auth SSO khusus super_admin**, folder `Fullstack Project/jargas-auth`
  (starter kit Vue + Fortify, lalu Passport). Progres: langkah 1 (`laravel new`) diberikan.
  Pengembangan (ditanya 2026-12-19): sampai 5 aplikasi, super admin menentukan user boleh masuk aplikasi mana.
  **Keputusan pengguna (2026-12-19): SSO tetap hanya untuk super_admin.** User lain login lokal di tiap aplikasi; aksesnya
  dibatasi lewat akun lokal (tidak punya akun atau `is_active = false` = tidak bisa masuk), dikelola super_admin di aplikasi itu.
  Pivot `application_user` di jargas-auth tidak dibuat dulu; baru perlu bila antar super_admin aksesnya dibedakan.
  **Keputusan pengguna (2026-12-20), menggantikan keputusan SSO di atas: pakai Keycloak untuk semua user**, bukan Passport dan
  bukan khusus super_admin. Folder `Fullstack Project/00. Jargas/jargas-auth` berisi Docker Compose (Keycloak 26.8.3 + PostgreSQL 17).
  Rancangan: akun, password, MFA, status aktif, dan role per aplikasi (client role `jars`, `jargas`) di Keycloak; role disalin
  ke DB lokal saat login. Proyek dan tanda tangan tetap di jars; `division`, `position`, Casbin tetap di jargas.
  Urutan: Keycloak di laptop → jars web → jargas → jars-mobile (PKCE) → login lokal dimatikan terakhir.
  Perlu diselesaikan: password bcrypt lama (reset atau ekstensi), penggabungan akun ganda, RAM VPS, akun darurat lokal.
  Progres: Keycloak + realm `jargas` (client `jars`, `jargas`, `jars-mobile`, dan role) jalan di laptop, role terbukti masuk token.
  Sekarang: jars web, branch `feat/sso-login` (S1 pasang package → S2 config → S3 kolom `sso_id` → S4 route + controller + test
  → S5 tombol di `Login.vue` dan logout). Container `jars-app` mencapai Keycloak lewat `CURLOPT_CONNECT_TO`
  (`localhost:8180` → `host.docker.internal:8180`). `feat/app-version` dijeda di langkah 7.
  S1-S4 selesai (2026-12-20), login sungguhan terbukti (user uji `sso_uji`, role `sk` tersalin). S5a tombol di `Login.vue` selesai
  (wajib `data-native`, kalau tidak `interceptLinks.ts` memakai Inertia dan diblokir CORS). S5b logout selesai, terbukti di browser.
  S6 selesai: tombol hanya tampil kalau `KEYCLOAK_CLIENT_ID` terisi (produksi belum punya Keycloak, jadi tersembunyi).
  Perubahan `.env` lokal baru terbaca setelah `docker restart jars-app`.
- **Celah: `POST /login` web jars tanpa throttle** (ditemukan 2026-12-20, `routes/web.php:77`); `throttle:10,1` hanya di
  `GET /login`. Perbaiki di branch sendiri.
- **Test lambat (~60 dtk, hampir semuanya 118 migration).** Diatasi di `chore/faster-local-mysql`: MySQL dev tanpa
  flush paksa (85 → 59 dtk), test pindah ke `jars-db-test` (data di RAM, port 3308) lewat `.env.testing`. Laravel
  membaca `.env.testing` sebagai **pengganti** `.env` saat `APP_ENV=testing`; kalau `.env` dapat key baru, salin juga.
  CI tidak terpengaruh (`.env.testing` tidak di-commit). Setelah laptop restart, `jars-db-test` butuh ~20 dtk siap.
- **Test gagal `Access denied ... to database 'jars_testing'` (2026-12-18):** container `jars-db-test` masih dibuat dari compose lama
  (`aergas_testing`); datanya di RAM, jadi setiap restart kembali ke nama lama. Buat ulang sekali:
  `docker compose -p aergas up -d --no-deps jars-db-test`. Semua container lokal memakai nama proyek compose `aergas`:
  selalu tulis `-p aergas`, supaya volume database dev yang dipakai tetap sama.
- **`DatabaseOutageAlertTest` di Windows:** socket unix palsu diabaikan, PDO coba TCP `localhost:3306`, tiap
  penolakan ~4 dtk → test 100–200 dtk. 5 test yang memutus DB di-skip di Windows; CI (Linux) tetap menjalankan.
- `npm run type-check` crash `ERR_PACKAGE_PATH_NOT_EXPORTED` (versi `vue-tsc` vs `typescript` tidak cocok).

## Glosarium

| Istilah | Arti singkat |
|---|---|
| Relasi one-to-many | Satu baris punya banyak baris anak, mis. satu SK punya banyak `sk_conversion_values` (`hasMany`). |
| Array union `+` (PHP) | `$a + $b` memakai kunci `$a` bila sama; isi default ditaruh di kanan: `$data + ['x' => []]`. |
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
| Global scope | Filter yang otomatis ditempel Eloquent ke setiap query sebuah model (mis. `ProjectScope` per proyek) |
| Hook (React) | Fungsi berawalan `use` yang memakai fitur React (`useState`, `useEffect`); harus dipanggil sebelum `return` lebih awal |
| Cleanup `useEffect` | Fungsi yang dikembalikan efek; dijalankan saat komponen hilang (mis. `clearInterval`, kunci orientasi lagi) |
| `useRef` | Wadah nilai yang bertahan antar render tanpa memicu render ulang (pegangan ke kamera, nilai zoom terbaru) |
| `useCallback` | Menyimpan fungsi supaya referensinya sama antar render (penting bila fungsi jadi dependency efek) |
| Modal | Lapisan layar penuh di atas layar yang sedang tampil; tombol *back* Android memanggil `onRequestClose` |
| `flex-1` | Ambil sisa ruang di dalam induk; induk yang tingginya 0 membuat anaknya juga 0 |
| Gesture (pinch) | Deteksi gerakan dua jari; `event.scale` = rasio jarak jari terhadap awal |
| `captureRef` | Merekam sebuah `View` (beserta isinya) menjadi file gambar |
| Gotenberg | Container berisi LibreOffice yang mengubah Word ke PDF lewat HTTP (`/forms/libreoffice/convert`) |
| Font metric-compatible | Font pengganti dengan lebar huruf identik, jadi layout tidak bergeser (Carlito = Calibri) |
| Advisory keamanan | Pengumuman celah keamanan pada sebuah package beserta versi yang sudah diperbaiki (`composer audit`) |
| `callable` | Parameter yang isinya sebuah fungsi; pemanggil menentukan perilakunya |
| Destructuring | `[$a, $b] = $array;` membongkar array ke beberapa variabel sekaligus |
| `??=` | Isi variabel hanya jika masih `null` (*null coalescing assignment*) |
| `mapWithKeys` | Ubah koleksi jadi array kunci → nilai, supaya pencarian per kunci cepat tanpa query berulang |

## Pertanyaan terbuka

-

## Log sesi

| Tanggal | Ringkasan |
|---|---|
| 2026-12-05 | Aturan belajar + roadmap; peta folder; fondasi Vue + Inertia + TS; komponen global; migrasi Vue Grup 0–4 |
| 2026-12-06 | Realtime Reverb di web dan mobile, sampai produksi |
| 2026-12-07 | Refactor backend Fase 0–2 (fondasi, Broadcast, Auth API + Projects) |
| 2026-12-08/09 | Mobile: form SK, kamera ber-stamp, halaman foto reusable, input material |
| 2026-12-10 | Mode kerja: hapus validasi AI, test approval per proyek, Gotenberg di produksi, rancangan BA per SPK, 3.2 selesai (create reusable, data offline, daftar live). Mode belajar: hapus halaman Vue V2, commit push notification (PR #38), Laravel 13.46.0 (PR #39). Pelajaran git: `fetch origin main:main`, commit lewat pipe. LEARNING.md dirangkum |
| 2026-12-11 | Hapus kode mati backend (PR #40, 30 file). Rancang helper `Web/WebController` (H1–H6), pilot Broadcast. Lanjut pagi ini dari H1. Mode kerja: hapus Google Drive + Sheets (PR #41), test AI (PR #42). Mode belajar: opsi koneksi Excel/Sheets, rancangan token per akses. UI web ke Vuetify 4 (PR #43) |
| 2026-12-12 | Helper `Web/WebController` + pilot Broadcast (PR #44). Test lambat: MySQL lokal tanpa flush paksa (85 → 59 dtk), lalu MySQL test di RAM (`chore/faster-local-mysql`) |
| 2026-12-14 | Mode kerja (`feat/web-enhancements`): ECharts 6 + vue-echarts 8, komponen `shared/components/chart` (Bar/Line/Pie). Dashboard pindah ke Vue (`domains/dashboard`): data tetap dari endpoint JSON lama, peta Leaflet + gambar jalur dilepas dari dashboard (`dashboard.blade.php`, `maps-view.blade.php` dihapus), test `DashboardPageTest`. Peta dashboard diganti `shared/components/map/StreetMap.vue` (Leaflet 1.9.4 npm, tile OSM + satelit Esri, koordinat di tooltip dan detail). Paket npm baru juga harus `docker exec jars-app npm install` (volume `jars_node_modules`). Type-check mati sejak TypeScript 7 (vue-tsc butuh `typescript/lib/tsc`): kembali ke TS 6 + vue-tsc 3.4.1, Dependabot tahan TS major, `DataTable` generic `T extends object`. Chart hanya di web; mobile untuk form Lanjutan: peta dashboard filter legenda per modul, layer Google Map Tiles opsional (`GOOGLE_MAPS_API_KEY`), halaman detail proyek `/projects/{id}`, upload template BA .docx per SPK (`ba_templates`, `BaTemplateService`, penanda `{{tabel.kolom}}`, contoh lewat Gotenberg, unduh docx, hapus selama modul belum dikerjakan) |
| 2026-12-15 | Mode kerja (`feat/web-enhancements`): super admin bisa **Batalkan Dokumentasi** SK/SR/Gas In di detail calon pelanggan (`POST /customers/{reff}/documentation/{module}/cancel`, `ModuleRecordService::cancelDocumentation`): alasan wajib, hapus semua `photo_approvals` modul + `file_storages` + file di disk + TTD BA modul, approval tracer/CGP direset, status dihitung ulang (draft), dicatat di `audit_logs` (`cancel_documentation`). Aktivitas Terbaru kini urut terbaru. Temuan: `FileUploadService::deleteExistingPhoto` membaca kolom `photo_field_name`/`path`, padahal upload menulis `field_name`/`file_path`, jadi baris `file_storages` hasil upload tidak ikut terhapus lewat helper itu. Test `CancelDocumentationTest` |
| 2026-12-15 (2) | Mode kerja: hapus foto dokumentasi hanya **super_admin** (route API `photos.delete` + `role:super_admin`; tombol Hapus web `PhotoUploadField :clearable`, mobile `can.removePhoto`). Slot foto = kamera saja (web `cameraOnly`, mobile tombol Kamera saja); slot `isometrik_scan` = Upload PDF saja (config `accept` + `uploadMimes` = `pdf`), sumber `gambar` tetap upload file gambar; foto Gas In tidak lagi menerima PDF. Test `PhotoInputRulesTest` |
| 2026-12-15 (3) | Mode kerja: hapus SK/SR/Gas In hanya **super_admin** (web + API + mobile `can.deleteModule`) dan ditolak (422 / flash error) selama masih ada dokumentasi (`ModuleRecordService::deleteBlockReason`: foto, TTD BA modul, gambar isometrik editor). Hapus calon pelanggan diberi syarat sama. Batalkan Dokumentasi kini juga menghapus `isometric_drawings` modul dan mereset kolom lama `status` ke draft (selain approval tracer/CGP, `ba_reviews`, `module_status`). Prop `modules.*.documented` untuk tombol |
| 2026-12-15 (4) | Mode kerja: tracer hanya bisa approve BA setelah **pelanggan dan petugas lapangan** TTD (`BaReviewService::signatureBlockReason`, dicek di `approveByTracer`; approve modul masal melewati BA yang belum lengkap TTD-nya, BA tetap menunggu tracer). BA Gas In kini punya TTD petugas ("Pelaksana Tugas", `OFFICER_SIGNABLE_TYPES`): template Gas In proyek perlu placeholder `{{ttd.petugas}}` agar TTD-nya tercetak. UI `BaReviewSection` menampilkan alasan + tombol Approve terkunci (`approve_block_reason`). Test `BaTracerSignatureGateTest` |
| 2026-12-15 (5) | Mode kerja: **bug edit Gas In di mobile** ("Object of class App\\Models\\GasInData could not be converted to int"): `Route::model('gasIn', GasInData::class)` di AppServiceProvider membuat parameter `{gasIn}` tiba sebagai model, sedangkan `Api\\ModuleController` meng-cast parameter route ke int; diperbaiki dengan `recordId()` (detail, hapus foto, submit). Kolom baru Gas In (opsional): `awal_kalibrasi` (string `YYYY-MM`, input bulan/tahun), `stand_meter_awal` (m³), `tekanan` (mbar), `suhu` (°C) di web (`GasInMeterFields.vue`) dan mobile (`kind: month/decimal`, MM/YYYY ⇄ YYYY-MM); BA `{{gas_in_data.awal_kalibrasi}}` tercetak "Desember 2026". Perlu `php artisan migrate`. Test `GasInMeterReadingsTest` |
| 2026-12-15 (6) | Mode kerja (jars-mobile): kartu **Calon Pelanggan** di Pilih Modul Input kini membuka daftar pelanggan (`/customers`), bukan form Buat. `CustomerList` memakai `useIsOnline()`: tanpa jaringan daftar diambil dari pelanggan yang disimpan offline (`listOfflineCustomers`, dipetakan ke `CustomerListItem`, cari/filter lokal) dengan banner kuning; aksi sama (Detail, Buat/Edit SK SR Gas In, Simpan offline), aksi yang butuh server tetap dijaga `ensureOnline` |
| 2026-12-15 (7) | Mode kerja: **import/export calon pelanggan**. Shared service `ExcelService` (baca baris + heading ternormalisasi, sel teks agar nol di depan tetap, header bergaya, download .xlsx) dipakai import, template, dan export; `ComprehensiveExportService` ikut memakai gaya header-nya. Kolom satu sumber `Support\\Customers\\CustomerSheet` (template = sheet "Data Pelanggan" di export = kolom import). `CustomerImportService`: proyek dipilih di form, ID Reff baru dibuat / yang ada diperbarui (sel kosong tidak mengubah); baris ditolak bila ID Reff atau No KTP ganda di file, ID Reff di proyek lain, No KTP milik pelanggan lain, wilayah di luar cakupan (`Project::regionFor`, ejaan disamakan dengan cakupan), kelurahan/kecamatan tidak konsisten (proyek tanpa cakupan), atau nilai tidak valid. Bulk import lama (`/customers/import-bulk-data`) dihapus. Test `CustomerImportTest` |
| 2026-12-15 (8) | Mode kerja: **Download Advance** dokumen calon pelanggan. `CustomerDownloadService`: BA/isometrik PDF + foto dokumentasi per slot + scan/gambar isometrik + Excel data pelanggan; susunan per pelanggan atau per jenis; ZIP atau gabung PDF (1 per pelanggan / per jenis, foto jadi halaman A4 via FPDI + GD, tanpa paket baru). Hanya admin, CGP, super admin (`role:admin,cgp,super_admin` juga untuk bulk download lama); pelanggan dibatasi ke proyek user kecuali super admin; dokumen/foto hanya modul yang sudah approve Tracer lalu CGP (`approvedModules`). Checkbox baris dinonaktifkan bila belum ada modul ter-approve; dialog menonaktifkan pilihan yang jumlahnya 0 (`POST /customers/documents/availability`). Bar Mode Pilih Dokumen dirapikan (menu Pilih, Jenis Dokumen, Preview, Download Advance). Test `AdvancedDownloadTest` |
| 2026-12-15 | Koneksi Google Drive stakeholder, tahap 1 (Mode Kerja) | Menu baru `/admin/drive-connections` (admin & super admin; admin hanya koneksi proyeknya). Tiap stakeholder: nama, email Google yang disetujui, proyek, isi (dokumen, foto, isometrik, spreadsheet). Token acak 48 karakter dibuat saat simpan, disimpan terenkripsi (cast `encrypted`), ditampilkan di halaman koneksi bersama panduan dan kode Apps Script siap salin (`resources/apps-script/drive-connector.gs`, token terisi). Request ditandatangani HMAC-SHA256 `ts.action.payload` dan kedaluwarsa 5 menit. Tes koneksi (ping) wajib berjalan sebagai email yang disetujui; ada Putuskan, Sambungkan, Buat Token Baru, Hapus. Susunan folder di Drive: `01. SK/Nama_IdReff`, `02. SR/Nama_IdReff`, `03. GasIn/Nama_IdReff`, `04. Excel Calon Pelanggan` (spreadsheet tanpa link foto). Tahap 2 (belum): kirim dokumen via queue setelah approve CGP, log, kirim ulang. Server perlu `php artisan migrate`. Test `DriveConnectionTest` |
| 2026-12-15 | Koneksi Google Drive stakeholder, tahap 2: pengiriman (Mode Kerja) | Observer `DriveSyncObserver` di SkData/SrData/GasInData: saat `cgp_approved_at` terisi (setelah tracer), `DriveSyncService::queueCustomer` mengantrekan job `SendCustomerToDrive` per koneksi aktif proyek pelanggan (setelah commit). File modul (dokumen BA/isometrik, foto, scan isometrik sesuai isi koneksi) dikirim base64 ke `01. SK/Nama_IdReff` dst.; job `SyncDriveSpreadsheet` (unik per koneksi, jeda 30 detik) menulis ulang `04. Excel Calon Pelanggan` (data saja, tanpa link foto). Tiap file dicatat di `drive_uploads` (terkirim/gagal, error, percobaan); retry job melewati file yang sudah terkirim. Halaman koneksi: log, Sinkron Ulang (kirim yang belum terkirim, juga yang terlewat saat diputus), Kirim Ulang Gagal; koneksi yang baru aktif/tersambung otomatis disinkron. Timeout job < `retry_after` 240 (QueueConfigTest). Server perlu `php artisan migrate` dan worker queue jalan. Test `DriveSyncTest` |
| 2026-12-15 | Spreadsheet Drive stakeholder: semua pelanggan, kolom export (Mode Kerja) | Spreadsheet `04. Excel Calon Pelanggan` kini memuat semua calon pelanggan proyek (bukan hanya yang ter-approve), dengan tab seperti export: `Laporan` (`ComprehensiveExportService::table`, tanpa kolom link foto) dan `Data Pelanggan` (`CustomerSheet`). `DriveSyncObserver` juga dipasang di `CalonPelanggan`: setiap simpan/hapus pelanggan atau modul mengantrekan `SyncDriveSpreadsheet` (unik per koneksi, jeda 30 detik). Apps Script `sheet_` menulis banyak tab (`sheets: [{title, headings, rows}]`), header biru tua; stakeholder yang sudah pasang perlu tempel ulang kode script (Deploy, Manage deployments, New version). Test `DriveSyncTest` |
| 2026-12-15 | Koneksi Drive: UI tabel & aturan Google; Reject BA dikunci (Mode Kerja) | Halaman koneksi Drive lebar penuh; daftar koneksi pakai `DataTable` reusable dengan aksi di `v-menu` (Detail, Edit, Sinkron, Putuskan/Sambungkan, Hapus; divider pakai `border-gray-200` + `opacity="1"` agar terlihat); log kiriman juga `DataTable`; form tambah koneksi menampilkan aturan kuota Google (`GoogleQuotaRules.vue`). Tracer kini tidak bisa Reject BA sebelum TTD pelanggan & petugas lengkap: `BaReviewService::rejectByTracer` memakai `signatureBlockReason` yang sama dengan approve, tombol Reject BA dikunci di `BaReviewSection.vue`. Test `BaTracerSignatureGateTest` |
| 2026-12-15 | Foto draft & hapus data BA (Mode Kerja) | Halaman review tracer tidak menampilkan foto `draft` (modul belum disubmit petugas); modul yang fotonya draft semua berbadge Draft tanpa slot/aksi (`PhotoReviewPageService::onlyDrafts`). Batalkan Dokumentasi dan hapus modul oleh super admin kini juga menghapus `ba_reviews` modul itu dan arsip PDF BA (`BaArchive`, file ikut terhapus) lewat `ModuleRecordService::deleteBaData`. Test `PhotoReviewPageTest`, `CancelDocumentationTest` |
| 2026-12-16 | Mode kerja (`feat/web-enhancements`), perbaikan dari laporan pengguna. (1) **Tugas Anda**: super admin memilih petugas yang TTD-nya dibubuhkan (`officer_id`, `BaSignatureService::officerOptions`/`chosenOfficer`), boleh dirinya sendiri; petugas pilihan harus aktif dan ber-role sk/sr/gas_in, BA modul lain dilewati; TTD atas nama orang lain dicatat `audit_logs` `ba_officer_signed_on_behalf`. Test `TaskOfficerChoiceTest`. (2) **BA SR** tidak pernah ikut Drive/unduhan: jenis dokumen `ba_sr` ditambahkan (`DOC_TYPES`, `DOC_MODULES`, `allowedDocumentTypes`, route `ba-sr`, `DocType`); BA MGRT gagal dikirim bila template Word belum diupload di SPK pertama proyek (lihat error di log koneksi Drive, lalu Kirim Ulang Gagal). (3) **Approval CGP**: pemindahan foto ke folder rapi jadi job `OrganizeApprovedPhotos`; notifikasi satu `insert` massal. Upload Drive sudah lewat queue sejak awal. (4) **Loading**: gzip di `docker/nginx/prod.conf`, `php8.4-opcache` eksplisit di `Dockerfile.prod`; chart (ECharts) dan peta dashboard dimuat async (warna chart pindah ke `chart/colors.ts`); sidebar prefetch saat hover. Lokal lambat/blank: `artisan serve` satu proses + OPcache CLI mati, diperbaiki `PHP_CLI_SERVER_WORKERS=4` dan `opcache.enable_cli` (perlu rebuild `jars-app`). Diagnosis VPS ditunda (server down). `CancelDocumentationTest` notifikasi gagal 4≠5 sejak sebelum perubahan ini |
| 2026-12-16 (2) | Mode kerja: **layar putih saat pindah halaman** diukur di browser lokal. Penyebab: (1) `dashboard` belum masuk `SidebarNavigation::INERTIA_ROUTES`, jadi menu Dashboard me-reload halaman penuh (juga di produksi); (2) Vite dev tidak punya `index.html` sehingga dependensi ditemukan per halaman lalu `optimized dependencies changed. reloading` (reload penuh), diperbaiki `optimizeDeps.entries` + semua `vuetify/components/V*` di `vite.config.ts`; (3) `entrypoint.sh` ber-CRLF membuat container gagal start (`no such file or directory`), Dockerfile kini membuang `\r`. Hasil: pindah halaman Inertia 0,5–0,7 dtk tanpa reload; load awal hangat DOM siap 0,8 dtk; load pertama setelah Vite restart tetap ~10 dtk (transform di bind mount Windows, khusus dev) |
| 2026-12-16 (3) | Mode kerja: **uji alur penuh & profil kecepatan** (pelanggan → SK → SR → Gas In, approval Tracer/CGP, pembatalan, tanda tangan, Drive, export, import, semua GET web & API). Perbaikan: (1) link `<a href>`/`v-btn href` di halaman Vue memicu reload penuh; sekarang `shared/navigation/interceptLinks.ts` mengubah klik link internal jadi kunjungan Inertia, dan `HandleInertiaRequests::handle` membalas `Inertia::location` bila tujuannya halaman Blade/file (link unduhan diberi atribut `download`); (2) `User` menyimpan daftar role per instance (`roleList()`, `forgetRoles()`): 39–63 query `user_roles` per halaman jadi 1; (3) cek `Schema::hasColumn` mati di relasi `files()`/`photoApprovals()` SK/SR/Gas In dihapus; (4) login: `Auth::login` setelah `Hash::check` (bcrypt tidak dua kali) dan jeda redirect 1,5 dtk dihapus; (5) PDF isometrik 2,8 → 0,6 dtk dengan logo 600 px di `public/assets/pdf/`. Hasil: halaman 0,3–0,6 dtk (warm), API GET 90–160 ms, approve 0,4–0,5 dtk, import dry-run 2000 baris 2,8 dtk (3 query). Test baru `InertiaLinkFallbackTest`. Istilah: *memoize* = simpan hasil perhitungan supaya tidak diulang. Terbuka: thumbnail foto di halaman review masih ukuran penuh; BA Gas In proyek lokal belum punya template. |
| 2026-12-20 | Endpoint versi APK (Mode Belajar) | Controller satu method (`__invoke`, `make:controller --invokable`). `env()` hanya di `config/`, di controller pakai `config()`. `throttle:60,1,app-version`: nilai ketiga memberi hitungan sendiri; tanpa itu tamu dari IP yang sama berbagi batas login 10x/menit. `php -l` hanya memeriksa sintaks. |
| 2026-12-20 (2) | Sinkronisasi APK dari GitHub Release (Mode Belajar) | `Http::sink()` menulis unduhan langsung ke disk; file sementara `.part` lalu `move`; `hash_file` untuk checksum; letak kurung `!==` menentukan hasil. Generator Laravel 13 memberi `#[Signature]` yang mengalahkan `$signature`. Konflik merge: simpan kedua sisi, hapus penandanya. cURL error 60 di laptop: isi `curl.cainfo` di php.ini. |
| 2026-12-21 | Link foto Drive di spreadsheet stakeholder (Mode Belajar, `feat/drive-sheet-links`) | Rancangan awal (isi kolom foto export lewat `callable`) diganti atas permintaan pengguna: daftar manual `DOC_COLUMNS` (`kolom penanda => [modul, [judul => field foto]]`), hanya foto. `driveFileIds()` satu query `drive_uploads` terkirim → `mapWithKeys` `reff|modul|item_key`; `withPhotoHeadings()`/`withPhotoLinks()` menyisipkan kolom setelah kolom penanda; link `drive.google.com/file/d/{id}/view`. Job `SendCustomerToDrive` sudah mengantrekan sheet setelah upload. Pelajaran: kolom yang tidak disebut di `get([...])` bernilai `null`; spasi di kunci string membuat pencarian gagal; autocomplete IDE bisa mengganti `string`→`Rectangle`, `where`→`wherePast` (tekan Esc); salah kunci `'row'` vs `'rows'` tidak error tapi data hilang, hanya tertangkap test; penanda `// ----` di contoh tidak diketik. Format on save IDEA diganti Pint. Docblock baru tidak dipakai (permintaan pengguna). DB test mati → `Connection refused` 3308, ~16 dtk per test: `docker compose up -d jars-db-test`. Test `DriveSyncTest`. |
| 2026-12-21 | Mode kerja: **alat konversi per proyek** (kompor, water heater, dll.). Daftar alat di form proyek, isian jumlah di form SK web, penanda BA `{{konversi.kode}}`, kartu di detail SK, kolom export Excel. Mobile tidak diubah. Perlu `php artisan migrate`. Test `ProjectConversionItemTest`, `SkConversionTest`, `BaTemplateTest` |
| 2026-12-22 | Mode kerja: **alat konversi di mobile**. Sebelumnya sengaja tidak dibuat (input cukup di web); kini isian di langkah material SK + kartu di detail SK. API detail SK mengirim `conversion_items`. Data offline lama tidak punya daftar alat, jadi isiannya tidak muncul untuk pelanggan itu saat offline |
| 2026-12-22 | Mode kerja: **stamp pneumatic**. Slot foto menunjuk template stamp (`stamp: 'pneumatic_start'`); template baru cukup satu entri di `STAMP_TEMPLATES`. Jam Start disimpan di server supaya stamp Finish tetap benar walau beda sesi/HP |
