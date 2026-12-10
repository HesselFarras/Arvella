# Product Requirements Document (PRD)
## Arvella: Web Photobooth & Event Interaction Platform

**Versi Dokumen:** 4.1  
**Tanggal:** 10 Desember 2026  
**Status:** Final Baseline untuk Pengembangan MVP (revisi dari v4.0)  

### Riwayat Revisi

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 4.0 | 9 Des 2026 | Baseline awal MVP. |
| 4.1 | 10 Des 2026 | (1) Minimal 3 *template* layout dijamin tersedia di semua *scope* (Global & Event). (2) Aturan Request/Accept dipertegas: timeout, satu request aktif, jeda ulang. (3) Blokir dan Laporkan didefinisikan perilakunya. (4) Perilaku saat lawan terputus, event berakhir, dan pembatalan hitung mundur ditegaskan. (5) Analitik: MVP hanya pencatatan + penghitung sederhana; dashboard mendalam tetap Fase 2. (6) Cetak thermal via Web Bluetooth dipindah ke Fase 2. (7) Penegasan: aset desain admin boleh disimpan; foto/video pengunjung tidak. (8) Ditambah FR-11 (Otorisasi Akses Sesi). |

---

## 1. Ringkasan Eksekutif
**Arvella** adalah platform **web photobooth** berbasis browser (tanpa instalasi aplikasi dan tanpa wajib akun bagi pengunjung) yang dirancang untuk menciptakan interaksi sosial nyata maupun jarak jauh melalui aktivitas berfoto bersama.

Berbeda dari web photobooth biasa yang hanya berfokus pada foto mandiri, Arvella memiliki **nilai jual utama (selling point) B2B untuk penyelenggara acara (event organizer/brand)** melalui **Event Session** yang terisolasi dan **Dashboard Admin Event**. Penyelenggara event dapat menyewa Arvella untuk mendesain bingkai/tema sesuai identitas acara, lalu pengunjung acara dapat memindai QR Event untuk berfoto sendiri (**Single Mode**), mengundang teman (**Duo Invite Link**), atau mencari pasangan foto sesama pengunjung acara melalui **Radar Matching** dengan mekanisme **persetujuan di awal (*mutual consent*)**. Selain untuk event, platform ini tetap dapat diakses secara umum untuk kebutuhan **photo matching maupun foto bersama jarak jauh**.

---

## 2. Latar Belakang Masalah & Peluang Pasar
1. **Minimnya Interaksi Organik di Event:** Pengunjung pameran, festival, maupun acara kampus sering kali datang sendiri atau hanya berinteraksi dengan kelompoknya sendiri karena canggung memulai perkenalan.
2. **Keterbatasan Photobooth Konvensional:** Penyewaan booth fisik membutuhkan biaya tinggi, ruang fisik, serta menimbulkan antrean panjang dengan opsi kustomisasi yang terbatas.
3. **Risiko Platform Random Video Chat:** Platform pencocokan video acak seperti OmeTV tidak terikat pada konteks acara dan langsung membuka kamera tanpa persetujuan awal, sehingga rawan penyalahgunaan dan tidak aman digunakan di lingkungan acara resmi.
4. **Kebutuhan Koneksi Jarak Jauh:** Pasangan atau sahabat yang terpisah lokasi membutuhkan web photobooth gratis yang praktis untuk membuat strip foto bersama secara *live* tanpa harus mengunduh aplikasi atau mengedit manual.

---

## 3. Target Pengguna & Persona

