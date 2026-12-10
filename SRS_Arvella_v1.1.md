# Software Requirements Specification (SRS)
## Arvella: Web Photobooth & Event Interaction Platform

**Versi:** 1.1  
**Tanggal:** 10 Desember 2026  
**Referensi:** PRD Arvella v4.1  

### Riwayat Revisi

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 1.0 | 9 Des 2026 | Versi awal, mengacu PRD v4.0. |
| 1.1 | 10 Des 2026 | Otorisasi channel Realtime (JWT berumur pendek + RLS `realtime.messages`); RLS wajib aktif di semua tabel; sinkronisasi hitungan mundur berbasis estimasi offset jam (menggantikan `Date.now()` mentah); state machine Radar server-authoritative (tambah `declined`, `expired`, request bersilang, cooldown); fallback foto via Supabase Broadcast dihapus; penamaan disatukan menjadi `room_token`; skema DB diperluas (`duo_rooms`, `match_requests`, `reports`, kolom sponsor & izin template/filter); template ketiga untuk scope Global; tujuan tombol Laporkan; edge case (lawan terputus, event berakhir, ack frame ke-4); CORS aset; Web Bluetooth dipindah ke Fase 2. |

---

## 1. Pendahuluan
### 1.1 Tujuan Dokumen
Dokumen *Software Requirements Specification* (SRS) ini menjabarkan spesifikasi teknis, kebutuhan fungsional, kebutuhan non-fungsional, desain skema basis data, serta protokol komunikasi *real-time* untuk pengembangan sistem **Arvella Web Photobooth**.

### 1.2 Lingkup Perangkat Lunak
Sistem terdiri dari dua antarmuka utama dalam satu aplikasi web terpadu:
1. **Visitor Web App (Public & Event Booth):** Aplikasi web responsif berbasis browser untuk pengunjung melakukan *Single Mode*, *Duo Invite Link*, dan *Duo Radar Matching*.
2. **Event Admin Dashboard:** Panel manajemen berbasis autentikasi bagi penyelenggara acara untuk mengonfigurasi *Event Session*, aset visual (*frame* & sponsor), dan melihat penghitung statistik agregat sederhana. Dashboard analitik mendalam adalah Fase 2.

### 1.3 Istilah
| Istilah | Arti |
| :--- | :--- |
| `scope` | `'global'` atau `'event'`. |
| `scope_key` | `global` atau `event:{event_session_id}`. Dipakai pada nama topik Realtime dan klaim JWT. |
| `guest_id` | UUID pengunjung yang **diterbitkan server** pada awal sesi; disimpan di `sessionStorage`. |
| `room_token` | UUID acak penanda satu ruang Duo (Invite maupun Radar). Satu-satunya nama untuk identitas ruang. |
| Guest JWT | Token berumur pendek yang diterbitkan Laravel untuk mengakses Supabase Realtime dan API pengunjung. |

---

## 2. Deskripsi Keseluruhan Sistem

### 2.1 Arsitektur Sistem
```text
+-----------------------------------+       +-----------------------------------+
|         Browser Pengunjung A      |       |         Browser Pengunjung B      |
|  - HTML5 Canvas (Strip & Editor)  |       |  - HTML5 Canvas (Strip & Editor)  |
|  - MediaPipe Hands (Gestur Lokal) |       |  - MediaPipe Hands (Gestur Lokal) |
|  - WebRTC PeerConnection +        |<=====>|  - WebRTC PeerConnection +        |
|    RTCDataChannel (foto, sync)    |  P2P  |    RTCDataChannel (foto, sync)    |
+---------+-----------+-------------+ Media +-------------+-----------+---------+
          |           |                                   |           |
          | Guest JWT | Presence/Broadcast                | Guest JWT |
          | (REST)    | (private channels)                | (REST)    |
          v           v                                   v           v
+-----------------------------+      +--------------------------------------------+
|   Laravel Backend Server    |----->|  Supabase Realtime & PostgreSQL            |
|  - Auth Admin Event         |      |  - Private channels + RLS realtime.messages|
|  - Terbit Guest JWT         |      |  - Tabel: event_sessions, event_frames,    |
|  - State Request/Room       |      |    duo_rooms, match_requests, reports,     |
|  - Kredensial TURN          |      |    session_metrics  (RLS aktif semua)      |
|  - Upload & CORS aset       |      +--------------------------------------------+
|  - Rate limiting            |
+-----------------------------+
```
Catatan: media (video dan foto) **tidak pernah** melewati Laravel maupun Supabase. Server hanya menangani sinyal, state, dan konfigurasi.

### 2.2 Karakteristik Pengguna
- **Pengunjung (Guest):** Tidak memiliki akun. Identitas bersifat sementara (*ephemeral*). `guest_id` diterbitkan server (bukan dibuat klien) agar tidak dapat dipalsukan, disimpan bersama Guest JWT di `sessionStorage`.
- **Admin Event (Organizer):** Memiliki akun terdaftar (Email & Password / OAuth) untuk mengelola satu atau lebih *Event Session* **miliknya sendiri**.

