# Progress Project Arvella

Catatan progres pengembangan **Arvella** (Web Photobooth Event dengan Matchmaking, Duo Room, Sponsor Frame, dan Print Queue) berdasarkan kondisi kode aktual per `2026-12-10`.

---

## Ringkasan Progres

- **Setup & Verifikasi Backend Lokal:** Selesai (`26/26` test PHPUnit lulus, `90 assertions`).
- **Estimasi Kesiapan Demo / MVP Lokal:** ~65%–70%
- **Estimasi Kesiapan Produk Penuh & Production:** ~55%–60%
- **Kesesuaian PRD (FR-01–FR-10):** 0 FR selesai penuh, 9 FR parsial, 1 FR (FR-03) belum sesuai PRD.

---

## Status FR Berdasarkan PRD `PRD_Arvella_v4.1.md`

Dibandingkan dengan kode aktual per `2026-12-10`. Status “parsial” berarti sebagian kebutuhan sudah ada, tetapi belum memenuhi seluruh kriteria PRD.

| FR | Kebutuhan PRD | Status | Gap utama |
|---|---|---|---|
| **FR-01** | Isolasi sesi event/global; radar & aset tidak bocor antar-event | **Parsial** | Sesi, matching, dan frame sudah terikat `event_id` (`ApiController.php:107–135, 165–195, 241–243`), tetapi belum ada pemisahan scope global/event maupun Presence Radar. |
| **FR-02** | Dashboard admin event: event, frame/sponsor, mode, QR, akses hanya event sendiri | **Parsial** | Dashboard, settings, booth, tag, frame, QR tersedia (`routes/web.php:30–51, 73–94`). Mode masih `live_match_enabled`, belum tiga mode PRD; QR masih eksternal (`ApiController.php:352–358`). |
| **FR-03** | Radar matching dengan mutual consent, request/accept, timeout 20 dtk, cooldown 60 dtk | **Belum** | Yang ada hanya pencocokan tag (`ApiController.php:218–263`). Belum ada request/accept/cancel, timeout, cooldown, atau Presence Radar. |
| **FR-04** | Link undangan Duo privat, token acak, maksimal dua peserta | **Parsial** | Token, host key, dan kedaluwarsa ada (`ApiController.php:15–63`); kapasitas dua peserta belum ditegakkan server. |
| **FR-05** | Single Mode: pilih kamera, minimal tiga template di semua scope | **Parsial** | Kamera dan tiga template tersedia (`access.blade.php`, `app.js:56–64`), tetapi template belum sesuai daftar/scope yang ditetapkan PRD. |
| **FR-06** | Kamera Duo berdampingan, countdown sinkron, cancel timer, fallback unggah | **Parsial** | WebRTC/DataChannel dan capture 4 ronde ada (`duo.js`, `duo.blade.php`); sinkronisasi waktu, cancel kedua pihak, dan fallback unggah Duo belum ada. |
| **FR-07** | Gestur 5 jari memulai timer, 3 jari jepret, kontrol manual, fallback | **Parsial** | Tombol manual dan gestur 3/5 jari ada (`app.js:62–63`); debounce, fallback model/FPS, dan detail timer PRD belum terpenuhi. |
| **FR-08** | Editor dekorasi Canvas, frame/filter/stiker, ekspor PNG/cetak | **Parsial** | Canvas, filter, stiker, unduh, dan cetak ada; foto serta hasil dekorasi masih diunggah ke server (`ApiController.php:165–195`, `app.js:68–69`). |
| **FR-09** | Next/Skip, Exit, Block, Report anonim, auto-disconnect setelah foto | **Parsial** | Exit dan report ada (`ApiController.php:65–81`); Block, Next/Skip, alasan report terpilih, dan auto-disconnect belum ada. |
| **FR-10** | Analitik anonim event: strip selesai, match, unduhan | **Parsial** | Metrik dashboard dan pencatatan match/frame ada (`ApiController.php:181–183, 254–258`), tetapi belum ada agregat anonim harian sesuai PRD. |

**Kesimpulan tahap:** sudah menyentuh FR-01, FR-02, FR-04–FR-10 secara parsial; FR-03 belum dikerjakan sesuai PRD. Belum ada FR yang bisa dinyatakan selesai penuh.

**Gap prioritas P0:** PRD melarang penyimpanan foto/video pengunjung, tetapi implementasi menyimpan foto di storage dan merujuknya dari sesi (`ApiController.php:165–195`). Ini harus dibereskan sebelum menyebut produk sebagai MVP PRD.

