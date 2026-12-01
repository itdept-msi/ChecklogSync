# Checklog Sync Manager (Laravel 13)

Aplikasi lokal terpisah untuk memantau dan menjalankan sinkronisasi Checklog WDMS ke SecurityApp.

## Teknologi
- Laravel 13
- Blade + Tailwind CSS (dashboard sederhana memakai CSS mandiri)
- SQLite untuk riwayat sinkronisasi
- PostgreSQL WDMS sebagai sumber Checklog
- Laravel HTTP Client untuk mengirim data ke SecurityApp
- Docker Compose

## Penting: starter project, belum integrasi produksi
Folder ini berisi file aplikasi yang akan disalin ke project Laravel 13 baru. Logika sinkronisasi aktual sengaja belum ditebak: endpoint SecurityApp, skema payload, filter anggota terjadwal, autentikasi, dan aturan waktu harus diambil dari script `SecurityApp_CheckLog_Sync.py` yang saat ini berjalan.

Jangan jalankan sinkronisasi produksi sebelum integrasi script lama selesai dan diuji.

## 1. Buat project Laravel 13
Pastikan PHP 8.4+ dan Composer tersedia di komputer pengembangan.

```powershell
mkdir D:\Application\ChecklogSync
cd D:\Application\ChecklogSync
composer create-project laravel/laravel:^13.0 .
```

## 2. Salin file starter
Salin isi folder `laravel-overlay` dari paket ini ke root project Laravel yang baru. Izinkan penggabungan folder `app`, `database`, `resources`, dan `routes`.

## 3. Siapkan SQLite
Buat file database:

```powershell
New-Item database\database.sqlite -ItemType File
```

Atur `.env`:

```env
APP_NAME="Checklog Sync Manager"
APP_ENV=local
APP_DEBUG=false
APP_URL=http://localhost:8000

DB_CONNECTION=sqlite
DB_DATABASE=database/database.sqlite

WDMS_HOST=192.168.1.100
WDMS_PORT=5432
WDMS_DATABASE=nama_database_wdms
WDMS_USERNAME=readonly_user
WDMS_PASSWORD=GANTI_PASSWORD

SECURITYAPP_API_BASE_URL=https://patroli.mitrasaruta.co.id
SECURITYAPP_API_TOKEN=GANTI_TOKEN
```

Jangan membagikan `.env` atau memasukkan kredensial ke Git.

## 4. Migrasi dan jalankan
```powershell
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

Buka `http://localhost:8000`.

## 5. Endpoint dashboard
- `GET /` — dashboard
- `GET /api/status` — status konfigurasi
- `GET /api/logs` — riwayat sinkronisasi
- `POST /api/sync` — pemicu sinkronisasi (saat ini memberi respons belum terintegrasi)

## Docker
Dockerfile dan docker-compose.yml disediakan sebagai contoh. Jalankan dari root project Laravel setelah file overlay disalin dan `.env` diisi:

```powershell
docker compose up -d --build
```

Dashboard belum dilengkapi autentikasi. Untuk tahap awal, bind port hanya ke localhost atau jaringan internal tepercaya. Jangan expose dashboard ke internet.