---

## 3. Kebutuhan Fungsional Spesifik (Functional Requirements)

### 3.1 Manajemen Event Session & Admin Dashboard
- **SRS-FR-001 (Autentikasi Admin):** Sistem menyediakan halaman login dan registrasi bagi penyewa/admin event menggunakan Laravel Auth, dengan *rate limiting* pada percobaan login.
- **SRS-FR-002 (Pembuatan Event Session):** Admin dapat membuat *Event Session* baru dengan atribut: `event_name`, `event_slug`, `starts_at`, `ends_at`, `is_active`, `enable_single`, `enable_invite`, `enable_radar`.
  - `event_slug`: unik, regex `^[a-z0-9]+(-[a-z0-9]+)*$`, 3–60 karakter, dan tidak boleh termasuk kata cadangan (`admin`, `api`, `duo`, `e`, `login`, `register`, `storage`, `assets`, `build`).
  - `ends_at` harus lebih besar dari `starts_at` bila keduanya diisi. Nilai kosong berarti tanpa batas waktu pada sisi tersebut.
  - Minimal satu dari `enable_single`, `enable_invite`, `enable_radar` harus aktif.
  - Waktu disimpan dalam UTC dan ditampilkan dalam zona waktu yang dikonfigurasi (bawaan `Asia/Jakarta`).
- **SRS-FR-003 (Kustomisasi Desain Event):** Admin dapat mengunggah bingkai dan logo sponsor yang terikat pada `event_session_id`.
  - Bingkai: PNG **dengan kanal alpha**, ukuran file ≤ 5 MB, sisi terpanjang 600–4000 px. Server memvalidasi tipe MIME sebenarnya dan keberadaan kanal alpha.
  - Logo sponsor: PNG atau WebP, ≤ 2 MB. **SVG tidak diizinkan** (risiko skrip tersisip).
  - Admin menentukan `allowed_layouts` dan `allowed_filters` per event.
  - Aset dilayani dengan header CORS yang mengizinkan origin aplikasi, dan klien memuatnya dengan `crossOrigin = "anonymous"` agar kanvas tidak *tainted* saat ekspor PNG.
- **SRS-FR-004 (Generasi QR Code Event):** Dashboard menampilkan tautan `{APP_URL}/e/{event_slug}` dan QR Code yang dibangkitkan di sisi klien (pustaka JS), dapat diunduh sebagai PNG/SVG.
- **SRS-FR-018 (Penghitung Statistik Sederhana, P1):** Halaman detail event menampilkan total `strip_completed`, `match_formed`, dan `strip_downloaded` dari tabel `session_metrics`. Grafik dan analitik mendalam adalah Fase 2.

### 3.2 Akses Pengunjung & Isolasi Sesi
- **SRS-FR-005 (Resolusi Konteks Sesi):**
  - Mengakses `/e/{event_slug}`: sistem memvalidasi `is_active = true` dan waktu sekarang berada dalam rentang `starts_at`–`ends_at`. Jika valid, `scope = 'event'`, `event_session_id = {id}`.
  - Jika tidak valid (tidak ditemukan, nonaktif, di luar jadwal): tampilkan halaman "Event tidak aktif" dengan tautan ke mode Global.
  - Mengakses `/`: `scope = 'global'`, `event_session_id = null`.
  - **Masa toleransi:** sesi Duo yang sudah berjalan boleh diselesaikan hingga 15 menit setelah event berakhir atau dinonaktifkan. Pembuatan ruang, Request, dan masuk Radar yang baru ditolak.
  - Mode yang `enable_*`-nya `false` pada event tidak ditampilkan dan endpoint-nya menolak permintaan (HTTP 403).
- **SRS-FR-006 (Onboarding & Persetujuan Usia):** Sebelum mengaktifkan kamera atau masuk ke lobi radar, pengunjung wajib:
  - mengisi `display_name`: 1–20 karakter setelah `trim`, tanpa karakter kontrol; selalu dirender sebagai teks (bukan HTML);
  - memilih `interests[]`: maksimal 5 dari daftar tag yang sudah ditentukan (config), bersifat opsional;
  - mencentang persetujuan usia ≥ 17 tahun dan kebijakan privasi (disimpan hanya di `sessionStorage`, tidak di server).
- **SRS-FR-019 (Sesi Tamu & Token):** Setelah onboarding, klien memanggil `POST /api/guest/session` dengan `scope` dan (bila ada) `event_slug`. Server memvalidasi konteks (SRS-FR-005), membuat `guest_id` baru, dan menerbitkan Guest JWT dengan:
  - masa berlaku 15 menit, diperbarui klien melalui `POST /api/guest/refresh` sebelum kedaluwarsa;
  - klaim: `role = "authenticated"`, `guest_id`, `scope_key`, `event_session_id` (atau null), dan `exp`;
  - penandatanganan hanya di sisi server menggunakan kunci penandatangan JWT proyek Supabase (ikuti dokumentasi Supabase versi yang dipakai untuk metode yang berlaku).

