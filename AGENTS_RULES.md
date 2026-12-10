# AGENTS.md — Arvella Photobooth & Event Interaction Platform

Panduan operasional dan arsitektur bagi AI coding agent (OpenCode / Cline / Cursor) dan developer dalam membangun **Arvella**.

> **Struktur file ini:** Bagian "ARVELLA" (di bawah) ditulis manual dan berada **di luar** blok `<laravel-boost-guidelines>`. Blok Boost di bagian paling bawah dibuat otomatis oleh Laravel Boost dan dapat ditimpa saat `boost:install`/`boost:update`; **jangan mengedit isinya**. Semua penyesuaian terhadap aturan Boost ditulis di bagian 10.

---

# ARVELLA

## 0. Hierarki Dokumen & Cara Memakainya
Dokumen sumber ada di `docs/`:
- `docs/PRD_Arvella_v4.1.md` — **apa dan kenapa** (ruang lingkup, prioritas, alur pengguna).
- `docs/SRS_Arvella_v1.1.md` — **bagaimana sistem berperilaku** (aturan rinci, skema DB, protokol realtime, API).
- `PLAN.md` (root) — rencana kerja aktif yang dibuat mode plan.

**Jika dokumen bertentangan:** PRD menang untuk ruang lingkup dan prioritas; SRS menang untuk detail perilaku dan teknis; file ini menang untuk aturan cara kerja agent; `PLAN.md` tidak boleh bertentangan dengan ketiganya. Jika menemukan pertentangan atau celah, **berhenti dan tanya pengguna**, jangan menebak.

**Cara membaca:** mode plan membaca PRD dan SRS secara utuh. Mode build membaca `PLAN.md` dan hanya bagian SRS yang relevan dengan task (rujuk ID, mis. `SRS-FR-014`). Agent ringan hanya membaca bagian SRS untuk task-nya.

## 1. Gambaran Proyek
**Arvella** adalah platform **web photobooth** tanpa instalasi dan tanpa login pengunjung, dengan nilai jual utama sebagai platform interaksi pengunjung **event** (pameran, festival, kampus, komunitas) sekaligus mendukung penggunaan **jarak jauh (global)**.

Mode inti: **Single Mode**, **Duo Invite Link**, **Duo Radar Matching** (wajib persetujuan awal; scope Global atau Event), dan **Dashboard Admin Event**. Detail fitur ada di PRD/SRS; jangan menduplikasinya di sini.

Di luar ruang lingkup MVP (jangan dikerjakan): kolaborasi canvas real-time, obrolan video bebas, galeri foto permanen di server, Live Radar publik, dashboard analitik mendalam, efek flash layar, **cetak thermal via Web Bluetooth** (Fase 2).

## 2. Tech Stack (Keputusan Final)
- **Backend:** Laravel, PHP 8.3, PostgreSQL (Supabase). Autentikasi admin: Laravel Auth.
- **Frontend:** Blade + Vite + modul JavaScript ES (vanilla) + Tailwind CSS, mobile-first. *(Tidak memakai Inertia/SPA. Jangan ganti tanpa persetujuan.)*
- **Realtime & signaling:** Supabase Realtime (channel **privat**, Presence, Broadcast).
- **Media P2P:** WebRTC (`RTCPeerConnection` + `RTCDataChannel`) dengan STUN/TURN.
- **Gambar & strip:** HTML5 Canvas (client-side).
- **Gestur:** `@mediapipe/tasks-vision` (HandLandmarker); WASM dan model dilayani dari domain sendiri.
- **QR:** pustaka JS client-side.
- **Test:** PHPUnit (Feature test diutamakan). **Format:** Laravel Pint.

### Dependensi yang Sudah Disetujui
Selain yang sudah ada di `composer.json`/`package.json`, hanya ini yang boleh ditambahkan tanpa bertanya: `@supabase/supabase-js`, `@mediapipe/tasks-vision`, `qrcode` (npm), `firebase/php-jwt` (composer, untuk menandatangani Guest/Room JWT). Dependensi lain → **minta persetujuan**. Periksa versi terpasang dengan `composer show --direct` dan `package.json` sebelum memakai API-nya.

