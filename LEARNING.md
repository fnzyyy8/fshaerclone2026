# Catatan Belajar — aergas + jars-mobile

Roadmap dan progres belajar. Dibaca Claude setiap awal sesi (lihat [CLAUDE.md](CLAUDE.md)).
Status: ⬜ belum · 🟡 sedang · ✅ selesai
Dirangkum 2026-12-10: fokus ke yang akan dikerjakan. Catatan lengkap sebelumnya ada di riwayat git
(`git log -p -- LEARNING.md`).

## Posisi sekarang

- **Sedang dikerjakan: helper controller web (Inertia) di samping `ApiController`**, branch `refactor/web-controller`. Sesudah itu Fase 3.3 BA per SPK. Kode mati backend sudah dihapus (PR #40).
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

### 3.3 BA per SPK (aergas + jars-mobile, dimulai 2026-12-10)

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
Gotenberg: container `aergas-prod-gotenberg` (tanpa port publik, `mem_limit 768m`), lokal `jars-gotenberg`.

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

`make:*` dan Pint dijalankan di laptop dari folder aergas. Perintah yang butuh database diawali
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

**Backend aergas**
- Test di laptop: `php artisan test ...` (pakai `.env.testing`, `127.0.0.1:3308`). `.env` tetap `jars-db:3306` untuk container.
- Pint selalu dengan nama file atau `--dirty`; tanpa argumen merapikan seluruh proyek.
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
| 1.1 | Peta folder aergas, menjalankan di Docker | — |
| V, T | Fondasi Vue 3 + Inertia + TypeScript, komponen global, Grup 0–4 migrasi Vue (layout, notifications, projects/tasks/profile/modules, admin/imports, customers) | FRONTEND_MIGRATION.md |
| R | Realtime Reverb web + mobile, produksi | PR #21, #22 |
| Refactor 0–2 | Fondasi lapisan, Broadcast, Auth API + Projects | PR #29, #30 |
| 3.1 | Form SK, kamera ber-stamp, halaman foto reusable | PR #10, #14, #15 |
| 3.2 | Input material, create SK/SR/Gas In reusable, data offline pelanggan, daftar modul live, kirim ke server | PR #14, #15 |
| — | Hapus validasi AI, Gotenberg, push notification (backend), Laravel 13.46.0 | PR #36, #37, #38, #39 |

## Parkir (topik di luar jalur, dibahas nanti)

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
  `/build/assets/` (aergas #50, jargas #7). Error monitoring Sentry untuk aergas, jargas, jars-mobile (aergas #48,
  jargas #5, mobile #18/#19/#21); uptime lewat UptimeRobot.
- **Satu login untuk aergas + dashboard-jargas (SSO)** (ditanya 2026-12-12). Keduanya Laravel 13, di VPS yang sama:
  `aer.jargas-pgas.my.id` (aergas) dan `app.jargas-pgas.my.id` (jargas-app = repo dashboard-jargas), tabel user
  masing-masing. Usulan: satu aplikasi jadi pusat login (Laravel Passport, OAuth2), aplikasi lain jadi client
  (Laravel Socialite, driver custom). Akun dicocokkan lewat email; role tetap di masing-masing aplikasi. Alternatif
  ringan tapi rapuh: cookie session bersama (`SESSION_DOMAIN=.jargas-pgas.my.id`, APP_KEY + DB session + tabel user
  sama). Alternatif berat: Keycloak/Authentik di Docker. Sebelum mulai: putuskan aplikasi pusat dan sumber data user.
  **Keputusan pengguna (2026-12-12): pusat login = aplikasi baru sendiri.** Usulan: repo Laravel 13 baru + Passport
  di `auth.jargas-pgas.my.id`, DB sendiri, deploy pola sama (Docker + GHCR + nginx). Isi: tabel user induk, login,
  kelola user, daftar client. aergas/jargas: Socialite, cocokkan lewat kolom `sso_id` (awal: email), role tetap lokal.
  Urutan: buat app → gabung user kedua app (per email) → sambungkan jargas → aergas → login lama dimatikan terakhir.
  Mobile (Sanctum ke aergas) perlu OAuth + PKCE (`expo-auth-session`) atau tetap login lewat aergas; putuskan nanti.
  Varian lebih kecil (ditanya 2026-12-12): SSO **hanya untuk super_admin**; user lain tetap login lokal. Kedua app
  sudah punya role `super_admin` (aergas: tabel `user_roles`; jargas: kolom `users.role` enum, `app/Models/Auth/User.php`).
  Callback SSO di tiap app: cari user lokal per email, tolak bila tidak aktif atau bukan `super_admin`.
  **Dipilih (2026-12-12): aplikasi auth SSO khusus super_admin**, folder `Fullstack Project/jargas-auth`
  (starter kit Vue + Fortify, lalu Passport). Progres: langkah 1 (`laravel new`) diberikan.
- **Test lambat (~60 dtk, hampir semuanya 118 migration).** Diatasi di `chore/faster-local-mysql`: MySQL dev tanpa
  flush paksa (85 → 59 dtk), test pindah ke `jars-db-test` (data di RAM, port 3308) lewat `.env.testing`. Laravel
  membaca `.env.testing` sebagai **pengganti** `.env` saat `APP_ENV=testing`; kalau `.env` dapat key baru, salin juga.
  CI tidak terpengaruh (`.env.testing` tidak di-commit). Setelah laptop restart, `jars-db-test` butuh ~20 dtk siap.
- **`DatabaseOutageAlertTest` di Windows:** socket unix palsu diabaikan, PDO coba TCP `localhost:3306`, tiap
  penolakan ~4 dtk → test 100–200 dtk. 5 test yang memutus DB di-skip di Windows; CI (Linux) tetap menjalankan.
- `npm run type-check` crash `ERR_PACKAGE_PATH_NOT_EXPORTED` (versi `vue-tsc` vs `typescript` tidak cocok).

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