### 3.3 Single Mode
- **SRS-FR-007 (Pemilihan Perangkat & Template):** Pengunjung dapat memilih kamera input (`enumerateDevices`) dan *template* layout.
  - Tersedia di **semua scope**: `strip_vertical_4` (Strip Vertikal 4-Frame), `grid_2x2` (Grid 2x2), `strip_horizontal_4` (Strip Horizontal 4-Frame).
  - Pada scope `event`, setiap `event_frames` yang diizinkan (`allowed_layouts`) ditambahkan sebagai *template* tambahan; bingkai bertanda `is_default` terpilih otomatis.
- **SRS-FR-008 (Pengambilan Foto & Gestur):** Sistem menjalankan inferensi MediaPipe Hands di browser:
  - 5 jari terbuka ditahan 1000 ms → hitung mundur 3 detik;
  - 3 jari → jepretan dalam 1 detik;
  - setelah tiap jepretan, gestur diabaikan selama 1500 ms (*debounce*);
  - tombol *shutter* manual selalu tampil;
  - jika model gagal dimuat atau FPS < 10 berkelanjutan, gestur dinonaktifkan otomatis dan pengguna diberi tahu bahwa tombol manual tetap bisa dipakai;
  - berkas WASM dan model dilayani dari domain aplikasi sendiri (tanpa CDN pihak ketiga);
  - tiap jepretan dipicu terpisah; total 4 jepretan per strip.

### 3.4 Duo Invite Link
- **SRS-FR-009 (Inisiasi Ruang Privat):** Tombol *"Buat Ruang Duo"* memanggil `POST /api/rooms`. Server membuat baris `duo_rooms` (`source = 'invite'`) dengan `room_token` UUIDv4 dan mengembalikan tautan `/duo/{room_token}` serta QR undangan (dibangkitkan klien). Ruang yang tidak pernah diisi peserta kedua kedaluwarsa dalam 30 menit; batas hidup ruang 2 jam.
- **SRS-FR-010 (Kapasitas Ruang):** Maksimal 2 peserta, **ditegakkan di server**. Klien memanggil `POST /api/rooms/{room_token}/join`; server menjalankan transaksi yang menempati slot kosong dan menerbitkan **Room JWT** (Guest JWT ditambah klaim `room_token`) hanya jika ada slot. Peserta ke-3 menerima HTTP 409 `ROOM_FULL` dan klien menampilkan *"Ruang sudah penuh"*. Peserta yang sama (`guest_id` sama) yang memuat ulang halaman boleh bergabung kembali ke slot miliknya.

### 3.5 Duo Radar Matching (Dengan Persetujuan Awal)
- **SRS-FR-011 (Penyiaran Kehadiran di Radar):** Pengunjung yang mengaktifkan *"Siap Matching"* melakukan `track` Presence pada topik privat `radar:{scope_key}`. Data yang disiarkan **hanya** `guest_id`, `display_name`, `interests[]`, `status`. Klien menampilkan paling banyak 50 kandidat berstatus `available` secara acak, tidak termasuk diri sendiri dan pihak yang diblokir.
- **SRS-FR-012 (Mekanisme Request & Mutual Consent — server-authoritative):**
  1. A memilih B → `POST /api/radar/requests {target_guest_id}`. Server memvalidasi: A dan B satu `scope_key`; mode radar aktif; A tidak punya request keluar `pending`; B tidak sedang `pending`/dalam sesi (`TARGET_BUSY`, 409); tidak ada jeda aktif untuk pasangan A–B; tidak ada request bersilang (B→A masih `pending`) → 409 `REQUEST_CROSSED`.
  2. Server membuat `match_requests` (`status = 'pending'`, `expires_at = now + 20 detik`) dan mengirim `MATCH_REQUEST` ke topik `inbox:{scope_key}:{B.guest_id}` berisi profil ringkas A.
  3. B melihat modal **Setuju / Tolak** dengan hitung mundur 20 detik.
  4. B menekan Setuju → `POST /api/radar/requests/{id}/accept`. Server memverifikasi request masih `pending` dan belum kedaluwarsa, lalu dalam satu transaksi: set `accepted`, membuat `duo_rooms` (`source = 'radar'`, kedua slot terisi), dan mengembalikan `room_token` + Room JWT untuk B. Server mengirim `MATCH_ACCEPTED {request_id, room_token}` ke inbox A.
  5. Tolak → `POST /api/radar/requests/{id}/decline` (`declined`); kedaluwarsa tanpa jawaban → `expired` (dikerjakan oleh pembersih terjadwal dan saat request berikutnya dievaluasi). A dibatalkan dengan `cancel` → `cancelled`.
  6. Setelah `declined` atau `expired`, pasangan A–B tidak dapat mengirim request lagi selama 60 detik.
  7. Klien **dilarang** membuat `RTCPeerConnection` atau memanggil `addTrack` sebelum status request `accepted` dan kedua pihak sudah bergabung ke topik `room:{room_token}` serta saling mengirim `READY`.
  8. Request dari `guest_id` yang ada di daftar blokir lokal B ditolak otomatis oleh klien B (`decline`) tanpa menampilkan modal.