## 3. Guardrails Ketat

### A. Privasi & Penyimpanan Media (ZERO VISITOR MEDIA STORAGE)
- **JANGAN PERNAH** menyimpan video atau foto pengunjung (termasuk strip akhir) di database, storage, log, maupun cache server.
- **Boleh disimpan:** aset desain yang diunggah **admin** (bingkai PNG, logo sponsor).
- Video live Duo **WAJIB** lewat WebRTC P2P. Foto antar-peserta dikirim lewat `RTCDataChannel`. **Dilarang** mengirim foto lewat Supabase Broadcast/Realtime atau endpoint Laravel.
- Penyusunan strip, filter, bingkai, dan stiker **WAJIB** di klien (HTML5 Canvas).
- Di Radar Matching, **jangan membuat `RTCPeerConnection` atau memanggil `addTrack`** sebelum request berstatus `accepted` di server dan kedua pihak sudah di topik `room:{room_token}` serta saling mengirim `READY`.

### B. Isolasi Event & Otorisasi Akses
- Radar dan inbox dipisah oleh `scope_key` (`global` atau `event:{id}`). Data kandidat, request, dan aset satu event **tidak boleh bocor** ke event lain.
- Semua topik Realtime **privat** dan dilindungi RLS pada `realtime.messages` berdasarkan klaim Guest/Room JWT (SRS bagian 5.2). Mengetahui nama topik tidak boleh cukup untuk bergabung.
- Kapasitas ruang (maks. 2) dan transisi state Request **ditegakkan di server**, bukan hanya di klien.
- **RLS wajib aktif di semua tabel `public`**, termasuk tabel bawaan Laravel, tanpa kebijakan untuk `anon`/`authenticated`.
- Admin hanya boleh mengakses event miliknya (Laravel Policy).

### C. Rahasia & Kredensial
- `service_role`, kunci penandatangan JWT, dan kredensial TURN **tidak pernah** ada di kode klien, repositori, atau log. Hanya lewat `.env` sisi server.
- Kredensial TURN dibuat server (`GET /api/ice-servers`), berumur singkat.
- Jangan membuat berkas `.env` berisi nilai nyata di repositori; gunakan `.env.example`.

### D. Dekorasi Independen
- Tidak ada kanvas kolaboratif. Setelah frame ke-4 diterima kedua sisi, WebRTC langsung ditutup (`peerConnection.close()`, `track.stop()`); tiap browser mendekorasi salinannya sendiri.

### E. Input & Tampilan
- Nama tampilan dan input pengunjung **selalu dirender sebagai teks** (tidak pernah HTML). SVG tidak diterima sebagai unggahan.

## 4. Struktur Direktori (Disetujui)
Struktur berikut **sudah disetujui**; folder di dalamnya boleh dibuat tanpa bertanya.
```text
arvella/
├── app/
│   ├── Http/Controllers/
│   │   ├── Admin/EventSessionController.php   # CRUD event, upload frame & sponsor
│   │   ├── BoothController.php                # Entry point Single, Invite, Event QR
│   │   └── Api/
│   │       ├── GuestSessionController.php     # Guest JWT, refresh
│   │       ├── RoomController.php             # Buat/join/complete ruang, kapasitas
│   │       ├── RadarRequestController.php     # Request/accept/decline/cancel
│   │       ├── IceServerController.php        # Kredensial STUN/TURN
│   │       ├── ReportController.php
│   │       └── MetricController.php
│   ├── Models/ (EventSession, EventFrame, DuoRoom, MatchRequest, Report, SessionMetric)
│   ├── Policies/
│   └── Console/Commands/PruneEphemeralData.php  # Pembersih terjadwal
├── resources/
│   ├── js/photobooth/
│   │   ├── camera.js         # getUserMedia, pilih perangkat, fallback unggah
│   │   ├── gesture.js        # HandLandmarker
│   │   ├── webrtc.js         # PeerConnection, DataChannel, ICE
│   │   ├── clock-sync.js     # Estimasi offset jam (ping-pong)
│   │   ├── radar.js          # Presence + alur Request/Accept via API
│   │   └── canvas-editor.js  # Strip, filter, frame, stiker, ekspor
│   └── views/ (booth/, admin/)
├── database/migrations/
├── tests/Feature/
├── docs/
│   ├── PRD_Arvella_v4.1.md
│   └── SRS_Arvella_v1.1.md
└── PLAN.md                    # diizinkan: rencana kerja aktif
```

