# Instalasi

## Kebutuhan

- PHP 8.2–8.4, ekstensi PDO MySQL, PDO SQLite (testing), mbstring, openssl, curl, fileinfo, zip, DOM, XML.
- Composer 2, Node.js 20.19+ dan npm.
- MySQL 8 dan Redis 7. Docker Compose opsional tetapi disediakan untuk lingkungan yang konsisten.

## Konfigurasi baru

```powershell
Copy-Item .env.example .env
```

Isi DB_PASSWORD dan MYSQL_ROOT_PASSWORD dengan nilai berbeda yang kuat sebelum menjalankan Compose. Contoh env menggunakan DB_PORT=3307 agar tidak berbenturan dengan XAMPP 3306. Untuk database sendiri, sesuaikan host, port, username, dan password.

```powershell
docker compose up -d
composer install
php artisan key:generate
npm ci
php artisan migrate --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Laravel 11 yang diminta sudah berakhir dukungan keamanan dan versi terkunci memiliki advisori Composer. Composer modern dapat memblokir instalasi: untuk reproduksi **development lokal saja**, gunakan `composer install --no-security-blocking`. Tidak ada konfigurasi global Composer atau TLS yang dinonaktifkan oleh proyek. Upgrade framework ke versi yang masih didukung dan audit ulang wajib dilakukan sebelum deployment publik. `composer audit` saat ini memang gagal; ini bukan hasil pemeriksaan keamanan yang lulus.

Buka http://127.0.0.1:8000. Jalankan server, queue, dan scheduler pada terminal terpisah:

```powershell
php artisan queue:work redis --queue=default --tries=3 --timeout=60
php artisan schedule:work
```

Predis digunakan sehingga ekstensi PHP Redis native tidak diperlukan. Redis hanya mendengarkan loopback dalam Compose. Jangan mengekspos port Redis langsung ke internet. Cache dan sesi default menggunakan database agar login tetap berjalan jika Redis belum aktif. Health check queue pada Settings khusus admin; status worker hanya dilaporkan setelah job benar-benar diproses.

## Mode demo development

Atur `APP_ENV=local` dan `DEMO_MODE=true`, lalu:

```powershell
php artisan config:clear
php artisan db:seed
```

Login memakai username. Instalasi development baru: `demo` / `DemoOsint2026!`. Akun admin lokal saat ini memakai username `fachry` dan password yang ditetapkan pengguna. Email hanya data kontak. Migrasi memberi akun lama username `user_ID` tanpa menghapus data.

Seed idempotent menghasilkan 3 proyek, 144 postingan, 288 komentar, 432 label fixture manual, serta 3 notifikasi contoh. Username diawali demo_, source link null, model version demo-fixtures-v1. Dataset tidak dihasilkan dari API atau model NLP. Pendaftaran akun baru tetap kosong dan tidak mewarisi data demo. Production mengabaikan DEMO_MODE dan tidak menampilkan proyek/postingan demo. Seeder demo menolak lingkungan di luar local/testing.

## Lingkungan yang sudah disiapkan di komputer ini

PHP: `D:\xampp\php\php.exe`. Database aktif XAMPP terdeteksi MariaDB 10.4.32, bukan MySQL 8. Database khusus `social_intelligence` telah dibuat dan migration/seed sudah dijalankan menggunakan koneksi MySQL PDO. `.env` lokal menggunakan port 3306 dan akun root XAMPP yang sudah ada; `.env.example` tidak memuat kredensial produksi. Konfigurasi ini hanya untuk development lokal.

```powershell
.\scripts\serve.ps1
.\scripts\test.ps1
```

Redis/Docker tidak tersedia saat implementasi, sehingga Compose MySQL 8 dan worker Redis belum dapat diverifikasi pada mesin ini. UI menunjukkan `unavailable` dan `Belum terverifikasi`, bukan status berhasil palsu. Setelah memasang Docker, gunakan environment Compose di atas dan jalankan queue health check untuk verifikasi end-to-end.

## Retensi

`php artisan data:prune` hanya menampilkan jumlah postingan yang memenuhi batas umur koleksi tiap pengguna. `php artisan data:prune --execute` menghapus postingan tersebut, analisisnya, komentar/replies turunan, dan metrik engagement. Scheduler mengeksekusi perintah ini setiap hari pukul 02:00 menurut APP_TIMEZONE. Jalankan scheduler hanya setelah kebijakan retensi disepakati dan backup tersedia. Audit menyimpan jumlah dan cutoff tanpa teks konten atau token.

## Apache dan keamanan dokumen

Gunakan virtual host dengan DocumentRoot menunjuk `D:/xampp/htdocs/osint/public`, bukan root proyek. Root `.htaccess` menolak akses agar `.env`, source, dan vendor tidak dapat dibaca. Untuk virtual host Apache, izinkan override untuk direktori public dan tambahkan aturan izin secara eksplisit di blok Directory. Alternatif termudah development adalah `artisan serve` di atas. Jangan membuka `http://localhost/osint/` sebagai document root proyek.

Untuk deployment nanti: framework didukung, HTTPS, APP_DEBUG=false, DEMO_MODE=false, cookie secure, secret manager, kredensial database khusus, backup terenkripsi, process supervisor, pengujian MySQL 8/Redis, privacy notice, deletion workflow, dan review Meta permissions. Meta OAuth dan AI belum diimplementasikan pada Phase 1; mengisi env belum mengaktifkannya.

## Pengujian

```powershell
php artisan test
vendor\bin\pint --test
npm run build
npm audit
composer audit
```

PHPUnit dipaksa menggunakan SQLite in-memory, bukan database development. Jangan gunakan `migrate:fresh` pada database berisi data penting. Untuk smoke test cookie/CSRF terhadap server lokal yang sedang berjalan: `node scripts/http-smoke.mjs`.

## Perubahan login username

Login sekarang hanya menerima username dan password. Email tetap tersedia sebagai kontak saat registrasi. Username baru harus unik, 3–50 karakter, dengan huruf kecil, angka, titik, garis bawah, atau tanda minus. Akun lama mendapat username user_ID pada migrasi tanpa mengubah proyeknya. Akun admin lokal yang telah dikonfigurasi memakai username fachry; password disimpan sebagai hash dalam database dan tidak ditulis pada source code. Sesi lama admin dibatalkan saat perubahan kredensial.

Smoke test default memakai akun seed demo pada instalasi baru. Untuk akun lokal yang sudah diganti, set SMOKE_USERNAME dan SMOKE_PASSWORD pada environment terminal sebelum menjalankan node scripts/http-smoke.mjs, lalu hapus variabel tersebut setelah selesai.