- **SRS-FR-013 (Pembentukan Ruang Otomatis):** A, setelah menerima `MATCH_ACCEPTED`, memanggil `POST /api/rooms/{room_token}/join`. Server hanya menerbitkan Room JWT bila `guest_id` pemanggil adalah salah satu slot yang dicadangkan untuk ruang itu. Kedua klien lalu masuk ke `room:{room_token}`.

### 3.6 Sesi Foto Duo Live & Dekorasi
- **SRS-FR-014 (Sinkronisasi Hitung Mundur & Jepretan):**
  - **Estimasi offset jam:** setelah `RTCDataChannel` terbuka dan sebelum frame 1 (diulang sebelum frame 3), kedua sisi menjalankan 5 putaran ping-pong. Offset dipilih dari sampel dengan RTT terkecil: `offset = t_peer − (t_send + RTT/2)`.
  - **Pemicu:** salah satu peserta (gestur atau tombol) mengirim `START_COUNTDOWN {frame_index, seq, target_timestamp}` lewat DataChannel (utama) dan topik `room:{room_token}` (cadangan, deduplikasi berdasarkan `seq`). `target_timestamp = waktu_lokal_pengirim + 3000` ms. Bila hitung mundur sudah berjalan, pemicu berikutnya diabaikan.
  - **Penerima:** menghitung `target_lokal = target_timestamp − offset`. Jika sisa waktu < 1000 ms saat pesan diterima, hitung mundur dibatalkan dengan `COUNTDOWN_TOO_LATE` dan pengguna diminta memicu ulang.
  - **Tangkap:** pada target waktu, tiap browser mengambil *still image* resolusi penuh dari `<video>` lokal ke `<canvas>` tersembunyi, mengompresnya ke JPEG (kualitas 0.85), lalu mengirimkannya ke lawan lewat `RTCDataChannel` (reliable, ordered) dalam potongan ≤ 16 KiB dengan header `{frame_index, chunk_index, total_chunks}`.
  - **Konfirmasi:** penerima mengirim `FRAME_ACK {frame_index}` setelah seluruh potongan terkumpul.
  - **Cadangan transfer foto (tetap P2P):** pada target waktu yang sama, setiap klien juga menangkap satu frame dari `<video>` remote (kualitas lebih rendah). Frame ini dipakai hanya bila transfer DataChannel gagal atau melewati 8 detik; pengguna diberi tahu bahwa kualitas foto lawan turun. **Dilarang** mengirim foto lewat Supabase Broadcast atau menyimpannya di server.
- **SRS-FR-020 (Pembatalan Hitung Mundur):** Peserta mana pun dapat menekan *Batal*. Klien mengirim `CANCEL_COUNTDOWN {frame_index, seq}`; kedua sisi menghentikan hitung mundur dan `frame_index` tidak bertambah.
- **SRS-FR-015 (Fallback Unggah Foto):** Jika `getUserMedia` gagal atau izin ditolak, pengguna dapat mengunggah hingga 4 foto dari penyimpanan perangkat untuk mengisi slot kolomnya. Pada Duo Mode, foto unggahan dipilih sebelum hitung mundur pertama dan dikirim ke lawan lewat DataChannel pada tiap `frame_index`, menggantikan hasil tangkapan kamera; pengguna tersebut tetap tersambung *receive-only* untuk melihat video lawan.
- **SRS-FR-016 (Auto-Disconnect & Moderasi):**
  - Tombol **Skip/Next**, **Keluar**, **Blokir**, dan **Laporkan** selalu tersedia selama sesi.
  - **Blokir:** memasukkan `guest_id` lawan ke daftar di `sessionStorage`; lawan disembunyikan dari Radar, requestnya ditolak otomatis; sesi berjalan diakhiri (sama seperti Keluar).
  - **Laporkan:** `POST /api/reports {reported_guest_id, reason}` dengan `reason` salah satu dari `harassment`, `nudity`, `spam`, `underage`, `other`. Tidak ada teks bebas, tidak ada media. Pelapor otomatis memblokir dan keluar. Data laporan disimpan 30 hari.
  - **Selesai normal:** setelah `FRAME_ACK` untuk `frame_index = 4` diterima kedua sisi (atau batas 10 detik terlewati), klien memanggil `peerConnection.close()`, `track.stop()` untuk semua track, keluar dari topik `room:{room_token}`, dan memanggil `POST /api/rooms/{room_token}/complete`.
  - **Lawan terputus:** jika `iceConnectionState = failed` atau lawan hilang dari Presence ruang selama > 10 detik sebelum frame 4 selesai, sesi dibatalkan, kamera dilepas, kedua pihak kembali ke lobi dengan opsi *Ulangi*. Foto parsial dibuang.