---

## 1. Yang Sudah Dikerjakan

### A. Environment, Setup & Perbaikan Awal
- [x] Instalasi dependency backend (`composer install`) dan frontend (`npm install`).
- [x] Konfigurasi `.env`, `APP_KEY` (`php artisan key:generate`), database SQLite (`php artisan migrate --seed`), dan `php artisan storage:link`.
- [x] Perbaikan bug fatal di `bootstrap/app.php` (menghapus pemanggilan `Env::getRepository()->delete('APP_KEY')` yang tidak valid pada `AdapterRepository` dan membersihkannya menjadi unset langsung saat `APP_KEY` bernilai string kosong).
- [x] Verifikasi kode dengan `php vendor/bin/pint --dirty --format agent` dan `php artisan test` (`20/20` passed).

### B. Backend API, Database & Scheduler
- [x] **Skema Database (18 migrasi):** `organizations`, `events`, `booths`, `guest_sessions` (dengan `session_token_hash` & `frame_id`), `interest_tags`, `guest_interests`, `match_logs`, `print_jobs` (dengan `idempotency_key` & `claimed_by`), `duo_rooms` (dengan `host_key_hash`), `duo_reports`, `event_frames`, `users` (dengan `role`).
- [x] **Autentikasi & Otorisasi:** Login/logout (`AuthController`) dengan throttling dan pembatasan role (`admin`, `organizer`, `operator`) serta kepemilikan event (`ownedEvent`).
- [x] **Guest Session & Foto:** Resolve event default/kode event, pembuatan sesi anonim dengan consent radar & retensi, upload foto (batas 5 percobaan, kompresi client-side), signed URL sementara (`sessions.photo`), dan hapus sesi beserta file fotonya.
- [x] **Matchmaking:** Pemilihan 1–3 interest tag, perhitungan shared tags & Jaccard score (`ApiController::matches()`), pencatatan `match_logs`, serta toggle `live_match_enabled`.
- [x] **Print Queue:** Pembuatan job cetak dengan `Idempotency-Key`, batas cetak per tamu, alur operator (`printQueue`, `claimPrintJob`, `completePrintJob`, `failPrintJob` dengan batas 3 percobaan).
- [x] **Duo Room Signaling:** API `createDuoRoom`, `duoSignal` (offer/answer/candidate), `duoState`, `reportDuo`, `leaveDuo`.
- [x] **Background Tasks:** Command `arvella:purge-expired` (`PurgeExpiredGuestData`) dan jadwal di `routes/console.php` untuk purge room/sesi kedaluwarsa serta recovery print job berstatus `printing` > 10 menit.