## 5. Panduan Implementasi Fitur Kritis
Rujuk SRS untuk detail; berikut hal yang paling sering salah.

### 5.1 Shutter Sync Duo (SRS-FR-014)
- **Jangan** memakai `Date.now()` mentah dari satu sisi sebagai target bersama; jam perangkat bisa selisih beberapa detik.
- Lakukan estimasi offset (5 putaran ping-pong via DataChannel, ambil sampel RTT terkecil), kirim `target_timestamp = waktu_lokal_pengirim + 3000 ms`, penerima menghitung `target − offset`.
- Sisa waktu < 1000 ms saat diterima → batalkan (`COUNTDOWN_TOO_LATE`).
- Foto: tangkap dari `<video>` lokal → JPEG 0.85 → DataChannel dalam potongan ≤ 16 KiB → `FRAME_ACK`. Gagal/lewat 8 detik → pakai frame cadangan dari `<video>` remote. Tutup koneksi setelah `FRAME_ACK` frame 4 dari kedua sisi atau 10 detik.

### 5.2 Radar & Request (SRS-FR-011–013)
- Presence hanya berisi `guest_id`, `display_name`, `interests`, `status`.
- Request/accept/decline/cancel **lewat API Laravel**; server menentukan state dan menerbitkan `room_token`. Status: `pending` → `accepted | declined | expired | cancelled`. Timeout 20 detik; satu request keluar aktif; jeda 60 detik per pasangan; request bersilang → 409 `REQUEST_CROSSED`.
- Nama identitas ruang satu-satunya: **`room_token`** (jangan membuat `match_session_id`).

### 5.3 Gestur (SRS-FR-008)
- 5 jari 1000 ms → hitung mundur 3 detik; 3 jari → jepret dalam 1 detik; debounce 1500 ms setelah jepretan.
- Tombol shutter manual **selalu** tampil; gestur dimatikan otomatis jika model gagal dimuat atau FPS < 10.

### 5.4 Kamera & Canvas (catatan platform)
- Halaman kamera hanya lewat HTTPS; `<video playsinline>`; mulai kamera dari gestur pengguna (iOS Safari).
- Aset bingkai dimuat dengan `crossOrigin = "anonymous"` dan server mengirim header CORS yang sesuai, kalau tidak ekspor PNG gagal (*tainted canvas*).
- Batas ekspor: sisi terpanjang ≤ 4096 px, ≤ 16 megapiksel.

## 6. Aturan Kerja per Peran

| Peran | Boleh | Tidak boleh |
| :--- | :--- | :--- |
| **Plan** | Membaca PRD/SRS/kode, menulis `PLAN.md`, memecah per ID FR, menandai bagian rawan | Mengubah kode aplikasi |
| **Build** | Mengerjakan task sesuai `PLAN.md`, menulis test, migrasi, kode | Melebar ke task lain, mengubah PRD/SRS tanpa izin |
| **Agent ringan** | CSS/Tailwind, teks UI, rename, boilerplate CRUD, perbaikan kecil | Menyentuh **area rawan**: signaling WebRTC, shutter sync, Guest/Room JWT, RLS, otorisasi admin, isolasi `scope_key`, state Request |

**Area rawan** hanya dikerjakan oleh model build utama, dan perubahannya wajib disertai test.