- **SRS-FR-017 (Editor Strip Independen & Ekspor):** Sistem menyusun 4 pasang foto menjadi satu strip 2 kolom (`duo_2col`) di HTML5 Canvas (Single Mode memakai layout Single Mode). Pengguna memilih bingkai (bingkai event default terpilih otomatis pada scope event), filter warna (Normal, B&W Klasik, B&W Dingin, Vintage; dibatasi `allowed_filters`), menempelkan stiker dari paket stiker yang dibundel dengan aplikasi, lalu mengunduh PNG atau mencetak lewat `window.print()`.
  - Dimensi ekspor: sisi terpanjang ≤ 4096 px dan total ≤ 16 megapiksel (batas aman kanvas iOS Safari).
  - Setiap unduhan PNG memanggil `POST /api/metrics {metric_type: "strip_downloaded"}`.

### 3.7 Keamanan Akses & Penyalahgunaan
- **SRS-FR-021 (Otorisasi Channel Realtime):** Semua topik Realtime bersifat **privat**. Akses dikendalikan oleh kebijakan RLS pada `realtime.messages` yang membaca klaim Guest/Room JWT (lihat bagian 5.2). Pengunjung yang hanya mengetahui nama topik tanpa klaim yang sesuai tidak dapat bergabung, menerima, maupun mengirim.
- **SRS-FR-022 (Kredensial ICE):** `GET /api/ice-servers` (memerlukan Guest JWT) mengembalikan daftar STUN dan satu atau lebih TURN dengan kredensial sementara (masa berlaku 1 jam). Kredensial statis tidak boleh ada di kode klien maupun repositori.
- **SRS-FR-023 (Pembatasan Laju):** Endpoint pengunjung dibatasi per IP dan per `guest_id`. Nilai awal (dapat disetel di config): `guest/session` 10/menit per IP; `radar/requests` 10/menit per `guest_id`; `reports` 5/menit per `guest_id`; `metrics` 30/menit per `guest_id`.
- **SRS-FR-024 (Otorisasi Admin):** Seluruh akses dashboard dan aset event melalui Laravel Policy: admin hanya dapat melihat, mengubah, dan menghapus event miliknya (`event_sessions.user_id`). Upaya mengakses event admin lain mengembalikan 403/404.

### 3.8 Metrik Anonim
- **SRS-FR-025 (Pencatatan Metrik):** `POST /api/metrics` menerima `metric_type` ∈ {`strip_completed`, `match_formed`, `strip_downloaded`} dan menambah penghitung harian (upsert) pada `session_metrics` per kombinasi event, scope, mode, dan tanggal. Tidak ada `guest_id` atau data pribadi yang disimpan. `strip_completed` dicatat sekali per strip selesai oleh klien; `match_formed` dicatat oleh server saat request `accepted`.

---

## 4. Desain Skema Basis Data (PostgreSQL / Supabase)

Karena foto dan video pengunjung tidak disimpan, basis data hanya menyimpan konfigurasi event, aset desain admin, state sementara ruang/permintaan, laporan anonim, dan metrik agregat.

**Aturan umum:** *Row Level Security* (RLS) **wajib diaktifkan pada setiap tabel di schema `public`**, termasuk tabel bawaan Laravel (`users`, `sessions`, `password_reset_tokens`, `migrations`, dll.). Tidak ada kebijakan yang memberi akses ke peran `anon` maupun `authenticated`; Laravel mengakses data melalui kredensial basis data sisi server. Dengan demikian kunci anon Supabase tidak dapat membaca satu pun tabel aplikasi. Kunci `service_role` tidak pernah dikirim ke klien.