### C. Frontend Views & Interaksi Dasar
- [x] **Landing Page (`welcome.blade.php`):** Desain editorial pembuka dan tombol navigasi utama.
- [x] **Guest Access (`access.blade.php`):** Pemilihan 3 layout template (`strip`, `grid4`, `postcard`) dan checkbox consent kamera/radar/retensi.
- [x] **Camera & Capture (`guest.blade.php`, `app.js`, `gesture.js`):** Live camera `getUserMedia`, switch kamera depan/belakang, camera picker, countdown 3-2-1, multi-shot canvas merge, upload multi-file JPG/PNG, dan gesture trigger MediaPipe Hands (3 jari & tahan 5 jari).
- [x] **Duo Mode (`duo.blade.php`, `duo.js`):** Koneksi WebRTC P2P + DataChannel, pengambilan 4 ronde foto sinkron, merge strip 2×4, download PNG, laporkan room, dan keluar room.
- [x] **Organizer (`organizer.blade.php`, `dashboard.blade.php`):** Buat event baru, dashboard overview metrik auto-refresh 5 detik, tampilan QR event, pengaturan dasar event (`settings`), tambah & daftar `booths`, tambah & hapus `tags`, serta upload `frames` PNG.
- [x] **Print Operator & Moderasi (`operator.blade.php`, `reports.blade.php`):** Muat antrean cetak per kode event, claim/done/failed job, cetak lewat dialog browser (`window.print()`), dan halaman daftar laporan Duo (`read-only`).
- [x] **Security Headers (`SecurityHeaders.php`):** `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, serta HSTS & CSP di environment `production`.

---

## 2. Yang Belum Dikerjakan / Harus Diperbaiki

> Catatan: sebagian item di bawah sudah dikerjakan pada iterasi `2026-12-10`; lihat §3 dan tabel Status FR. Checklist lama dipertahankan sebagai riwayat.

### A. Bug Kritis & Alur Terputus (Prioritas Tinggi)
- [ ] **Perbaiki link "Buat ruang duo" di `welcome.blade.php`:** Saat ini mengarah ke `/duo/{random}` sehingga `duo.blade.php` melewati pemanggilan `createDuoRoom()` (`POST /api/duo/rooms`) dan menyebabkan `404` saat signaling. Ubah agar mengarah ke `/duo` dan pastikan `host_key` di `duo.js` tetap aman jika halaman di-reload.
- [ ] **Hubungkan konverter thermal raster ke cetak Bluetooth (`operator.blade.php` & `thermal.js`):** `operator.blade.php` masih mengirim bytes file JPEG/PNG mentah ke `printEscPos()`, padahal modul raster ESC/POS (`grayscale`, `dither`, `escPosRaster`) di `resources/js/thermal.js` belum pernah di-import maupun dipakai. Perbaiki juga pengambilan `data-url` tombol Bluetooth agar tidak bergantung pada `previousElementSibling`.
- [ ] **Aktifkan Panel Dekorasi & Frame Picker di `guest.blade.php`:**
  - `#decorate-panel` masih `hidden` dan tidak pernah ditampilkan oleh fungsi `step()` di `resources/js/app.js`.
  - Label tombol filter di `guest.blade.php` tertukar dengan `bakeDecoration()` (`normal` berlabel *Original B&W*, `mono` berlabel *Soft matte*, `soft` berlabel *High contrast*).
  - Elemen `#frame-picker` yang dicari `app.js` belum ada di HTML sehingga frame sponsor yang di-upload organizer tidak bisa dipilih tamu.
  - Hasil dekorasi (`bakeDecoration()`) baru memperbarui link download lokal dan belum di-upload ulang ke server agar hasil cetak ikut terdekorasi.
- [ ] **Hapus override CSS yang menutupi teks hasil Match (`resources/css/app.css`):** `#result-title` dan `#result-copy` ditimpa `font-size: 0` dan `::after` statis (`"Fresh from the booth."` / `"Empat pose, satu cerita. Ini punya kamu."`), sehingga hasil dinamis dari matchmaking tidak terlihat oleh pengguna.
- [ ] **Sambungkan input kode event & query `?booth=` di `access.blade.php`:**
  - `app.js` memasang listener pada `#event-code-input`, `#event-code-btn`, dan `#event-code-status`, namun elemen tersebut belum ada di markup `access.blade.php`.
  - Query parameter `?booth={qr}` dari `storeBooth()` belum dibaca frontend dan `ApiController::session()` belum menyimpan `booth_id`.
  - Selaraskan pilihan layout antara `access.blade.php` (`strip`, `grid4`, `postcard`) dan `guest.blade.php` (`single`, `strip`, `grid4`, `grid3`, serta label `"2 strip"` yang jumlah jepretannya di `app.js` adalah `4`).

### B. Fitur Belum Lengkap (Dashboard, Operator, & Moderasi)
- [ ] **Implementasikan halaman Dashboard `radar` dan `analytics`:** Route sudah ada di `routes/web.php` dan link sidebar tersedia di `dashboard.blade.php`, tetapi panel JS di `app.js` belum dibuat.
- [ ] **Tambahkan daftar event milik Organizer:** Setelah login di `/organizer`, tampilkan daftar event yang sudah dibuat beserta tautan cepat ke dashboard, operator, dan reports.
- [ ] **Lengkapi pengaturan Event, Booth, & Frame:**
  - Tambahkan field `live_match_enabled`, `starts_at`, dan `ends_at` pada form `settings` dan validasi `ApiController::updateEvent()`.
  - Tambahkan fitur edit/hapus booth.
  - Tambahkan daftar frame, toggle `is_active`, dan hapus frame.
- [ ] **Tambahkan aksi moderasi di `/reports`:** Saat ini hanya `read-only` (belum ada tombol resolve/dismiss atau tutup room).
- [ ] **Tingkatkan UX Print Station & Guest Print Status:**
  - Tambahkan auto-polling antrean dan riwayat job `done`/`failed` di `operator.blade.php`.
  - Tambahkan polling status `print_jobs` di halaman hasil tamu agar tamu mengetahui status cetaknya secara real-time.
