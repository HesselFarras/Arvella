# Arvella

Web photobooth event dengan matchmaking, duo room, sponsor frame, dan print queue.

## Requirements

- PHP 8.3+
- Composer
- Node.js + npm
- SQLite untuk development
- HTTPS untuk camera/Bluetooth production

## Setup

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

Windows PowerShell memakai `Copy-Item` jika `copy` tidak tersedia.

## Development

```bash
php artisan serve
npm run dev
php artisan schedule:work
```

Buka:

```text
http://127.0.0.1:8000
```

## Development accounts

Seeder membuat akun:

```text
Organizer: organizer@example.com / password
Operator: operator@example.com / password
```

Ganti password sebelum deployment.

## Routes utama

```text
/start       Guest event access
/booth       Offline booth
/event/{code} Event guest
/duo/{token} Duo room
/login       Organizer/operator login
/organizer   Create event
/dashboard/{code} Organizer dashboard
/operator    Print operator
/reports     Moderation reports
```

## Scheduled tasks

Jalankan worker scheduler di production:

```bash
php artisan schedule:work
```

Scheduler menangani:

- expired guest/photo purge
- expired duo room purge
- stalled print job recovery

## Production checklist

- [ ] `APP_ENV=production`
- [ ] `APP_DEBUG=false`
- [ ] `APP_URL` memakai HTTPS
- [ ] Ganti password seeded accounts
- [ ] Pakai PostgreSQL/MySQL, bukan SQLite untuk event besar
- [ ] Pakai private object storage
- [ ] Jalankan queue/scheduler worker
- [ ] Konfigurasi TURN server untuk WebRTC
- [ ] Uji printer hardware target
- [ ] Uji Chrome Android/Desktop dan Safari iOS
- [ ] Backup database
- [ ] Review security headers/CSP
- [ ] Jangan expose `.env`, raw token, atau private photo URL

## Verification

```bash
php artisan test
npm run build
```