| Segmen | Deskripsi Pengguna | Kebutuhan & Tujuan Utama |
| :--- | :--- | :--- |
| **Penyewa / Admin Event (Pelanggan B2B)** | Event Organizer (EO), panitia acara kampus, komunitas, kafe, dan penyelenggara *wedding*. | Menyewa platform photobooth interaktif, mendesain bingkai & branding sponsor sesuai tema acara via dashboard, membagikan QR event, dan meningkatkan interaksi pengunjung. |
| **Pengunjung Event (Pengguna Utama)** | Peserta acara (usia 17–30 tahun, aktif di media sosial). | Masuk instan lewat QR event tanpa instal aplikasi, berfoto mandiri, atau menemukan partner foto sesama pengunjung lewat Radar Matching yang aman dan berpersetujuan. |
| **Pengguna Umum / Jarak Jauh** | Mahasiswa, pasangan LDR, sahabat beda kota. | Menggunakan Single Mode, Duo Invite Link, atau Duo Radar Matching secara global/jarak jauh untuk membuat strip foto estetik. |

---

## 4. Ruang Lingkup Produk (Product Scope)

### 4.1 Fitur dalam MVP (Fase 1)
1. **Akses Instan Tanpa Instalasi & Tanpa Akun Pengunjung:** Pengunjung cukup membuka URL utama atau memindai QR Event, mengisi nama tampilan sementara, minat (opsional), dan menyetujui pernyataan usia (17+) serta privasi.
2. **Dua Ruang Lingkup Sesi (*Session Scope*):**
   - **Global / Umum:** Pengguna dapat melakukan *Duo Matching* atau *Duo Invite Link* lintas lokasi/jarak jauh.
   - **Event Session (`event_session_id`):** Pengunjung yang masuk lewat QR/kode event masuk ke ruang lingkup event tersebut sehingga **Radar Matching** hanya menampilkan sesama peserta event dan otomatis menerapkan desain bingkai event tersebut.
3. **Single Mode:** Foto mandiri langsung di browser (kamera depan/belakang/webcam), memilih dari minimal 3 *template* layout, menjepret via gestur jari atau tombol, mendekorasi hasil, dan mengunduh/mencetak.
   - Minimal 3 *template* **selalu tersedia di semua scope**: Strip Vertikal 4-Frame, Grid 2x2, dan Strip Horizontal 4-Frame. Pada Event Session, bingkai kustom event ditambahkan sebagai *template* tambahan sesuai yang diizinkan admin.
4. **Duo Mode — Invite Link:** Membuat ruang privat berkapasitas maksimal 2 orang dengan tautan unik dan QR undangan untuk berfoto bersama secara *live* (mendukung jarak jauh).
5. **Duo Mode — Radar Matching dengan Persetujuan Awal:**
   - Tampilan Radar berisi kandidat aktif yang sama-sama ingin *matching* (menampilkan nama tampilan dan tag minat, **tanpa menyalakan kamera ke lawan bicara**).
   - Alur **Request & Accept**: Pengguna A mengirim permintaan foto ke Pengguna B; kamera P2P hanya terbuka setelah Pengguna B menekan **Setuju**.
   - Aturan: permintaan kedaluwarsa dalam **20 detik**; setiap pengunjung hanya boleh memiliki **satu permintaan keluar aktif**; setelah ditolak atau kedaluwarsa, permintaan ke orang yang sama baru dapat dikirim lagi setelah jeda **60 detik**; pengunjung yang sedang menerima atau menjalani sesi tidak dapat menerima permintaan lain.
6. **Sesi Foto Duo Live & Sinkronisasi:** Dua kamera tampil berdampingan dengan label nama, hitung mundur serempak, tombol batalkan hitung mundur (dapat dilakukan oleh kedua peserta), dan fallback unggah foto dari galeri jika kamera ditolak/bermasalah.
7. **Deteksi Gestur Jari & Kontrol Manual:** Deteksi 5 jari terbuka (tahan 1 detik untuk mulai timer) dan 3 jari (jepret cepat) secara lokal di browser, disertai tombol manual.
8. **Dekorasi Independen & Ekspor:** Masing-masing pengguna mendekorasi salinan stripnya sendiri (bingkai event/default, filter nada foto, stiker) dengan pratinjau langsung, lalu mengunduh file PNG atau mencetak melalui dialog cetak browser.
9. **Dashboard Admin Event:** Autentikasi admin event, pembuatan *event session*, unggah bingkai (*frame*) & logo sponsor, pengaturan mode yang diaktifkan, generator QR Code Event, dan penghitung statistik sederhana per event.
10. **Keamanan & Moderasi Sesi:** Tombol *Skip/Next*, *Keluar*, *Blokir*, dan *Laporkan* yang selalu terlihat, serta pemutusan koneksi kamera otomatis segera setelah 4 jepretan selesai.
    - **Blokir** bersifat lokal pada sesi browser pengunjung: pihak yang diblokir disembunyikan dari Radar dan permintaannya ditolak otomatis.
    - **Laporkan** dicatat secara anonim (alasan terpilih dari daftar, tanpa media dan tanpa teks bebas) agar penyelenggara dan pengelola platform dapat memantau penyalahgunaan; pelapor otomatis memblokir dan keluar dari sesi.
