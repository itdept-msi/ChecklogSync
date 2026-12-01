# Checklog Sync Manager

Aplikasi lokal untuk memantau dan menjalankan sinkronisasi checklog dari database WDMS ke SecurityApp.

## Struktur project

Repository ini menggunakan satu aplikasi Laravel di root repository.

```text
ChecklogSync/
├── app/
├── bootstrap/
├── config/
├── database/
├── public/
├── resources/
├── routes/
├── storage/
├── tests/
├── .env.example
├── artisan
├── composer.json
├── Dockerfile
└── docker-compose.yml
```

## Persyaratan

- PHP 8.4+
- Composer 2
- Node.js 20+ dan npm
- PostgreSQL lokal (Windows) atau PostgreSQL Docker

## Persiapan konfigurasi

Jalankan dari root repository:

```powershell
Copy-Item .env.example .env
```

Edit `.env`:
- Atur `APP_ENV=local` dan `APP_DEBUG=true` selama pengembangan lokal.
- Isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` sesuai PostgreSQL aplikasi.
- Isi `WDMS_*` dengan kredensial read-only database WDMS.
- Isi `SECURITYAPP_API_BASE_URL` dan `SECURITYAPP_API_TOKEN`.

Jangan commit file `.env`, token, password, atau kredensial lainnya.

Install dependency dan siapkan key:

```powershell
composer install
php artisan key:generate
npm install
```

## Menjalankan lokal di Windows (direkomendasikan)

Gunakan PostgreSQL Windows yang sudah terpasang. Jika PostgreSQL Windows berjalan pada port standar, gunakan `DB_HOST=127.0.0.1` dan `DB_PORT=5432`. Pastikan database dan user pada `.env` sudah dibuat.

Jalankan migrasi:

```powershell
php artisan migrate
```

Jalankan Laravel di terminal pertama:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Jalankan Vite di terminal PowerShell kedua:

```powershell
npm run dev
```

Biarkan kedua terminal tetap berjalan. Buka http://127.0.0.1:8000.

Untuk membuat asset production:

```powershell
npm run build
```

## Menggunakan PostgreSQL Docker (opsional)

Compose hanya menyediakan database pada port host `5433`; tidak menjalankan aplikasi Laravel. Pastikan `.env` menggunakan `DB_HOST=127.0.0.1` dan `DB_PORT=5433` jika memakai database Docker.

```powershell
docker compose up -d db
php artisan migrate
```

Hentikan database Docker tanpa menghapus data:

```powershell
docker compose stop db
```

Data PostgreSQL tersimpan di named volume `checklog_sync_pgdata`. Jangan gunakan `docker compose down -v` kecuali memang ingin menghapus data database.

## Endpoint dashboard

- `GET /` — shell dashboard React.
- `GET /api/status` — status konfigurasi.
- `GET /api/logs` — riwayat sinkronisasi.
- `GET /api/settings/schedule` — pengaturan jadwal.
- `PUT /api/settings/schedule` — menyimpan pengaturan jadwal.
- `POST /api/sync` — pemicu sinkronisasi (belum aktif sampai integrasi selesai).

## Status integrasi dan keamanan

Mesin sinkronisasi masih perlu diintegrasikan dengan aturan dari script `SecurityApp_CheckLog_Sync.py`. Endpoint sinkronisasi saat ini belum mengirim data. Jangan menganggap sinkronisasi produksi sudah berjalan sebelum integrasi selesai dan diuji.

Dashboard dan endpoint API saat ini belum dilengkapi autentikasi. Jangan expose aplikasi ke internet atau jaringan yang tidak tepercaya sebelum autentikasi dan otorisasi diterapkan.

## Catatan keamanan kredensial

File `.env` pernah masuk ke riwayat Git. Walaupun file tersebut sudah dihapus dari versi terbaru dan diabaikan Git, isi commit lama masih dapat dilihat di riwayat repository. Ganti kredensial apa pun yang pernah dimasukkan ke file `.env` yang ter-commit.
