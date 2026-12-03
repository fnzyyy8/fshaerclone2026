# Panduan Kontribusi JARS

Panduan ini untuk siapa pun yang mengubah kode JARS: cara menyiapkan lingkungan lokal, alur kerja dari branch sampai produksi, dan apa yang diperiksa sebelum perubahan di-merge.

> **Aturan utama:** semua perubahan masuk lewat **Pull Request** ke `main`. Jangan push langsung ke `main`: setiap merge ke `main` **otomatis di-deploy ke produksi**.

## Daftar Isi

- [Alur Singkat](#alur-singkat)
- [1. Setup Lokal (sekali)](#1-setup-lokal-sekali)
- [2. Alur Kerja Setiap Perubahan](#2-alur-kerja-setiap-perubahan)
- [3. Aturan Penting](#3-aturan-penting)
- [4. Yang Diperiksa CI](#4-yang-diperiksa-ci)
- [5. Review, Merge, dan Deploy (Maintainer)](#5-review-merge-dan-deploy-maintainer)
- [6. Konflik dan Migrasi Bersamaan](#6-konflik-dan-migrasi-bersamaan)
- [7. Jika CI Gagal](#7-jika-ci-gagal)

## Alur Singkat

```
Branch baru  →  Kerjakan & cek lokal  →  Push branch  →  Pull Request
     →  CI: Quality Gate + Build & Scan Image (tanpa deploy)
     →  Review & approve maintainer  →  Merge ke main
     →  CI lagi + push image  →  Persetujuan deploy  →  Deploy otomatis ke VPS
```

## 1. Setup Lokal (sekali)

Prasyarat: **Git** dan **Docker Desktop**.

```bash
git clone https://github.com/fnzyyy8/fshaerclone2026.git jars
cd jars
cp .env.example .env          # Windows PowerShell: copy .env.example .env
docker compose up -d --build
```

Start pertama butuh beberapa menit (install Composer & npm, migrasi). Setelah selesai:

| Layanan | Alamat |
| --- | --- |
| Aplikasi | http://localhost:8000 (hot reload aktif) |
| Login lokal | username `superadmin`, password `password123` |
| MySQL dari host | `127.0.0.1:3307`, database/user `jars`, password `jars_local_password` |

Akun dan password di atas **hanya untuk lokal**; seeder-nya tidak berjalan di produksi.

Buat database khusus test (sekali saja, test memakai database `aergas_testing`):

```bash
docker compose exec jars-db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS aergas_testing; GRANT ALL ON aergas_testing.* TO \"jars\"@\"%\";"'
```

Detail Docker lainnya ada di [README-Docker.txt](README-Docker.txt).

## 2. Alur Kerja Setiap Perubahan

### 2.1 Buat branch dari `main` terbaru

```bash
git switch main
git pull
git switch -c fix/nama-singkat-perubahan
```

| Awalan branch | Untuk |
| --- | --- |
| `feat/...` | Fitur baru |
| `fix/...` | Perbaikan bug |
| `docs/...` | Dokumentasi |
| `chore/...` | Dependency, konfigurasi, perawatan |
| `ci/...` | Workflow GitHub Actions dan deploy |

### 2.2 Cek lokal sebelum commit

Jalankan pengecekan yang sama dengan CI:

```bash
docker compose exec jars-app ./vendor/bin/pint --dirty   # rapikan format file PHP yang diubah
docker compose exec jars-app php artisan test            # semua test harus lulus
docker compose exec jars-app npm run build               # build aset harus berhasil
```

Untuk perubahan tampilan, buka halamannya di http://localhost:8000 dan pastikan tidak ada error di console browser.

### 2.3 Commit

Tambahkan file **satu per satu atau per folder**, jangan `git add .` (agar `.env` dan file lain tidak ikut):

```bash
git add app/Http/Controllers/Web/SkDataController.php resources/views/sk/
git status                      # pastikan hanya file yang dimaksud
git commit -m "fix(sk): perbaiki validasi foto SK"
```

Format pesan commit ([Conventional Commits](https://www.conventionalcommits.org/)), seperti yang sudah dipakai di repo ini:

```
<tipe>(<area>): <ringkasan singkat>
```

Contoh: `feat(jalur): tambah filter cluster`, `fix(isometric): ...`, `docs: ...`, `chore(deps): ...`, `ci(deploy): ...`. Satu commit untuk satu perubahan logis.

### 2.4 Push dan buka Pull Request

```bash
git push -u origin fix/nama-singkat-perubahan
```

Buka Pull Request ke `main` di GitHub. Template PR akan muncul otomatis: isi ringkasan, jenis perubahan, dan checklist-nya. Tunggu semua check hijau.

Untuk revisi dari review: commit di branch yang sama lalu `git push`; check berjalan ulang otomatis.

## 3. Aturan Penting

**Jangan pernah:**

- Push langsung ke `main` atau `git push --force` ke branch bersama.
- Mengedit file migrasi yang sudah ada di `main`. Perubahan skema **selalu** lewat migrasi baru.
- Membuat migrasi yang menghapus kolom/tabel berisi data tanpa dibahas dulu.
- Menyimpan password, token, API key, email pribadi, atau data pelanggan asli di kode, seeder, test, atau commit.
- Commit file `.env`, file backup database, atau dump SQL.

**Perlu dibahas dan direview ekstra** (sebutkan di PR):

| Area | Alasan |
| --- | --- |
| `database/migrations/` | Dijalankan otomatis di produksi saat deploy |
| `.github/workflows/`, `scripts/deploy/`, `Dockerfile.prod`, `docker-compose.prod.yml` | Mengatur build dan deploy produksi |
| `composer.json`, `package.json` | Dependency baru ikut ke produksi |
| Role, status approval (Tracer/CGP), struktur folder Google Drive, kolom Google Sheets | Data yang sedang berjalan bisa rusak |

**Migrasi yang aman:** tambah kolom baru sebagai `nullable` atau dengan `default`, sertakan `down()`, dan uji naik-turun di lokal:

```bash
docker compose exec jars-app php artisan migrate
docker compose exec jars-app php artisan migrate:rollback --step=1
docker compose exec jars-app php artisan migrate
```

## 4. Yang Diperiksa CI

Workflow: `.github/workflows/deploy.yml`.

| Job | Kapan | Isi |
| --- | --- | --- |
| **Quality Gate** | Setiap PR dan push ke `main` | Validasi `composer.json`, cek Blade, build Vite, Pint (file yang berubah di PR), PHPUnit dengan MySQL 8.4, test script deploy, `composer audit` & `npm audit` |
| **Build & Scan Docker Image** | Setiap PR dan push ke `main` | Build `Dockerfile.prod` dan scan Trivy (gagal jika ada kerentanan CRITICAL yang sudah ada perbaikannya). Di `main` image di-push ke GHCR dengan tag SHA commit |
| **Deploy to VPS** | Hanya push ke `main` | Backup database, migrasi, start container baru, health check; rollback otomatis jika health check gagal |

PR hanya bisa di-merge jika semua check hijau.

## 5. Review, Merge, dan Deploy (Maintainer)

1. **Review** tab *Files changed*. Perhatikan area di [Aturan Penting](#3-aturan-penting), terutama migrasi.
2. **Approve** (*Review changes → Approve*) lalu **Merge pull request** setelah check hijau.
3. **Setujui deploy:** tab *Actions* → run hasil merge → **Review deployments** → centang `production` → **Approve and deploy**.
4. **Pantau** step *Deploy to VPS via SSH*. Urutan normal:
   `Pulling image` → `Backing up database` → `Previous image saved as …:rollback` → `Starting new containers` → `Health check passed` → `DEPLOY_SUCCESS`
5. **Cek aplikasi** di https://aer.jargas-pgas.my.id.

Jika health check gagal, versi sebelumnya otomatis dinyalakan kembali (migrasi database tidak dibatalkan; backup ada di `backups/` di server). Untuk membatalkan perubahan yang sudah live, buat PR `git revert` dari commit merge-nya.

Jangan klik **Cancel workflow** saat job deploy sedang berjalan.

## 6. Konflik dan Migrasi Bersamaan

- Jika PR menampilkan *This branch is out-of-date*, perbarui branch:

  ```bash
  git switch fix/nama-singkat-perubahan
  git pull origin main
  # selesaikan konflik jika ada, lalu:
  git push
  ```

- Dua PR yang sama-sama berisi migrasi baru di-merge **satu per satu**: tunggu deploy PR pertama selesai sebelum merge yang kedua.

## 7. Jika CI Gagal

Klik **Details** pada check yang merah, lalu cari pesan error pertama.

| Gejala | Penyebab umum | Perbaikan |
| --- | --- | --- |
| *Code style (Pint)* gagal | Format file PHP yang diubah | `docker compose exec jars-app ./vendor/bin/pint --dirty`, commit, push |
| Test gagal, lulus di lokal | Data/seed atau konfigurasi beda | Jalankan `php artisan test` di lokal dan baca pesan test yang gagal |
| `Vite manifest not found` di lokal | Tidak ada build dan dev server mati | `docker compose exec jars-app npm run build` atau restart `jars-app` |
| *Dependency audit* gagal | Ada kerentanan di dependency | Update paket terkait (`composer update <paket>` / `npm update <paket>`) |
| *Vulnerability scan (Trivy)* gagal | Kerentanan CRITICAL di image | Laporkan ke maintainer; biasanya selesai dengan update base image |

Masih buntu? Tulis di PR: apa yang diubah, check mana yang gagal, dan potongan pesan error-nya.
