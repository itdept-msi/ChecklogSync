# Checklog Sync Manager

Aplikasi lokal untuk memantau dan menjalankan sinkronisasi checklog dari database WDMS ke SecurityApp.

## Struktur project

Repository ini menggunakan satu aplikasi Laravel di root repository. Tidak ada lagi project Laravel kedua di dalam folder `laravel/` atau folder overlay terpisah.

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
- Docker Desktop dengan Docker Compose (direkomendasikan untuk PostgreSQL)
- Node.js hanya jika mengubah atau membangun asset frontend

## Persiapan konfigurasi

Jalankan dari root repository:

```powershell
Copy-Item .env.example .env
```

Edit `.env` dan isi nilai berikut:
- `APP_KEY`: biarkan kosong dahulu, kemudian generate dengan Artisan.
- `DB_PASSWORD`: password kuat untuk PostgreSQL lokal.
- `WDMS_*`: host, database, username read-only, dan password WDMS.
- `SECURITYAPP_API_TOKEN`: token API SecurityApp.

Jangan commit file `.env`, token, password, atau kredensial lainnya.

Generate application key:

```powershell
composer install
php artisan key:generate
```

## Menjalankan dengan Docker (direkomendasikan)

Pastikan Docker Desktop berjalan, lalu:

```powershell
docker compose up -d --build
```

Docker Compose akan:
1. Menjalankan PostgreSQL 17.
2. Menunggu PostgreSQL siap.
3. Membangun aplikasi Laravel dari root repository.
4. Menjalankan migrasi database saat container aplikasi mulai.
5. Menyediakan dashboard di http://localhost:8000.

Periksa status:

```powershell
docker compose ps
docker compose logs -f checklog-sync-manager
```

Hentikan aplikasi:

```powershell
docker compose down
```

Data PostgreSQL tetap tersimpan di named volume `checklog_sync_pgdata`. Jangan gunakan `docker compose down -v` kecuali memang ingin menghapus data database.

## Menjalankan Laravel langsung dari PowerShell

Jika ingin menjalankan PHP di host Windows, jalankan PostgreSQL saja melalui Docker:

```powershell
docker compose up -d db
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

Pastikan `DB_HOST=127.0.0.1` di file `.env`. Buka http://127.0.0.1:8000.

## Endpoint dashboard

- `GET /` — dashboard.
- `GET /api/status` — status konfigurasi.
- `GET /api/logs` — riwayat sinkronisasi.
- `POST /api/sync` — pemicu sinkronisasi.

## Status integrasi dan keamanan

Mesin sinkronisasi masih perlu diintegrasikan dengan aturan dari script `SecurityApp_CheckLog_Sync.py`. Jangan menganggap tombol/API sinkronisasi sudah mengirim data produksi sebelum integrasi tersebut selesai dan diuji.

Dashboard dan endpoint API saat ini belum dilengkapi autentikasi. Port Docker hanya di-bind ke `127.0.0.1`; jangan expose aplikasi ke internet atau jaringan yang tidak tepercaya sebelum autentikasi dan otorisasi diterapkan.

## Catatan keamanan kredensial

File `.env` sempat masuk ke riwayat Git. File tersebut sudah dihapus dari versi terbaru dan diabaikan oleh Git, tetapi isi commit lama masih dapat dilihat di riwayat repository. Setelah menarik perubahan ini, buat `APP_KEY` baru dan ganti kredensial apa pun yang pernah dimasukkan ke file `.env` yang ter-commit.
