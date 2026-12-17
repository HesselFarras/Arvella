# PRD — Arvella v4.0

**Status:** baseline produk MVP  
**Tanggal:** 15 Desember 2026

## Ringkasan eksekutif
Arvella adalah photobooth web tanpa instalasi untuk event dan pengguna umum. Produk menggabungkan foto mandiri, sesi Duo privat jarak jauh, dan Radar Matching berbasis event/global dengan persetujuan sebelum kamera atau peer dibuka. Foto pengunjung diproses di browser dan tidak disimpan permanen di server.

## Target pengguna
- **Penyelenggara event:** membuat sesi, mengatur mode, frame dan sponsor, membagikan tautan/QR, melihat metrik agregat.
- **Pengunjung event:** masuk lewat QR/kode, memilih mode, berfoto sendiri atau menemukan partner dengan consent.
- **Pengguna umum:** memakai photobooth tunggal atau mengundang partner Duo dari jarak jauh.

## Ruang lingkup
### MVP fase 1
- Akses event/global tanpa akun pengunjung, nama tampilan, persetujuan usia minimal 17 tahun dan privasi.
- Single photobooth dengan kamera lokal, layout, gestur dan shutter manual.
- Duo Invite berkapasitas dua peserta; host-triggered empat ronde tersinkron.
- Radar dengan scope event (`event_session_id`) atau global, request/accept/decline, timeout 20 detik; kamera/peer baru dibuka sesudah mutual consent.
- Editor strip independen di browser, unduh PNG dan cetak browser.
- Dashboard event untuk mode, frame/sponsor, tautan/QR, metrik sederhana.
- Keluar, skip, blokir dan lapor; pemutusan kamera setelah empat jepretan.
- Tidak menyimpan foto/video pengunjung permanen.

### Fase 2
- Radar publik untuk layar panggung.
- Analitik mendalam pasca-event.
- Efek flash dan panduan pose.
- Thermal print melalui Web Bluetooth pada browser kompatibel.

## Alur pengguna
1. Pengunjung membuka URL/QR event atau halaman global, memasukkan nama tampilan, menyatakan usia ≥17 dan menyetujui privasi.
2. Memilih Single, Duo Invite, atau Radar pada scope yang tersedia.
3. Single: memilih layout, memberi izin kamera pada aksi mulai, memotret, mengedit dan mengunduh/cetak.
4. Duo Invite: host membuat room, berbagi tautan, guest bergabung; host memulai empat countdown bersama; kedua pihak menerima foto, mengedit secara terpisah, lalu mengunduh/cetak.
5. Radar: kandidat tanpa kamera aktif; request harus diterima dalam 20 detik sebelum koneksi media; sesi dapat dilaporkan/diblokir/ditinggalkan.
6. Admin membuat event, memilih mode, mengunggah aset desain, lalu membagikan QR/tautan.

## Kebutuhan fungsional
| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-01 | Isolasi data Radar dan sesi menurut `scope = 'event'` + `event_session_id` atau `scope = 'global'`; tidak boleh lintas event. | P0 |
| FR-02 | Dashboard admin mengelola event, mode, frame PNG, sponsor, QR/tautan, dan statistik sederhana dengan otorisasi pemilik. | P0 |
| FR-03 | Radar menampilkan kandidat tanpa kamera; mutual consent, timeout 20 detik, satu request aktif, dan jeda ulang 60 detik. | P0 |
| FR-04 | Duo Invite membuat room privat dengan maksimum dua peserta. | P0 |
| FR-05 | Single mode menyediakan sekurangnya tiga layout; kamera hanya diminta setelah aksi mulai. | P0 |
| FR-06 | Duo memakai `shoot-start` berisi `startAt` dan `rounds: 4`; kedua sisi menghitung mundur pada waktu sama, dapat membatalkan, dan mendukung fallback foto. | P0 |
| FR-07 | Gestur 5 jari memulai timer, 3 jari memotret; shutter manual tetap tersedia. | P0 |
| FR-08 | Editor HTML5 Canvas independen menyediakan frame, filter, stiker, pratinjau, ekspor PNG dan cetak browser. | P0 |
| FR-09 | Kontrol keluar/skip/blokir/lapor; kamera/peer terputus setelah empat jepretan atau sesi berakhir. | P0 |
| FR-10 | Catat metrik agregat anonim sesi, match, strip selesai/unduh; tanpa menyimpan foto/video pengunjung. | P1 |

## Metrik keberhasilan
- ≥90% pengunjung mencapai kamera dalam <45 detik dari QR.
- ≥60% request Radar diterima dan berlanjut sampai hasil strip.
- ≥95% koneksi Duo sukses di jaringan seluler dan Wi-Fi event.
- 100% request Radar yang ditolak/kedaluwarsa tidak membuka kamera atau peer.
- Nol foto/video pengunjung tersimpan persisten di server.

## Batasan produk
Aset desain admin boleh disimpan; foto/video pengunjung tidak. Thermal printing, radar panggung dan analitik mendalam bukan fase 1. PRD mendefinisikan sasaran; kesiapan aktual ditentukan oleh SRS dan tes, bukan oleh dokumen ini.
