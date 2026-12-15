# App Dev Tracker

Portal pengajuan dan tracking project pengembangan aplikasi menggunakan Laravel 12, Filament 3, dan PostgreSQL.

## Setup lokal

1. Pastikan PHP 8.2+, Composer, PostgreSQL, dan Mailpit tersedia.
2. Buat database PostgreSQL bernama `tracker_app`.
3. Jalankan:

   ```powershell
   composer install
   Copy-Item .env.example .env
   php artisan key:generate
   ```

4. Sesuaikan kredensial PostgreSQL, `SYSTEM_ANALYST_EMAIL`, `IT_HEAD_EMAIL`, serta SMTP/Mailpit di `.env`.
5. Migrasikan database dan buat akun staf Filament:

   ```powershell
   php artisan migrate
   php artisan make:filament-user
   ```

6. Jalankan aplikasi dan scheduler:

   ```powershell
   php artisan serve
   ```

   Di terminal kedua:

   ```powershell
   php artisan schedule:work
   ```

Portal pengajuan tersedia di `/`, sedangkan panel internal tersedia di `/admin`. Email lokal dapat ditangkap Mailpit pada port SMTP `1025`.

## Alur yang tersedia

- Pengajuan publik, validasi PDF, email System Analyst, dan unduhan template Word.
- Pemeriksaan/penolakan pengajuan, approval Head Department IT, pembuatan ID `YYMM-NNN-Nama-Project`, dan tracking publik.
- Jadwal Functional Document dan development, objective, progress, serta perhitungan SLA.
- Upload tanda tangan pemohon dan Head Department IT dengan link bertoken; masa berlaku tanda tangan pemohon adalah 30 hari.
- Pencatatan IAT, form UAT tanpa login, upload dokumen UAT bertanda tangan, audit log, dan penutupan project.

Dokumen disimpan di local private storage dan tidak disajikan melalui URL publik tanpa token. Untuk deployment, gunakan storage privat yang sesuai, konfigurasi mail sungguhan, HTTPS, backup, serta jalankan scheduler Laravel secara persisten.

## Pemeriksaan

```powershell
php artisan test
```
