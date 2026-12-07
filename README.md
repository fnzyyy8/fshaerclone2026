<p align="center">
  <img src="public/assets/JARS_ICON_LOGIN_FORM.png" alt="JARS Logo" width="240">
</p>

<h1 align="center">JARS</h1>

<p align="center">
  Sistem manajemen dan monitoring pekerjaan jaringan gas: pelanggan, instalasi SK/SR, Gas In, jalur pipa, HSE, dan approval dokumentasi lapangan dalam satu aplikasi.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white" alt="Vue 3">
  <img src="https://img.shields.io/badge/Inertia-3-9553E9?logo=inertia&logoColor=white" alt="Inertia 3">
  <img src="https://img.shields.io/badge/TypeScript-6-3178C6?logo=typescript&logoColor=white" alt="TypeScript">
  <img src="https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white" alt="Tailwind CSS 4">
  <img src="https://img.shields.io/badge/MySQL-8.4-4479A1?logo=mysql&logoColor=white" alt="MySQL 8.4">
  <img src="https://img.shields.io/badge/Docker-ready-2496ED?logo=docker&logoColor=white" alt="Docker">
</p>

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Role Pengguna](#role-pengguna)
- [Tech Stack](#tech-stack)
- [Instalasi](#instalasi)
  - [Menggunakan Docker (disarankan)](#menggunakan-docker-disarankan)
  - [Instalasi Manual](#instalasi-manual)
- [Perintah Penting](#perintah-penting)
- [Scheduler & Queue](#scheduler--queue)
- [Testing](#testing)
- [Struktur Proyek](#struktur-proyek)
- [Dokumentasi Tambahan](#dokumentasi-tambahan)

## Fitur Utama

| Modul | Keterangan |
| --- | --- |
| **Dashboard & Laporan** | Ringkasan progres, laporan komprehensif, dan ekspor Excel/PDF. |
| **Calon Pelanggan** | Pendataan dan validasi calon pelanggan, termasuk import massal. |
| **SK (Sambungan Kompor)** | Input data dan dokumentasi foto instalasi sambungan kompor. |
| **SR (Sambungan Rumah)** | Input data dan dokumentasi foto instalasi sambungan rumah. |
| **Gas In** | Pencatatan aktivasi gas pelanggan beserta Berita Acara. |
| **Jalur Pipa** | Cluster, line number, lowering, joint, fitting, test package, import MC-0 & KMZ. |
| **Isometric Drawing** | Gambar isometrik jalur pipa dengan balon material dan perhitungan sockdraft. |
| **Peta** | Fitur geometris (map features) untuk visualisasi jalur dan lokasi. |
| **HSE** | Laporan harian HSE, toolbox meeting, tenaga kerja, dan kontak darurat. |
| **Approval Berjenjang** | Review foto oleh Tracer lalu CGP, untuk modul pelanggan maupun jalur. |
| **Tanda Tangan Digital** | Tanda tangan pengguna dan Berita Acara (BA) yang dihasilkan otomatis. |
| **Google Drive & Sheets** | Penyimpanan foto di Google Drive dan sinkronisasi otomatis ke Google Sheets. |
| **Notifikasi & Tugas** | Notifikasi in-app dan halaman "Tugas Anda" per pengguna. |
| **Monitoring** | Laravel Pulse, Log Viewer, Spatie Health, dan Schedule Monitor. |

## Role Pengguna

Satu pengguna dapat memiliki **lebih dari satu role** sekaligus (lihat [USER_MANAGEMENT_GUIDE.md](USER_MANAGEMENT_GUIDE.md)).

| Role | Akses |
| --- | --- |
| `super_admin` | Akses penuh termasuk pengaturan sistem. |
| `admin` | Manajemen pengguna, proyek, dan data. |
| `tracer` | Review & approval tahap pertama. |
| `cgp` | Review & approval tahap akhir. |
| `customer_inputer` | Input data calon pelanggan. |
| `sk` / `sr` / `gas_in` | Petugas lapangan per modul instalasi. |
| `jalur` | Petugas modul jalur pipa. |
| `hse` | Petugas modul HSE. |

## Tech Stack

- **Backend:** Laravel 13, PHP 8.4, Laravel Sanctum
- **Frontend:** Vue 3 + Inertia v3 + TypeScript, Tailwind CSS 4, shadcn-vue (Reka UI), Vite, PDF.js
  - Halaman yang belum dimigrasi masih Blade + Alpine.js; status ada di [FRONTEND_MIGRATION.md](FRONTEND_MIGRATION.md)
- **Database:** MySQL 8.4 (SQLite untuk pengembangan cepat)
- **Dokumen:** DomPDF, FPDF/FPDI, Maatwebsite Excel
- **Integrasi:** Google API Client (Drive & Sheets)
- **Monitoring:** Laravel Pulse, Log Viewer, Spatie Laravel Health, Spatie Schedule Monitor
- **Deployment:** Docker & Docker Compose, GitHub Actions

## Instalasi

### Menggunakan Docker (disarankan)

Prasyarat: Docker Desktop.

```bash
git clone https://github.com/fnzyyy8/fshaerclone2026.git jars
cd jars
cp .env.example .env
docker compose up --build
```

Aplikasi dapat diakses di **http://localhost:8000**, dan MySQL (`jars-db`) di `127.0.0.1:3307`.

**Hot reload aktif:** server Vite berjalan di `http://localhost:5173` di dalam `jars-app`. Perubahan CSS/JS langsung diterapkan, dan perubahan Blade/PHP/route membuat browser me-refresh sendiri. Untuk mematikannya, set `VITE_DEV_SERVER: "false"` di `docker-compose.yml` (aset kemudian di-build sekali saat start).

Saat container `jars-app` berjalan dengan `APP_ENV=local`, akun superadmin lokal otomatis dibuat (atau di-reset):

| Username | Password |
| --- | --- |
| `superadmin` | `password123` |

Kredensial ini diatur lewat variabel `LOCAL_SUPERADMIN_*` di `docker-compose.yml` dan **hanya untuk lokal**; seeder-nya tidak berjalan di luar `APP_ENV=local`.
Detail lengkap (kredensial database lokal, port, dan perintah) ada di [README-Docker.txt](README-Docker.txt).

Migrasi berjalan otomatis saat container start. Untuk menjalankannya manual:

```bash
docker compose exec jars-app php artisan migrate
docker compose exec jars-app php artisan db:seed
```

### Instalasi Manual

Prasyarat: PHP 8.4, Composer, Node.js 22, dan MySQL.

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate

# Atur DB_* di .env, lalu:
php artisan migrate --seed
php artisan storage:link

composer run dev
```

`composer run dev` menjalankan server, queue listener, log (Pail), dan Vite secara bersamaan.

> **Catatan:** Ganti password akun hasil seeder sebelum aplikasi dipakai di lingkungan bersama atau produksi.

## Perintah Penting

| Perintah | Fungsi |
| --- | --- |
| `composer run dev` | Menjalankan seluruh environment development. |
| `npm run build` | Build aset frontend untuk produksi. |
| `npm run type-check` | Cek tipe TypeScript dan komponen Vue (`vue-tsc`). |
| `php artisan migrate` | Menjalankan migrasi database. |
| `php artisan queue:work` | Memproses job antrian. |
| `php artisan schedule:work` | Menjalankan scheduler secara lokal. |
| `./vendor/bin/pint` | Merapikan format kode PHP. |

## Scheduler & Queue

Aplikasi memakai scheduler Laravel untuk beberapa tugas rutin, antara lain:

- Sinkronisasi otomatis ke Google Sheets (`sheets:auto-sync`)
- Menjaga dan memperbarui token Google Drive
- Health check dan heartbeat monitor jadwal
- Membersihkan token Sanctum kedaluwarsa dan model yang sudah tidak terpakai

Di server produksi, tambahkan cron berikut:

```cron
* * * * * cd /path/ke/jars && php artisan schedule:run >> /dev/null 2>&1
```

Pastikan juga worker queue berjalan (`php artisan queue:work`), misalnya lewat Supervisor.

## Testing

```bash
composer test
# atau
php artisan test

# Di Docker
docker compose exec jars-app php artisan test

# Cek tipe frontend
npm run type-check
```

## Struktur Proyek

```
app/
├── Http/Controllers/Web/   # Controller per modul (SK, SR, Gas In, Jalur, HSE, Approval, ...)
├── Models/                 # Model Eloquent
database/
├── migrations/
└── seeders/
docker/                     # Entrypoint Docker (dev & prod)
public/assets/              # Logo dan aset statis
resources/
├── js/
│   ├── shared/             # Komponen, composable, layout, dan util Vue yang dipakai bersama
│   └── domains/<domain>/   # Halaman Inertia per domain: pages, components, composables, services, types
└── views/                  # Blade: app.blade.php (root Inertia), halaman yang belum dimigrasi, template PDF
routes/
├── web.php                 # Rute aplikasi
└── console.php             # Command & jadwal
tests/                      # Feature & unit test
```

## Dokumentasi Tambahan

- [CONTRIBUTING.md](CONTRIBUTING.md): alur kerja tim, dari branch, Pull Request, sampai deploy
- [FRONTEND_MIGRATION.md](FRONTEND_MIGRATION.md): status migrasi Blade → Vue + Inertia dan pola memindahkan halaman
- [BACKEND_MIGRATION.md](BACKEND_MIGRATION.md): rencana arsitektur backend (Repository → Service → Controller, Form Request, Resource, format JSON standar)
- [README-Docker.txt](README-Docker.txt): setup Docker lokal dengan MySQL
- [USER_MANAGEMENT_GUIDE.md](USER_MANAGEMENT_GUIDE.md): manajemen pengguna multi-role
- [REIMPORT_GUIDE.md](REIMPORT_GUIDE.md): panduan re-import data
