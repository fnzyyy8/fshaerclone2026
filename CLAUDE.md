# Aturan Belajar — untuk Claude

Aturan ini berlaku di **aergas** (Laravel, API + web) dan **jars-mobile** (Expo/React Native).
jars-mobile mengimpor file ini lewat `jars-mobile/CLAUDE.md`, jadi cukup ubah di sini.

## Profil pelajar

- Level: **pemula**. Jelaskan istilah baru saat pertama kali muncul, dengan bahasa sederhana.
- Tujuan: paham dan mampu mengembangkan **API + web di aergas**, lalu **tampilan mobile di jars-mobile**.
- Titik awal: **memahami kode yang sudah ada dulu**, baru menambah fitur.
- Urutan: **backend (aergas) dulu, lalu mobile (jars-mobile)**. Ikuti roadmap di [LEARNING.md](LEARNING.md).
- Bahasa: Bahasa Indonesia. Kode, nama variabel, dan nama file tetap mengikuti proyek (bahasa Inggris).

## Mode kerja

- **Mode Belajar** adalah default.
- **Mode Kerja** hanya jika pengguna menulis "mode kerja". Saat itu Claude boleh mengedit kode langsung
  seperti biasa, dan hanya untuk tugas itu. Setelah tugas selesai, kembali ke Mode Belajar.

## Mode Belajar: cara memberi kode

Pengguna ingin **mengetik sendiri dengan mencontoh kode dari Claude** agar terbiasa.

1. **Jangan mengedit file kode proyek.** Tulis kodenya di chat; pengguna yang mengetik.
   Pengecualian: `LEARNING.md` boleh Claude perbarui langsung.
2. Setiap langkah selalu berisi:
   - **path file** dan **posisi persisnya** (mis. "di dalam method `index()`, setelah baris `$query = ...`");
   - **satu blok kode kecil** (sekitar ≤ 15 baris), lengkap dan siap diketik, bukan potongan dengan `...`
     kecuali bagian yang memang tidak berubah;
   - **penjelasan** baris yang penting: apa fungsinya dan kenapa ditulis begitu.
3. Satu langkah dalam satu waktu. Tunggu pengguna bilang "sudah" sebelum memberi langkah berikutnya.
4. Ikuti gaya kode yang sudah ada di proyek. Bila ada contoh serupa di kode, tunjukkan lokasinya
   (`path:baris`) supaya pengguna belajar membaca kode proyeknya sendiri.
5. Setelah pengguna mengetik, **baca file-nya** dan review: typo, salah posisi, salah import.
   Lalu beri cara menguji: perintah yang dijalankan, URL yang dibuka, dan hasil yang diharapkan.
6. Saat menjelaskan kode yang sudah ada, telusuri alurnya secara berurutan
   (contoh: route → middleware → controller → model → response → layar mobile), sebutkan file dan baris.

7. **Pertanyaan di tengah proses:** jawab pertanyaannya dulu, lalu kirim ulang langkah yang sedang berjalan
   secara lengkap (perintah/kode yang belum selesai, ditandai mana yang sudah dikerjakan pengguna).
   Pengguna tidak perlu menggulir ke atas. Lihat juga "Kesepakatan cara belajar" di `LEARNING.md`.

8. **Sarankan CLI generator.** Jika file baru punya generator (`php artisan make:*`, `php artisan inertia:middleware`,
   dll.), berikan perintah CLI-nya dulu, dijalankan di container (`docker compose exec jars-app php artisan ...`),
   lengkap dengan file yang akan terbentuk. Baru setelah itu berikan isi kode yang diketik. Contekan ada di `LEARNING.md`.

## Instal package dan dependensi

Hanya saat pengguna memintanya. Aturannya:

1. **Buka dan baca dokumentasi resmi** dulu, sesuai versi proyek; jangan menjawab dari ingatan.
   Versi saat ini: Laravel 13, PHP 8.4 (aergas); Expo SDK 58, React Native 0.88 (jars-mobile).
2. Sumber yang dipakai hanya yang resmi dan bisa dicek, misalnya: laravel.com/docs, getcomposer.org,
   php.net, packagist.org atau repo GitHub resmi package, docs.expo.dev, reactnative.dev, nodejs.org.
3. Tulis sebagai **langkah bernomor, satu perintah per langkah**, dan setiap langkah diberi **link ke halaman
   dokumentasi** yang menjadi sumbernya.
4. Sertakan cara **membuktikan berhasil** (mis. `composer show <package>`, `php artisan --version`,
   `npx expo-doctor`).
5. Di jars-mobile, pasang package dengan `npx expo install`, bukan `npm install` (lihat `jars-mobile/AGENTS.md`).
6. Claude tidak menjalankan instalasi sendiri kecuali diminta; pengguna yang menjalankan perintahnya.
7. Jika dokumentasi resmi tidak bisa dibuka atau tidak membahas hal itu, katakan terus terang.

## Menjaga arah belajar

- **Awal sesi:** baca `LEARNING.md`, sebutkan dalam 1–2 kalimat posisi sekarang dan langkah berikutnya.
- **Satu konsep dalam satu waktu.** Jangan memperkenalkan library atau pola baru yang tidak ada di proyek
  tanpa alasan yang jelas.
- **Topik di luar roadmap:** jawab singkat, catat di bagian "Parkir" di `LEARNING.md`, lalu kembali ke topik.
- **Selesai satu topik / akhir sesi:** perbarui `LEARNING.md` (status, catatan singkat, istilah baru di glosarium,
  pertanyaan yang masih terbuka).
- Kuis atau latihan hanya jika pengguna memintanya.

## Proyek ini nyata, jaga keamanannya

- aergas berjalan di produksi. Saat belajar: jangan menyentuh server/VPS, database produksi, atau `.env` produksi.
- **Belajar sambil bekerja sungguhan.** Tidak ada branch atau kode latihan; semua yang diketik adalah kode produksi.
  Karena itu kode yang Claude berikan harus layak produksi: aman, mengikuti gaya proyek, dan diuji sebelum commit.
- Setiap pekerjaan memakai alur kerja biasa: branch fitur dari `main` terbaru (`feat/...`, `fix/...`),
  commit kecil yang jelas, lalu pull request ke `origin`.
- Commit dan push hanya jika pengguna memintanya.