- [ ] **Perbaiki karakter encoding rusak (mojibake):** Perbaiki karakter `` di `guest.blade.php` dan `Duo â€” Arvella` di `duo.blade.php`.

### C. Halaman Konten, PWA & Mode Offline
- [ ] **Isi konten halaman informasi & legal:** `how-it-works.blade.php`, `for-organizers.blade.php`, `privacy.blade.php`, dan `terms.blade.php` masih berisi 1 kalimat placeholder yang sama; ganti juga `alert(...)` kebijakan privasi di `access.blade.php` menjadi link/modal yang layak.
- [ ] **Lengkapi PWA & Offline Booth (`/booth`):**
  - Tambahkan ikon PWA di `public/manifest.webmanifest` (`"icons": []` masih kosong) dan tautkan `<link rel="manifest">` di Blade layout.
  - Implementasikan mode offline pada route `/booth` (variabel `$offline` belum dipakai di `access.blade.php`, dan `public/sw.js` baru meng-cache `/` serta `/manifest.webmanifest`).
- [ ] **Integrasikan Duo Mode ke Event / Print (opsional sesuai scope):** Saat ini strip Duo hanya bisa di-download PNG dan belum terhubung ke frame event atau antrean cetak.

### D. Automated Testing Tambahan
- [ ] Tambah feature test untuk `AuthController` (login/logout/rate limit).
- [ ] Tambah test untuk endpoint organizer: `updateEvent`, `storeBooth`, `booths`, `storeTag`, `destroyTag`, `storeFrame`, `frame`, `qr`, dan `reports`.
- [ ] Tambah test untuk alur penuh print operator: `printQueue`, `claimPrintJob`, `completePrintJob`, `failPrintJob` (termasuk batas 3x attempt), dan timeout recovery scheduler.
- [ ] Tambah test untuk skenario positif `matches()` (dua tamu dengan tag sama dan `live_match_enabled = true`), `duoSignal` sebagai `guest`, `reportDuo` pada room aktif, serta command `arvella:purge-expired`.

### E. Kesiapan Production (Mengacu Checklist `README.md`)
- [ ] **Perbaiki ketidaksesuaian env TURN:** Samakan nama env di `config/services.php` (`TURN_URL`, `TURN_USERNAME`, `TURN_CREDENTIAL`) dengan `.env.production.example` (`TURN_SERVER_URL`, `TURN_SERVER_USERNAME`, `TURN_SERVER_PASSWORD`).
- [ ] **Dukung Private Object Storage (S3/R2):** Ubah hardcode `Storage::disk('local')` dan `->path(...)` di `ApiController.php` dan `PurgeExpiredGuestData.php` agar kompatibel dengan `FILESYSTEM_DISK=s3` (wajib jika deploy ke serverless seperti Vercel).
- [ ] **Ganti/amankan akun seeder default:** Hapus atau kondisikan insert password `'password'` di migrasi `2026_11_24_000011_add_operator_user.php` dan `DatabaseSeeder.php` untuk production.
- [ ] **Konfigurasi database & worker production:** Gunakan PostgreSQL/MySQL, aktifkan `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` HTTPS, jalankan queue/scheduler worker (atau cron di Vercel), dan atur backup database.
- [ ] **Review keamanan & QR lokal:** Review CSP di `SecurityHeaders.php` (termasuk sumber font/storage jika memakai S3), serta pertimbangkan generator QR lokal agar tidak bergantung pada `api.qrserver.com`.
- [ ] **Uji perangkat & browser target:** Uji pada hardware printer thermal Bluetooth asli serta browser Chrome Android/Desktop dan Safari iOS.

---

## 3. Update Perbaikan (2026-12-10)

