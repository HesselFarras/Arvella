# Test Mode Duo

## Yang Sudah Diperbaiki

**Bug ICE Candidates**: Host nahan candidates sampai remote description ready. Sekarang langsung kirim begitu ada.

## Cara Test

### 1. Jalankan dev server
```bash
php artisan serve
```

### 2. Buka 2 browser/tab berbeda

**Tab 1 (Host)**:
- Buka http://127.0.0.1:8000/duo
- Centang consent
- Isi nama tampilan
- Klik "Masuk kamera"
- Salin link undangan yang muncul

**Tab 2 (Guest)**:
- Paste link undangan dari host
- Atau buka http://127.0.0.1:8000/duo lalu masukkan kode room
- Centang consent, izinkan kamera
- Klik "Setuju & masuk berdua"

### 3. Yang Harus Terjadi

✅ Host lihat video lokal sendiri
✅ Guest lihat video lokal sendiri
✅ Setelah 2-5 detik, kedua sisi lihat video remote (satu sama lain)
✅ Status "Koneksi kamera siap"
✅ Button "Siap? Mulai foto bareng" aktif

### 4. Jika Masih Gagal

**Cek browser console** (F12 → Console):
- Error "Izin kamera ditolak" → Allow camera permission
- Error WebRTC → Pastikan HTTPS atau localhost
- Status stuck "Menunggu perangkat kedua" → Cek network tab, polling API jalan?

**Cek network** (F12 → Network → filter: duo):
- POST `/api/duo/rooms` → 201 (host buat room)
- POST `/api/duo/{token}/signal` → 200 (kirim offer/answer/candidate)
- GET `/api/duo/{token}/state` → 200 (polling tiap detik)

**NAT/Firewall Issue**:
Tambahkan TURN server di `.env`:
```
TURN_SERVER_URL=turn:your-turn-server.com:3478
TURN_SERVER_USERNAME=your-username
TURN_SERVER_PASSWORD=your-password
```

Restart server setelah ubah `.env`.

## Troubleshooting

### Video remote tidak muncul
1. Buka DevTools kedua tab
2. Lihat console errors
3. Cek Network tab → filter "signal" dan "state"
4. Pastikan polling API return `guest_signals` / `host_signals` tidak kosong

### Stuck di "Menunggu..."
- Polling mungkin error. Cek console.
- Room expired (2 jam). Buat room baru.
- Browser tidak support WebRTC (Safari lama, IE).

### Candidates tidak sampai
Fixed. Sekarang kirim langsung tanpa nunggu remote description.

## TURN Server (Optional untuk Production)

Localhost/LAN biasanya jalan tanpa TURN. Tapi untuk internet/strict NAT, butuh TURN server:

**Free TURN providers**:
- Metered.ca (free tier)
- Twilio TURN
- Self-host coturn

Tanpa TURN, WebRTC fallback ke STUN (Google public STUN sudah ada di code).