11. **Penanganan Kondisi Khusus:**
    - **Lawan terputus di tengah sesi foto:** sesi dibatalkan, kedua pihak kembali ke lobi dan dapat mengulang.
    - **Event berakhir saat sesi berjalan:** sesi yang sudah berjalan boleh diselesaikan (toleransi 15 menit); permintaan dan ruang baru tidak dapat dibuat.

### 4.2 Fitur Tahap Berikutnya (Fase 2)
- Tampilan *Live Radar* publik yang dirancang khusus untuk proyektor/layar besar di area panggung *venue* event.
- Dashboard analitik mendalam pasca-event untuk EO (grafik puncak interaksi, jumlah pasangan terbentuk, jumlah unduhan strip).
- Efek lampu kilat layar (*screen flash*) dan panduan referensi pose interaktif.
- Pencetakan langsung ke printer thermal melalui Web Bluetooth API (hanya browser yang mendukung; tidak tersedia di iOS Safari).

### 4.3 Di Luar Ruang Lingkup (*Out of Scope*)
- Dekorasi bersama secara *real-time* (kursor sinkron antar dua pengguna).
- Panggilan video atau obrolan suara bebas tanpa batas waktu di luar sesi pengambilan 4 foto.
- Penyimpanan galeri foto pengunjung secara permanen di server/cloud.

> **Penegasan penyimpanan data:** Foto dan video **pengunjung** tidak pernah disimpan di server. Aset desain yang diunggah **admin event** (bingkai PNG, logo sponsor) *boleh* dan *harus* disimpan karena merupakan konfigurasi event, bukan data pengunjung.

---

## 5. Alur Pengguna (*User Flow*)

### 5.1 Alur Admin Event
1. Admin masuk ke **Dashboard Admin Event** dan membuat **Event Session** baru (Nama Event, Tanggal/Jam Aktif, Slug/Kode Event).
2. Admin mengunggah aset desain acara: bingkai (*frame* PNG transparan), logo sponsor, serta memilih *template* layout dan filter yang diizinkan.
3. Admin memilih mode apa saja yang aktif pada event tersebut (misal mengaktifkan *Single Mode*, *Invite Link*, dan *Event Radar Matching*).
4. Admin mengunduh **QR Code Event** untuk dicetak pada *standing banner* atau ditampilkan di layar acara.

### 5.2 Alur Pengunjung (Event Session & Global)
1. Pengunjung membuka web Arvella (via QR Event atau tautan umum).
2. Mengisi **Nama Tampilan**, memilih **Tag Minat** (opsional), dan mencentang persetujuan privasi & usia 17+.
3. Memilih mode:
   - **Single Mode:** Pilih kamera $\rightarrow$ pilih *template* $\rightarrow$ jepret 4x (gestur/tombol) $\rightarrow$ dekorasi $\rightarrow$ unduh/cetak.
   - **Duo Invite Link:** Buat ruang $\rightarrow$ bagikan link/QR $\rightarrow$ teman bergabung $\rightarrow$ kamera berdampingan $\rightarrow$ hitung mundur serempak 4x $\rightarrow$ strip jadi $\rightarrow$ dekorasi masing-masing $\rightarrow$ unduh/cetak.
   - **Duo Radar Matching:** Aktifkan status *Siap Matching* $\rightarrow$ lihat kandidat di Radar (terfilter sesuai *Event Session* atau *Global*) $\rightarrow$ kirim *Request Foto* $\rightarrow$ lawan bicara menekan *Setuju* (maks. 20 detik) $\rightarrow$ kamera tersambung berdampingan $\rightarrow$ jepret 4x serempak $\rightarrow$ koneksi kamera putus otomatis $\rightarrow$ dekorasi masing-masing $\rightarrow$ unduh/cetak.