```sql
-- 1. Tabel Admin / Penyelenggara Event: gunakan tabel `users` bawaan Laravel.

-- 2. Tabel Sesi Event
CREATE TABLE event_sessions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    event_name VARCHAR(150) NOT NULL,
    event_slug VARCHAR(60) UNIQUE NOT NULL,
    description TEXT,
    sponsor_logo_path TEXT,                          -- aset admin, boleh disimpan
    allowed_layouts JSONB NOT NULL DEFAULT '["strip_vertical_4","grid_2x2","strip_horizontal_4"]',
    allowed_filters JSONB NOT NULL DEFAULT '["normal","bw_classic","bw_cool","vintage"]',
    enable_single BOOLEAN NOT NULL DEFAULT TRUE,
    enable_invite BOOLEAN NOT NULL DEFAULT TRUE,
    enable_radar BOOLEAN NOT NULL DEFAULT TRUE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    starts_at TIMESTAMP WITH TIME ZONE,
    ends_at TIMESTAMP WITH TIME ZONE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at),
    CHECK (enable_single OR enable_invite OR enable_radar)
);

-- 3. Tabel Bingkai (Frame) Kustom per Event
CREATE TABLE event_frames (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    event_session_id UUID NOT NULL REFERENCES event_sessions(id) ON DELETE CASCADE,
    frame_name VARCHAR(100) NOT NULL,
    layout_type VARCHAR(30) NOT NULL
        CHECK (layout_type IN ('duo_2col','single_strip4','single_grid2x2','single_strip_h4')),
    image_path TEXT NOT NULL,                        -- path berkas PNG transparan di storage
    sort_order INT NOT NULL DEFAULT 0,
    is_default BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);
CREATE UNIQUE INDEX event_frames_one_default
    ON event_frames (event_session_id, layout_type) WHERE is_default;

-- 4. Ruang Duo (state sementara; tanpa media)
CREATE TABLE duo_rooms (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    room_token UUID UNIQUE NOT NULL DEFAULT gen_random_uuid(),
    source VARCHAR(10) NOT NULL CHECK (source IN ('invite','radar')),
    scope VARCHAR(10) NOT NULL CHECK (scope IN ('global','event')),
    event_session_id UUID REFERENCES event_sessions(id) ON DELETE CASCADE,
    slot_a_guest_id UUID NOT NULL,
    slot_b_guest_id UUID,
    status VARCHAR(12) NOT NULL DEFAULT 'open'
        CHECK (status IN ('open','full','completed','expired')),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    expires_at TIMESTAMP WITH TIME ZONE NOT NULL
);

-- 5. Permintaan Radar (state sementara)
CREATE TABLE match_requests (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    scope VARCHAR(10) NOT NULL CHECK (scope IN ('global','event')),
    event_session_id UUID REFERENCES event_sessions(id) ON DELETE CASCADE,
    requester_id UUID NOT NULL,
    target_id UUID NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending','accepted','declined','expired','cancelled')),
    room_id UUID REFERENCES duo_rooms(id) ON DELETE SET NULL,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    expires_at TIMESTAMP WITH TIME ZONE NOT NULL,
    responded_at TIMESTAMP WITH TIME ZONE,
    CHECK (requester_id <> target_id)
);
CREATE UNIQUE INDEX match_requests_one_outgoing ON match_requests (requester_id) WHERE status = 'pending';
CREATE UNIQUE INDEX match_requests_one_incoming ON match_requests (target_id)    WHERE status = 'pending';
CREATE INDEX match_requests_pair_idx ON match_requests (requester_id, target_id, responded_at);

-- 6. Laporan Anonim (tanpa media, tanpa teks bebas)
CREATE TABLE reports (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    scope VARCHAR(10) NOT NULL CHECK (scope IN ('global','event')),
    event_session_id UUID REFERENCES event_sessions(id) ON DELETE CASCADE,
    reporter_guest_id UUID NOT NULL,
    reported_guest_id UUID NOT NULL,
    reason VARCHAR(20) NOT NULL
        CHECK (reason IN ('harassment','nudity','spam','underage','other')),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

-- 7. Metrik Agregat Anonim (tanpa PII, tanpa foto)
CREATE TABLE session_metrics (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    event_session_id UUID REFERENCES event_sessions(id) ON DELETE CASCADE,  -- NULL untuk scope global
    scope VARCHAR(10) NOT NULL CHECK (scope IN ('global','event')),
    mode VARCHAR(20) NOT NULL CHECK (mode IN ('single','invite','radar_match')),
    metric_type VARCHAR(20) NOT NULL
        CHECK (metric_type IN ('strip_completed','match_formed','strip_downloaded')),
    metric_count INT NOT NULL DEFAULT 0,
    recorded_date DATE NOT NULL DEFAULT CURRENT_DATE
);
CREATE UNIQUE INDEX session_metrics_daily ON session_metrics (
    COALESCE(event_session_id, '00000000-0000-0000-0000-000000000000'::uuid),
    scope, mode, metric_type, recorded_date
);

-- 8. Aktifkan RLS pada SEMUA tabel schema public (termasuk tabel bawaan Laravel).
--    Lakukan lewat migration; tanpa kebijakan untuk anon/authenticated.
```

**Pembersihan terjadwal:** perintah Artisan terjadwal (setiap menit) menandai `match_requests` yang lewat `expires_at` menjadi `expired`; menghapus `duo_rooms` yang lewat `expires_at` atau `completed` lebih dari 2 jam; menghapus `match_requests` berusia > 1 jam; menghapus `reports` berusia > 30 hari.

---

## 5. Protokol Realtime