## 7. Kapan Harus Bertanya (Jangan Menebak)
- PRD/SRS/`PLAN.md` bertentangan atau tidak menjelaskan sesuatu.
- Perlu mengubah skema database yang sudah ada, menambah dependensi di luar daftar, atau menghapus berkas.
- Perlu mengubah kontrak API atau protokol realtime di SRS.
- Muncul ide yang menyimpan media pengunjung di server, bahkan sementara.

## 8. Pengujian & Perintah
Perintah (dari Boost): `composer run dev`, `npm run build`, `php artisan test --compact`, `vendor/bin/pint --format agent` (jalankan Pint setelah mengubah PHP).

**Feature test wajib** (jangan dilewati meski aturan Boost berkata "bila bermakna"):
- Isolasi event: guest `event:A` tidak dapat mengambil token/topik `event:B` atau `global`.
- Otorisasi admin: admin X tidak dapat melihat/mengubah event admin Y.
- Kapasitas ruang: peserta ke-3 mendapat 409 `ROOM_FULL`; slot milik `guest_id` yang sama dapat bergabung ulang.
- State Request: `accepted` hanya oleh target; `expired` ditolak; `REQUEST_CROSSED`; jeda 60 detik; satu request keluar aktif.
- Guest token: ditolak untuk event nonaktif/di luar jadwal/mode dimatikan; kedaluwarsa 15 menit.
- Validasi unggahan admin (tipe, ukuran, kanal alpha, SVG ditolak) dan validasi slug (regex, kata cadangan).
- `session_metrics`: upsert harian, tidak menerima `guest_id`.
- RLS: semua tabel `public` berstatus RLS aktif (uji lewat query katalog).

Perubahan murni tampilan/gaya tidak perlu test (sesuai Boost).

### Pengujian Manual Sebelum Demo
- [ ] WebRTC antar-jaringan berbeda (Wi-Fi ke 4G) tersambung via TURN.
- [ ] Kamera lawan tidak menyala sebelum **Setuju**; tidak ada `RTCPeerConnection` sebelum `accepted`.
- [ ] Peserta event A tidak melihat peserta event B atau Global; token event A tidak bisa membuka topik event B.
- [ ] Selisih jepretan dua perangkat ≤ 300 ms pada jaringan seluler.
- [ ] Fallback unggah foto saat izin kamera ditolak; hitung mundur dapat dibatalkan oleh kedua pihak.
- [ ] Lawan memutus koneksi di tengah sesi → kedua pihak kembali ke lobi.
- [ ] Ekspor PNG strip (bingkai event) berhasil di Chrome Android dan Safari iOS; `window.print()` berfungsi.

## 9. Gaya Kerja Umum
- Ikuti konvensi kode yang ada; periksa berkas sejenis sebelum membuat yang baru.
- Gunakan `php artisan make:` untuk membuat berkas Laravel; sertakan `--no-interaction`.
- Model baru disertai factory dan seeder.
- Tanggapan ke pengguna ringkas: apa yang berubah, apa yang perlu dicek, satu langkah berikutnya.

## 10. Penyesuaian Terhadap Aturan Laravel Boost
Aturan Boost di bawah tetap berlaku, **kecuali** hal berikut yang secara khusus diizinkan untuk proyek ini:
1. **Dependensi:** daftar di bagian 2 sudah disetujui; selebihnya tetap perlu persetujuan.
2. **Folder baru:** struktur di bagian 4 sudah disetujui (termasuk `resources/js/photobooth/`, `docs/`, `app/Policies/`).
3. **Berkas dokumentasi:** `PLAN.md` dan berkas di `docs/` diizinkan; dokumentasi lain tetap hanya bila diminta.
4. **Test:** daftar di bagian 8 bersifat wajib untuk area keamanan, mengesampingkan "bila bermakna".
5. **Model baru:** model di bagian 4 sudah disetujui; model lain minta persetujuan.
6. **MCP Boost:** tool Boost (`database-schema`, `search-docs`, dll.) hanya tersedia bila MCP-nya dikonfigurasi di klien AI; jika tidak, gunakan perintah Artisan/shell biasa.

---

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
