# Migrasi Frontend: Blade → Vue 3 + Inertia

Halaman web dipindahkan bertahap dari Blade + Alpine.js ke **Vue 3 + Inertia v3 + TypeScript**.
Selama migrasi, kedua jenis halaman berjalan berdampingan: halaman yang sudah dipindah dirender oleh Inertia,
sisanya tetap Blade dengan layout lama.

## Status per grup

Status: ✅ selesai · 🚧 sedang dikerjakan · ⬜ belum

| Grup | Domain (folder Blade) | Status | Catatan |
| --- | --- | --- | --- |
| 0 | Layout (sidebar, header) | ✅ | `shared/layouts/AppLayout.vue`; layout Blade tetap dipakai halaman yang belum pindah |
| 1 | notifications | ✅ | `domains/notifications` |
| 2 | projects, tasks, profile, modules | ✅ | `domains/{projects,tasks,profile,modules}` |
| 3 | admin, imports | ✅ | `domains/admin` (Users, Settings, Broadcasts, SyncSheets), `domains/imports`. `documents/*` tetap Blade (template PDF dompdf) |
| 4 | customers | ✅ | `domains/customers` (Index, Show, Form untuk tambah + edit). Kartu & modal tanda tangan BA jadi komponen bersama `shared/components/ba-signature` |
| 5 | sk, sr, gas-in | 🚧 | `domains/modules`: daftar, detail, buat, dan edit (RecordIndex/Show/Create/Edit) untuk ketiga modul. Editor isometrik pindah ke `IsometricEditor.vue` + `useIsometricEditor`. Sisa: Blade `index`/`show` lama dan `ba-signature-card`/`ba-signature-modal` belum dihapus |
| 6 | dashboard (+ maps-view), hse, reports, pilot-comparison | ⬜ | |
| 7 | approvals (tracer, cgp) | 🚧 | `domains/approvals`: dashboard (`ReviewDashboard`), daftar pelanggan (`ReviewCustomers`), dan review foto SK/SR/Gas In + BA (`PhotoReview`, props dari `Review/PhotoReviewPageService`) untuk tracer & CGP. Sisa: halaman `jalur-photos` dan `jalur/*` |
| 8 | jalur (+ jalur-maps-view) | ⬜ | `isometric-editor` sudah pindah ke Vue di grup 5 |
| 9 | auth (login, guest layout) | 🚧 | `domains/auth`: login (`Login.vue`, tanpa `AppLayout`). Sisa: `auth/signature-setup` |
| — | Pembersihan | ⬜ | Hapus layout Blade, komponen Blade yang tak terpakai, Alpine.js, dan `info/phpinfo.blade.php` |

Perbarui tabel ini di commit yang sama dengan pekerjaan grupnya.

## Struktur `resources/js`

```
resources/js/
├─ app.ts / inertia.ts        entry Vite; Inertia::render('<domain>/<Page>') → domains/<domain>/pages/<Page>.vue
├─ shared/                    dipakai banyak domain
│  ├─ components/             ui, form, photo, pdf, signature, ba-signature, broadcast
│  ├─ composables/            useToast, useConfirm, useListFilters, useDropdown, useBaSignature, ...
│  ├─ layouts/                AppLayout.vue + komponen header/sidebar
│  ├─ services/  types/  utils/
└─ domains/<domain>/
   ├─ pages/                  halaman Inertia (tipis: merangkai komponen)
   ├─ components/             komponen khusus domain
   ├─ composables/            state & aksi domain (mis. useCustomerForm)
   ├─ services/               panggilan endpoint JSON domain
   ├─ types/  utils/
```

Aturan:

- **Tanpa barrel file** (`index.ts` yang hanya re-export); import file `.vue` / `.ts` langsung.
- Domain boleh import `shared/`; `shared/` tidak import domain; antar-domain tidak saling import.
- Komponen UI pihak ketiga: Vuetify 4 (`shared/plugins/vuetify.ts`), di-import otomatis oleh
  `vite-plugin-vuetify`. Hanya `vuetify/styles/core` yang dimuat; utilitas tetap dari Tailwind.
- Sidebar dibangun di PHP (`app/Support/Navigation/SidebarNavigation.php`) dan dikirim sebagai shared prop `layout`.

## Pola memindahkan satu halaman

1. **Controller:** ganti `return view(...)` dengan `Inertia::render('<domain>/<Page>', [...])`.
   Kirim data yang sudah dipetakan (array), bukan model utuh.
2. **Endpoint JSON lama tetap dipertahankan** untuk pemanggil lain (aplikasi mobile, skrip). Jaga agar request
   Inertia tidak ikut dibalas JSON:
   ```php
   if ($request->expectsJson() && ! $request->inertia()) {
       return response()->json([...]);
   }
   ```
3. **Halaman Vue** di `domains/<domain>/pages/<Page>.vue`; judul layout lewat `setLayoutProps({ title })`.
   - Form: `useForm` Inertia (error validasi otomatis masuk `form.errors`).
   - Aksi JSON: helper `shared/utils/api.ts` (tidak melempar error; hasilnya `{ success, message, ... }`).
   - Daftar dengan filter: `useListFilters` (filter tersimpan di URL).
4. **Test:** ganti `assertSee` HTML dengan `assertInertia`:
   ```php
   ->assertInertia(fn (Assert $page) => $page->component('customers/Show', false)->where('can.manage', true));
   ```
5. **Hapus Blade-nya** setelah tidak ada lagi yang merujuk.
6. **Cek:** `npm run type-check`, `php artisan test`, `npm run build`, lalu buka halamannya di browser.
