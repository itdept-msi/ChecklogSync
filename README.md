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
- PostgreSQL lokal (Windows)

## Persiapan konfigurasi

Jalankan dari root repository:

```powershell
Copy-Item .env.example .env
```

Edit `.env`:
- Atur `APP_ENV=local` dan `APP_DEBUG=true` selama pengembangan lokal.
- Isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` sesuai PostgreSQL aplikasi.
- Isi `WDMS_*` dengan kredensial read-only database WDMS.
- Isi `WDMS_TABLE`, `WDMS_EMPLOYEE_CODE_COLUMN`, dan `WDMS_PUNCH_TIME_COLUMN` sesuai struktur database WDMS. Default disiapkan untuk tabel transaksi ZKTeco `iclock_transaction` (`emp_code`, `punch_time`).
- Isi `SECURITYAPP_API_BASE_URL` dan `SECURITYAPP_API_TOKEN`. Token harus sama dengan `CHECKLOG_INTEGRATION_TOKEN` di `.env` SecurityApp.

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

## Endpoint dashboard

- `GET /` — shell dashboard React.
- `GET /api/status` — status konfigurasi.
- `GET /api/logs` — riwayat sinkronisasi.
- `GET /api/settings/schedule` — pengaturan jadwal.
- `PUT /api/settings/schedule` — menyimpan pengaturan jadwal.
- `POST /api/sync` — pemicu sinkronisasi Laravel langsung.

## Integrasi langsung WDMS -> SecurityApp

ChecklogSync membaca PostgreSQL WDMS menggunakan koneksi Laravel `wdms`, mengelompokkan punch menjadi satu record per employee dan tanggal (punch pertama = check-in, punch terakhir = check-out), lalu mengirim batch JSON ke endpoint SecurityApp. Tidak ada proses Python atau container yang diperlukan.

Default WDMS ditujukan untuk tabel transaksi ZKTeco:
- Tabel: `iclock_transaction`
- Kode pegawai: `emp_code`
- Waktu punch: `punch_time`

Sesuaikan ketiga variabel tersebut jika skema WDMS berbeda. Kode pegawai WDMS dicocokkan dengan kolom `users.memberCode` di SecurityApp. Setiap pengguna hanya memiliki satu record per tanggal; record yang sudah ada tidak ditimpa.

### Konfigurasi SecurityApp

Di `.env` SecurityApp, tambahkan:
```dotenv
CHECKLOG_INTEGRATION_TOKEN=BUAT_TOKEN_ACAK_PANJANG_DAN_RAHASIA
CHECKLOG_INTEGRATION_MAX_BATCH=1000
```

Isi `SECURITYAPP_API_TOKEN` pada ChecklogSync dengan token yang sama. Jangan commit token ke Git. Setelah mengubah `.env`, jalankan:
```powershell
php artisan config:clear
php artisan config:cache
```

Endpoint penerima: `POST /api/integrations/checklogs` dengan header Bearer token dan body `{"records":[...]}`. Respons melaporkan jumlah diterima, tersimpan, duplikat, dan ditolak.

### Menjalankan dan menguji

Pastikan akun database WDMS hanya memiliki izin baca. Periksa status dashboard sampai database lokal, WDMS, dan API SecurityApp berstatus terhubung. Jalankan sinkronisasi manual pertama kali dan periksa riwayat serta hasil pada menu Check Log SecurityApp. Jadwal otomatis menjalankan perintah Laravel `checklog:sync`.

Sinkronisasi membaca ulang rentang `WDMS_LOOKBACK_DAYS` (default 7 hari). Duplikasi pada SecurityApp dilewati sehingga pengulangan aman, dan data lama tidak ditimpa.

## Catatan keamanan kredensial

File `.env` pernah masuk ke riwayat Git. Walaupun file tersebut sudah dihapus dari versi terbaru dan diabaikan Git, isi commit lama masih dapat dilihat di riwayat repository. Ganti kredensial apa pun yang pernah dimasukkan ke file `.env` yang ter-commit.
