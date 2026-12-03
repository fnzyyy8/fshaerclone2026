## Ringkasan

<!-- Apa yang diubah dan kenapa (1–3 kalimat). Tautkan issue jika ada. -->

## Jenis perubahan

- [ ] `feat`: fitur baru
- [ ] `fix`: perbaikan bug
- [ ] `docs`: dokumentasi
- [ ] `chore` / `ci`: dependency, konfigurasi, workflow, deploy

## Cara menguji

<!-- Langkah untuk reviewer, contoh: login sebagai sk001 → SK Form → upload foto → status berubah ke "Pending Review". -->

## Checklist

- [ ] Branch dibuat dari `main` terbaru
- [ ] `pint --dirty` sudah dijalankan untuk file PHP yang diubah
- [ ] `php artisan test` lulus di lokal
- [ ] `npm run build` berhasil (jika mengubah tampilan, CSS, atau JS)
- [ ] Halaman yang diubah sudah dicek di browser lokal
- [ ] Tidak ada password, token, `.env`, email pribadi, atau data pelanggan asli di perubahan ini

## Area yang perlu perhatian khusus

<!-- Centang yang tersentuh dan jelaskan di bawahnya. Kosongkan jika tidak ada. -->

- [ ] Migrasi database (`database/migrations/`)
- [ ] Workflow, deploy, atau Docker produksi (`.github/workflows/`, `scripts/deploy/`, `Dockerfile.prod`, `docker-compose.prod.yml`)
- [ ] Dependency baru atau upgrade (`composer.json`, `package.json`)
- [ ] Role, alur approval (Tracer/CGP), struktur folder Google Drive, atau kolom Google Sheets

<!-- Untuk migrasi: apa yang berubah, apakah data lama tetap aman, dan sudah diuji `migrate` → `migrate:rollback --step=1` → `migrate`? -->

## Screenshot

<!-- Untuk perubahan tampilan: sebelum dan sesudah. -->

## Catatan deploy

<!-- Langkah manual setelah deploy (mis. isi secret baru, jalankan command), atau "Tidak ada". -->

---
Panduan lengkap: [CONTRIBUTING.md](https://github.com/fnzyyy8/fshaerclone2026/blob/main/CONTRIBUTING.md)