---

## 6. Spesifikasi Kebutuhan Fungsional Ringkas

| ID | Fitur | Deskripsi Singkat | Prioritas |
| :--- | :--- | :--- | :---: |
| FR-01 | Isolasi Sesi Event & Global | Pemisahan ruang lingkup antara `event_session_id` dan `global` pool pada radar dan aset desain; data satu event tidak boleh terlihat oleh event lain. | P0 |
| FR-02 | Dashboard Admin Event | Manajemen event, unggah *frame* custom & sponsor, pengaturan mode aktif, unduh QR Event; setiap admin hanya dapat mengakses event miliknya. | P0 |
| FR-03 | Radar Matching & Mutual Consent | Daftar/radar kandidat aktif tanpa kamera terbuka; koneksi video wajib menunggu *request* dan *accept*; timeout 20 detik, satu request aktif, jeda ulang 60 detik. | P0 |
| FR-04 | Duo Invite Link | Pembuatan ruang privat dengan URL token acak (maks. 2 peserta) untuk foto bareng jarak jauh. | P0 |
| FR-05 | Single Mode | Sesi photobooth mandiri dengan pilihan kamera dan minimal 3 *template* layout di semua scope. | P0 |
| FR-06 | Kamera Duo & Shutter Sync | Tampilan kamera berdampingan, hitung mundur sinkron, pembatalan timer oleh kedua peserta, dan fallback unggah foto. | P0 |
| FR-07 | Gestur Tangan & Kontrol Manual | Deteksi 5 jari (timer) dan 3 jari (jepret) di browser + tombol shutter manual. | P0 |
| FR-08 | Dekorasi Personal & Ekspor | Editor HTML5 Canvas per individu (frame, filter warna, stiker) + ekspor PNG & cetak via dialog browser. | P0 |
| FR-09 | Kontrol Keamanan Sesi | Tombol *Next/Skip*, *Exit*, *Block* (lokal), *Report* (dicatat anonim), serta *auto-disconnect* pasca-sesi foto. | P0 |
| FR-10 | Analitik Anonim Event | Pencatatan agregat jumlah strip selesai, match berhasil, dan unduhan per event tanpa data pribadi; MVP menampilkan penghitung sederhana. | P1 |
| FR-11 | Otorisasi Akses Sesi | Hanya peserta yang berhak yang dapat masuk ke radar event atau ruang duo; akses memakai token berumur pendek yang diterbitkan server, bukan sekadar mengetahui nama channel/URL. | P0 |

---

## 7. Metrik Keberhasilan (KPI)
- **Waktu Mulai Sesi:** $\ge 90\%$ pengunjung berhasil masuk ke kamera (Single/Duo) dalam waktu $< 45$ detik sejak memindai QR.
- **Rasio Persetujuan Matching:** $\ge 60\%$ *request* foto di Radar Event diterima dan diselesaikan hingga tahap pengunduhan strip.
- **Keandalan Koneksi:** Tingkat keberhasilan sambungan WebRTC P2P/TURN $\ge 95\%$ pada jaringan seluler 4G/5G maupun Wi-Fi venue.
- **Ketepatan Sinkronisasi:** Selisih waktu jepretan antar dua peserta $\le 300$ ms pada $\ge 90\%$ sesi Duo.