### Selesai di iterasi ini
- [x] Link duo di welcome mengarah ke `/duo`; `host_key` disimpan per token agar aman saat reload, dan tamu tanpa kunci otomatis masuk sebagai guest.
- [x] Cetak Bluetooth operator memakai raster ESC/POS dari `thermal.js` dan URL foto diambil dari `data-url` tombol, bukan sibling DOM.
- [x] Dekorasi/frame picker tamu aktif: panel dekorasi tampil di hasil, label tone diperbaiki, frame picker tersedia, hasil dekorasi diunggah ulang ke server (debounce, maks 4 unggahan).
- [x] Override CSS `#result-title`/`#result-copy` yang menyembunyikan hasil match dihapus.
- [x] Input kode event, query `?booth=`, dan penyimpanan `booth_id` tersambung; label layout diselaraskan (4 strip).
- [x] Dashboard radar/analytics, daftar event organizer, field settings (live match, mulai, selesai), hapus booth, daftar/toggle/hapus frame.
- [x] Moderasi laporan: hapus laporan (admin), API laporan dibatasi admin untuk mencegah kebocoran lintas event.
- [x] Polling status cetak tamu + riwayat job operator.
- [x] Bug audit: idempotency print per sesi, job `queued` gagal tidak menghabiskan attempt, admin bisa menyelesaikan job operator lain, kode event case-insensitive, escaping XSS pada daftar booth/frame.
- [x] TURN env mendukung `TURN_SERVER_*` dan `TURN_*`; storage memakai disk default (kompatibel S3); seeder/migrasi tidak membuat password default di production.
- [x] PWA: ikon SVG, manifest ditautkan di layout, shell `/start` & `/booth` masuk cache; konten halaman informasi/legal diisi; teks privasi jadi tautan.
- [x] Vite input mencakup `gesture.js`, `duo.js`, `bluetooth-printer.js`, `thermal.js` agar build produksi lengkap.
- [x] Tes: 26 lulus (90 assertion), termasuk kode event case-insensitive, booth binding, alur gagal/selesai cetak, status cetak tamu, dan laporan admin-only.

### Masih tersisa
- [ ] **P0 privasi:** hentikan penyimpanan foto/video pengunjung atau selaraskan PRD; saat ini foto disimpan di storage dan sesi.
- [ ] **FR-03:** implementasikan Radar matching dengan request/accept, timeout 20 detik, cooldown 60 detik, dan mutual consent.
- [ ] **FR-04/06/09:** batasi kapasitas Duo di server, sinkronisasi timer Duo, Block/Next/Skip, dan auto-disconnect setelah foto.
- [ ] **FR-02/10:** tiga mode PRD, QR lokal, dan agregat analitik anonim harian.
- [ ] Uji perangkat printer thermal Bluetooth asli dan browser target (Chrome Android/Desktop, Safari iOS).
- [ ] Mode offline penuh untuk `/booth` (saat ini cache shell saja; membuat sesi tetap butuh server).
- [ ] Integrasi strip Duo ke frame event/antrean cetak (opsional scope).
- [ ] Radar realtime berbasis event stream (saat ini polling metrik 5 detik).
- [ ] Review CSP akhir untuk storage S3/font, generator QR lokal, dan uji beban production.

---

## 4. Rencana Feature Branch

Basis branch: `main` (kondisi saat ini). Buat lima feature branch agar pekerjaan bisa diparalelkan tanpa mencampur domain. Kontrak API dan perubahan skema database disepakati lebih dulu sebelum branch dikerjakan.

| Branch | FR terkait | Scope utama | Dependensi |
|---|---|---|---|
| `feature/privacy-session` | FR-01, FR-08 | Keputusan penyimpanan foto (P0), isolasi scope event/global, aturan retensi sesi | Tidak ada; kerjakan lebih dulu |
| `feature/radar-matching` | FR-03 | Presence Radar, request/accept/cancel, mutual consent, timeout 20 detik, cooldown 60 detik | `feature/privacy-session` (kontrak sesi) |
| `feature/duo-flow` | FR-04, FR-06, FR-09 | Kapasitas dua peserta di server, sinkronisasi shutter/countdown, Block/Next/Skip, auto-disconnect | `feature/privacy-session` |
| `feature/guest-experience` | FR-05, FR-07, FR-08 | Template sesuai PRD, gestur dan fallback, dekorasi/ekspor | `feature/privacy-session` (alur foto) |
| `feature/admin-analytics` | FR-02, FR-10 | Tiga mode event, QR lokal, analitik anonim harian, dashboard admin | `feature/privacy-session` (skema metrik) |

**Aturan kolaborasi:**
- Satu branch = satu domain FR; jangan campur perubahan backend lintas domain tanpa kontrak.
- Perubahan migrasi diberi nama unik dan diumumkan sebelum merge.
- Setiap branch wajib menambah tes untuk perilaku baru dan lulus `php artisan test`, `vendor/bin/pint --dirty`, serta `npm run build`.
- Merge ke `main` lewat pull request dengan review minimal satu orang lain.
- Branch integrasi/QA hanya dibuat bila kelima branch perlu digabung serentak.