### 5.1 Topik
| Topik | Fungsi | Siapa boleh mendengar | Siapa boleh mengirim |
| :--- | :--- | :--- | :--- |
| `radar:{scope_key}` | Presence kandidat Radar | Guest dengan `scope_key` yang sama | Guest dengan `scope_key` yang sama (hanya `track` Presence) |
| `inbox:{scope_key}:{guest_id}` | Pesan `MATCH_REQUEST`, `MATCH_ACCEPTED`, `MATCH_DECLINED`, `MATCH_CANCELLED` | Hanya guest dengan `guest_id` tersebut | Server (utama). Klien tidak mengirim ke inbox orang lain. |
| `room:{room_token}` | Sinyal WebRTC (offer/answer/ICE), `READY`, cadangan `START_COUNTDOWN`/`CANCEL_COUNTDOWN` | Pemegang Room JWT dengan `room_token` yang sama | Pemegang Room JWT yang sama |

Seluruh pesan yang berasal dari klien harus divalidasi bentuknya (tipe dan panjang) sebelum diproses; pesan yang tidak dikenal diabaikan.

### 5.2 Otorisasi (RLS pada `realtime.messages`)
Kebijakan **contoh** berikut hanya sketsa; sesuaikan sintaks dengan dokumentasi *Realtime Authorization* versi Supabase yang digunakan sebelum dipakai.

```sql
-- Radar: hanya guest dengan scope_key yang sama
CREATE POLICY radar_access ON realtime.messages
  FOR SELECT TO authenticated
  USING ( realtime.topic() = 'radar:' || (auth.jwt() ->> 'scope_key') );

-- Inbox: hanya pemilik yang boleh menerima
CREATE POLICY inbox_receive ON realtime.messages
  FOR SELECT TO authenticated
  USING ( realtime.topic() =
          'inbox:' || (auth.jwt() ->> 'scope_key') || ':' || (auth.jwt() ->> 'guest_id') );

-- Room: hanya pemegang Room JWT
CREATE POLICY room_access ON realtime.messages
  FOR SELECT TO authenticated
  USING ( realtime.topic() = 'room:' || (auth.jwt() ->> 'room_token') );
-- Tambahkan kebijakan INSERT yang setara untuk radar (Presence) dan room.
```
Klien memanggil `supabase.realtime.setAuth(token)` setelah menerima/menyegarkan JWT. Pembatasan masa berlaku (15 menit) membuat token yang bocor cepat tidak berguna.

### 5.3 Pesan Room (`RTCDataChannel` dan cadangan `room:{room_token}`)
| Pesan | Isi | Catatan |
| :--- | :--- | :--- |
| `READY` | `{guest_id}` | Dikirim setelah masuk topik; PeerConnection dibuat setelah kedua `READY` diterima |
| `START_COUNTDOWN` | `{frame_index, seq, target_timestamp}` | Lihat SRS-FR-014 |
| `CANCEL_COUNTDOWN` | `{frame_index, seq}` | Lihat SRS-FR-020 |
| `PING` / `PONG` | `{id, t}` | Estimasi offset jam |
| `FRAME_CHUNK` | `{frame_index, chunk_index, total_chunks, data}` | `data` ≤ 16 KiB |
| `FRAME_ACK` | `{frame_index}` | Konfirmasi frame lengkap diterima |
| `BYE` | `{reason}` | Keluar/Skip/Blokir/Selesai |

### 5.4 State Peserta Radar
Status pada Presence, dengan keputusan akhir di server (tabel `match_requests`):

| Dari | Ke | Pemicu |
| :--- | :--- | :--- |
| `idle` | `available` | Toggle *Siap Matching* aktif |
| `available` | `idle` | Toggle dimatikan atau keluar lobi |
| `available` | `requested` | Mengirim atau menerima request (`pending`) |
| `requested` | `available` | Request `declined`, `expired`, atau `cancelled` |
| `requested` | `matched` | Request `accepted`, ruang dibuat |
| `matched` | `completed` | Frame ke-4 selesai dan koneksi ditutup |
| `matched` | `available` | Sesi dibatalkan (lawan terputus, Keluar, Skip) |
| `completed` | `idle` | Masuk editor `/decorate` |

---

## 6. Antarmuka API (Laravel)

| Metode & Path | Auth | Fungsi |
| :--- | :--- | :--- |
| `POST /api/guest/session` | Tidak (di-throttle) | Validasi konteks, terbitkan `guest_id` + Guest JWT |
| `POST /api/guest/refresh` | Guest JWT | Perpanjang token |
| `GET /api/ice-servers` | Guest JWT | Kredensial STUN/TURN sementara |
| `POST /api/rooms` | Guest JWT | Buat ruang Invite |
| `POST /api/rooms/{room_token}/join` | Guest JWT | Tempati slot, terbitkan Room JWT |
| `POST /api/rooms/{room_token}/complete` | Room JWT | Tandai selesai |
| `POST /api/radar/requests` | Guest JWT | Kirim request |
| `POST /api/radar/requests/{id}/accept` | Guest JWT (target) | Setuju, buat ruang |
| `POST /api/radar/requests/{id}/decline` | Guest JWT (target) | Tolak |
| `POST /api/radar/requests/{id}/cancel` | Guest JWT (pengirim) | Batalkan |
| `POST /api/reports` | Guest JWT | Laporkan |
| `POST /api/metrics` | Guest JWT | Catat metrik |
| Rute admin `/admin/*` | Sesi Laravel | CRUD event, aset, QR, statistik |

