# SRS — Arvella (disesuaikan dengan repository)

**Tanggal:** 15 Desember 2026  
**Status:** baseline kebutuhan dan pemetaan aktual; klaim fitur harus diverifikasi melalui test/browser.

## 1. Stack dan arsitektur
- Laravel / PHP, Blade, Vite; JavaScript dan CSS berada di `resources/js/` dan `resources/css/`.
- Duo: `RTCPeerConnection`, `RTCDataChannel`, STUN/TURN, signaling room melalui HTTP API dan polling.
- Single/editor: HTML5 Canvas untuk foto lokal, layout dan dekorasi.
- Backend memakai kontrak database Laravel yang ada. PostgreSQL/Supabase hanya integrasi sesuai konfigurasi/deployment modul; jangan menganggap Supabase Realtime sebagai signaling aktif tanpa bukti code/config.

## 2. Peta file utama
- JS: `resources/js/app.js` (onboarding/single/radar/dashboard wiring), `resources/js/duo.js` (room, signaling, polling), `resources/js/gesture.js`, `resources/js/bluetooth-printer.js`, `resources/js/thermal.js`.
- Views: `resources/views/duo.blade.php`, `duo-guest.blade.php`, `duo-room.blade.php`, `guest.blade.php`, `welcome.blade.php`, `access.blade.php`, `how-it-works.blade.php`, `privacy.blade.php`, `terms.blade.php`, `dashboard.blade.php`, `organizer.blade.php`, `operator.blade.php`, `reports.blade.php`.
- Backend: `routes/web.php` mendefinisikan halaman dan API prefix; `app/Http/Controllers/ApiController.php` menangani event/session, photo, radar, duo, print dan admin API. Migration/model terkait ada di `database/` dan `app/Models/`.

## 3. Kontrak endpoint yang tampak pada routes saat baseline
- `POST /api/duo/rooms`, `POST /api/duo/rooms/resolve`, `POST /api/duo/{token}/signal`, `GET /api/duo/{token}/state`, `POST /api/duo/{token}/report`, `DELETE /api/duo/{token}`.
- `GET /api/events/{eventCode}`, `GET /api/events/default`, `POST /api/events/{eventCode}/sessions`.
- `POST /api/sessions/{sessionId}/photo`, `GET /api/sessions/{sessionId}/photo` (signed), `DELETE /api/sessions/{sessionId}`, `POST /api/sessions/{sessionId}/interests`.
- Radar: `GET /api/radar/candidates`, `POST /api/radar/request`, `GET /api/radar/inbox`, `POST /api/radar/respond`, `POST /api/radar/cancel`.
- Print dan admin: `/api/sessions/{sessionId}/print`, status/queue, event CRUD, QR, frame, sponsor, booth, report, metrics. Periksa `routes/web.php` sebelum mengandalkan kontrak; route dapat berubah.

## 4. Kebutuhan fungsional dan keamanan
1. Semua sesi/matching membawa scope yang eksplisit: `scope = 'event'` mengikat `event_session_id`; `scope = 'global'` tidak boleh berbagi kandidat atau aset khusus event. Jangan mencampur keduanya.
2. Onboarding mengumpulkan nama tampilan, pernyataan usia ≥17 dan persetujuan privasi. Server harus menolak flag yang hilang/tidak diterima; session retry wajib meneruskan consent yang sama. Kamera tidak dibuka sebelum aksi mulai dan grant browser.
3. Duo room maksimum dua peserta. `#capture` hanya host; `shoot-start` membawa `startAt` dan `rounds: 4`; host/guest menjalankan countdown pada `startAt` sama. `duo-shoot` dan `duo-photo` menerima payload string JSON maupun object; foto harus bertipe benar dan slot 0..3 tervalidasi serta dideduplikasi. ICE POST tidak boleh menumpuk paralel; polling menangani error sementara dan lanjut.
4. Radar menampilkan kandidat tanpa membuka kamera atau peer. Request harus mendapat persetujuan eksplisit dalam 20 detik sebelum media peer dibuat. Implementasi menegakkan isolasi scope.
5. Hasil empat foto memiliki progres lokal/remote dan strip responsif. Editor lokal independen mendukung frame/filter/stiker, PNG dan dialog print.
6. Sediakan kontrol exit/skip/block/report; setelah empat foto selesai, media track dan peer diputus. Persyaratan ini belum dianggap terpenuhi hanya karena ada UI.
7. Zero persistent media: foto/video pengunjung tidak dikirim/disimpan di server atau database, termasuk decorated output, print queue atau cache. Aset frame/sponsor admin boleh disimpan. Kontrak foto/print saat ini masih memiliki endpoint upload/queue; ini gap kritis yang harus dimigrasikan sebagai satu perubahan kontrak sebelum klaim zero-storage.

## 5. Persyaratan nonfungsional
- HTTPS untuk kamera, permission kamera diminta saat aksi eksplisit.
- Otorisasi sesi berbasis token, validasi input, rate limiting, event owner authorization, output escaping.
- UI mobile/desktop responsif, status error terbaca, aksesibilitas label/aria-live untuk progres.
- Test endpoint untuk valid/invalid consent, scope isolation, mutual consent dan room capacity; test Duo untuk signaling, dedup, slot foto, polling dan disconnect.

## 6. Status aktual yang terverifikasi dari kode saat penyusunan
- Session endpoint saat ini memvalidasi `mode` dan `display_name`, tetapi **belum** memvalidasi `consent_age`/`consent_privacy`.
- `resources/js/app.js` membuat session pada onboarding, saat start capture tanpa sesi tersimpan, dan jalur retry token; payload-payload ini harus diperbarui bersama test sebelum validasi required diaktifkan.
- `ApiController::photo()` menyimpan media foto ke disk dan membuat URL foto; ada API print/queue. Karena itu zero persistent media belum dipenuhi.
- Duo baseline memiliki host-triggered work di commit `2f2b927`; perubahan selanjutnya harus mempertahankan perilaku tersebut dan menjalankan test Duo yang tersedia.
- Detail mutual consent, kapasitas 2, retensi, browser rendering dan auto-disconnect perlu diverifikasi endpoint/test aktual sebelum rilis; spesifikasi target bukan bukti implementasi.

## 7. Verifikasi rilis
Jalankan feature test terkait, `vendor/bin/pint --test --format agent`, `npm run build`, `git diff --check`, dan QA dua browser termasuk mobile. Jangan nyatakan production-ready selama zero-media storage, consent backend, isolasi scope, serta gap moderasi/disconnect belum tertutup.
