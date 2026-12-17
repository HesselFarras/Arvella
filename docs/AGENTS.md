# Guardrail Arvella

## Struktur dan sumber kebenaran
- Ikuti file, route, controller, model, dan komponen yang sudah ada. Jangan membuat struktur duplikat yang mengabaikan `resources/js`, `resources/css`, `resources/views`, `app`, `routes`, `database`, atau `tests`.
- Baca `docs/PRD_V4.0.md` dan `docs/SRS.md` saat mengubah perilaku produk; SRS menandai gap implementasi. Kode dan test tetap sumber kebenaran untuk status saat ini.
- Perubahan bertahap per modul; jangan gabungkan refactor besar tanpa kebutuhan.

## Guardrail WebRTC Duo
- Pertahankan `resources/js/duo.js`, `resources/views/duo.blade.php`, `resources/views/duo-guest.blade.php`.
- `#capture` hanya pemicu host. `shoot-start` membawa `startAt` dan `rounds: 4`; kedua sisi memakai waktu mulai yang sama.
- Pertahankan listener `duo-shoot` dan `duo-photo`; payload dapat berupa string JSON/object. Validasi tipe event dan slot foto `0..3`; cegah duplikasi slot serta dedup `startAt`.
- Serialisasi/pastikan tidak ada penumpukan request paralel ICE candidate. `pollDuo` harus menangani error jaringan sementara dan melanjutkan polling.
- Jangan mengubah protokol Duo tanpa regression test dan pemeriksaan alur host/guest.

## Privasi, scope, dan consent
- Jangan simpan foto/video pengunjung secara persisten di server/database, termasuk output editor dan print queue. Proses editor dengan HTML5 Canvas di browser. Aset desain event (frame/sponsor) bukan media pengunjung dan boleh disimpan.
- Radar wajib mutual consent; jangan buka kamera atau peer sebelum penerimaan eksplisit. Timeout persetujuan 20 detik.
- Pisahkan `scope = 'event'` dengan `event_session_id` dari `scope = 'global'`; jangan bocorkan kandidat/data antar event.
- Onboarding wajib nama tampilan, pernyataan usia ≥17 dan persetujuan privasi. Tegakkan `required|accepted` di backend dan perbarui semua callsite/test, termasuk session refresh/retry. Minta kamera hanya setelah aksi mulai.

## Implementasi dan verifikasi
- Ikuti Laravel Boost guidelines pada root `AGENTS.md`, aturan versi dependency aktual, dan skill terkait.
- Tambah/perbarui feature test untuk perilaku API dan failure mode yang berubah.
- Setelah perubahan backend PHP, jalankan Pint sesuai instruksi proyek; jalankan test relevan dan `npm run build` bila asset berubah. Jalankan `git diff --check` dan inspeksi diff/encoding sebelum selesai.
- Jangan menyatakan fitur production-ready tanpa verifikasi aktual.