Kode kesalahan standar (JSON): `ROOM_FULL`, `TARGET_BUSY`, `REQUEST_CROSSED`, `REQUEST_EXPIRED`, `PAIR_COOLDOWN`, `EVENT_INACTIVE`, `MODE_DISABLED`, `RATE_LIMITED`.

---

## 7. Kebutuhan Non-Fungsional (Non-Functional Requirements)

1. **Privasi & Perlindungan Data (NFR-001):**
   - Tidak ada penyimpanan gambar atau video pengunjung di server maupun objek storage. Aset desain admin dikecualikan.
   - Aliran video WebRTC dienkripsi bawaan menggunakan DTLS-SRTP.
   - Tidak ada pertukaran identitas kontak antar-pengunjung melalui sistem.
   - Data pengunjung yang tersimpan di server terbatas pada state sementara (`duo_rooms`, `match_requests`), laporan anonim (30 hari), dan metrik agregat.
2. **Performa & Latensi (NFR-002):**
   - *First Contentful Paint* < 2.0 detik pada 4G.
   - Selisih waktu jepretan antar dua browser ≤ 300 ms berkat estimasi offset jam dan `target_timestamp` (SRS-FR-014).
   - Inferensi MediaPipe Hands minimal 15 FPS pada perangkat kelas menengah tanpa membekukan UI.
3. **Reliabilitas Jaringan (NFR-003):** Konfigurasi ICE wajib menyertakan STUN dan minimal satu TURN (misalnya Metered/Coturn) agar tersambung melalui Symmetric NAT. Kredensial TURN dibuat server dengan masa berlaku singkat.
4. **Kompatibilitas Perangkat (NFR-004):**
   - Google Chrome (Android & Desktop) 110+ dan Safari iOS 16+.
   - Seluruh halaman kamera melalui HTTPS; elemen `<video>` memakai atribut `playsinline` dan kamera dimulai dari gestur pengguna (syarat iOS).
   - Pencetakan thermal via Web Bluetooth **tidak termasuk MVP** (Fase 2); unduh PNG dan `window.print()` tersedia di semua browser.
5. **Keamanan Aplikasi (NFR-005):**
   - RLS aktif di semua tabel; `service_role` dan kunci penandatangan JWT hanya ada di sisi server.
   - Nama tampilan dan semua input pengguna dirender sebagai teks; header keamanan standar dan *Content Security Policy* yang mengizinkan hanya asal yang dipakai (domain aplikasi, Supabase, TURN/STUN).
   - Rate limiting sesuai SRS-FR-023.
   - Unggahan admin divalidasi tipe, ukuran, dimensi; nama berkas disusun ulang oleh server.
6. **Ketahanan Sesi (NFR-006):** Menutup tab atau kehilangan jaringan membuat peserta keluar dari Presence dalam ≤ 15 detik; ruang ditandai `expired` oleh pembersih terjadwal.
7. **Kualitas & Pengujian (NFR-007):** Perilaku keamanan (isolasi event, otorisasi admin, kapasitas ruang, state request, RLS) wajib memiliki *feature test*; lihat daftar di `AGENTS.md`.

---

## 8. Keterlacakan PRD → SRS

| PRD | SRS |
| :--- | :--- |
| FR-01 Isolasi | FR-005, FR-011, FR-021; NFR-005 |
| FR-02 Dashboard | FR-001–004, FR-018, FR-024 |
| FR-03 Radar & Consent | FR-011–013, bagian 5.4 |
| FR-04 Invite | FR-009, FR-010 |
| FR-05 Single | FR-007, FR-008 |
| FR-06 Duo & Sync | FR-014, FR-015, FR-020 |
| FR-07 Gestur | FR-008 |
| FR-08 Dekorasi | FR-017 |
| FR-09 Keamanan Sesi | FR-016, FR-023 |
| FR-10 Analitik | FR-018, FR-025 |
| FR-11 Otorisasi | FR-019, FR-021, FR-022 |

---

## 9. Keputusan Bawaan & Pertanyaan Terbuka

Keputusan bawaan berikut dipilih agar pengembangan tidak terhenti; ubah bila tidak sesuai.
1. Pemicu jepretan Duo dapat dilakukan **oleh peserta mana pun** untuk tiap frame; frame berikutnya tidak berjalan otomatis.
2. Blokir bersifat lokal sesi browser; tidak ada daftar blokir lintas perangkat.
3. Toleransi event berakhir: 15 menit untuk sesi yang sudah berjalan.
4. Timeout Request 20 detik; jeda ulang pasangan 60 detik.
5. Paket stiker dibundel dalam aplikasi (tidak diunggah pengunjung).

Pertanyaan terbuka: apakah laporan perlu dapat dilihat oleh admin event (MVP: hanya dicatat), dan apakah perlu batas durasi total sesi Duo.
