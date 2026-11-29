# Social Intelligence OSINT

Menu utama terbaru: **Social Media** (Instagram, Facebook, Threads, TikTok, X), **Berita Online**, dan **Hot Topik**. Lihat [panduan Discovery](docs/DISCOVERY.md) untuk cakupan sumber, pencarian berita langsung, dan metode peringkat topik. Menu pencarian akun sendiri telah dihapus dan data lama disembunyikan dari alur publik.

Platform social listening Instagram & Threads. Mendukung proyek isu lintas akun publik, impor dataset, kolektor publik berbasis izin, dan analitik cakupan sumber. Dibangun dengan Laravel 11, Vue 3, Vite, Tailwind CSS, komponen shadcn-vue berbasis Reka UI, ECharts, Sanctum, Eloquent, dan konfigurasi Redis Queue.

Panduan terbaru: [Public Listening](docs/PUBLIC_LISTENING.md). Pencarian keyword global seluruh Instagram tidak tersedia; uji akses hashtag publik saat ini ditolak Meta dengan kode 10. Proyek isu dan impor CSV dapat dipakai tanpa koneksi akun.

## Jalankan versi lokal yang sudah disiapkan

```powershell
.\scripts\https-local.ps1 start
```

Buka [https://osint.test:8443](https://osint.test:8443). HTTPS lokal telah disiapkan pada komputer ini; lihat [panduan HTTPS lokal](docs/LOCAL_HTTPS.md).

Login memakai username, bukan email. Akun admin lokal saat ini: `fachry` (password sesuai pengaturan pengguna). Kredensial seeder untuk instalasi development baru:

- Username seed development baru: `demo`
- Password: `DemoOsint2026!`

Mode demo memuat 3 proyek, 144 postingan, dan 288 komentar sintetis. Label sentimen adalah fixture manual, **bukan hasil inferensi AI atau koleksi API**. Akun baru memiliki workspace kosong. Data demo tidak disajikan di production meskipun flag demo salah diaktifkan.

## Yang sudah berfungsi

- Registrasi, login/logout, validasi password, CSRF, sesi Sanctum, rate limiting, dan role analyst/admin/viewer.
- Scope per pengguna untuk proyek, postingan, komentar, detail, akun, notifikasi, dan laporan.
- Dashboard dark responsive, sidebar, global search, filter tanggal/proyek/platform/keyword, grafik interaktif, loading/empty/error states.
- Pencarian literal pada konten tersimpan, filter sentimen/topik/emosi, pagination SQL, detail konteks postingan dan komentar.
- Statistik sentimen, hashtag, topik, engagement yang tersedia, dan akun dalam dataset.
- Halaman integrasi membaca status koneksi nyata dari database; token OAuth menggunakan encrypted casts dan tidak diserialisasi.
- Notification center dengan aksi tandai dibaca, pengaturan profil/password, kebijakan retensi per pengguna.
- Seluruh migration/model domain yang diminta, constraint deduplikasi, indeks, audit log, seeder idempotent.
- Konfigurasi Redis/Predis, queue health job khusus admin, status layanan yang jujur, scheduler retensi dan dry run.
- Docker Compose MySQL 8 dan Redis 7, OpenAPI, unit/feature tests, serta live HTTP smoke test.

## Batas Phase 1

CRUD proyek dan koleksi terjadwal dimulai pada Phase 2. OAuth akun resmi dan pagination postingan tersedia sebagai implementasi awal Phase 3; pencarian publik dan pengelolaan token lengkap masih berlanjut. FastAPI dan NLP Indonesia pada Phase 4. Baseline/anomaly alerts dan generator laporan pada Phase 5. PDF/Excel/CSV serta deployment pada Phase 6. UI menyebutkan fase tersebut tanpa menyediakan tombol aksi palsu. Kini tersedia implementasi awal OAuth resmi dan sinkronisasi akun yang diotorisasi; akses nyata tetap memerlukan aplikasi Meta dan callback HTTPS.

Lingkungan lokal yang diverifikasi menggunakan PHP 8.2.12 dan **MariaDB 10.4.32 milik XAMPP**, bukan MySQL 8. MySQL 8 dan Redis disediakan melalui Compose tetapi belum diuji karena Docker/Redis belum tersedia di mesin ini. Login/dashboard tetap berjalan memakai sesi dan cache database. Uji antrean menampilkan error jika Redis tidak tersedia.

**Batas keamanan aktual:** Laravel 11 sudah berakhir dukungan keamanan. Composer audit pada versi terkunci melaporkan 5 advisori pada framework, termasuk critical. Versi 11 dipertahankan sesuai spesifikasi hanya untuk development lokal; proyek ini belum siap deployment publik. Instalasi Composer lokal mungkin memerlukan flag `--no-security-blocking`. TLS dan konfigurasi Composer global tidak dinonaktifkan. Upgrade framework dan audit ulang sebelum produksi. Rujukan: [Laravel release support](https://laravel.com/docs/11.x/releases).

## Instalasi dan dokumentasi

- [Panduan instalasi lengkap](docs/INSTALLATION.md), termasuk MySQL 8, Redis, XAMPP, worker, scheduler, dan Apache.
- [Analisis kebutuhan dan arsitektur](docs/ARCHITECTURE.md).
- [ERD database](docs/ERD.md).
- [OpenAPI 3.0](docs/openapi.json); setelah login tersedia juga di `/api/openapi`, dapat diimpor ke Swagger Editor/Postman.
- [Hasil verifikasi dan batas yang belum diuji](docs/VALIDATION.md).

```powershell
Copy-Item .env.example .env
# Isi DB_PASSWORD dan MYSQL_ROOT_PASSWORD untuk Compose.
docker compose up -d
composer install --no-security-blocking
php artisan key:generate
npm ci
php artisan migrate --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Aktifkan DEMO_MODE=true hanya untuk development, lalu jalankan `php artisan db:seed`. `.env.example` default menonaktifkan demo. DocumentRoot Apache wajib menunjuk folder `public/`; root repository diblokir agar konfigurasi tidak terpapar.

## Pengujian

```powershell
.\scripts\test.ps1
# Atau:
php artisan test
php vendor/bin/pint --test
npm run build
node scripts/http-smoke.mjs
```

Smoke test memerlukan server lokal serta demo aktif. PHPUnit menggunakan SQLite in-memory terisolasi. Retensi dapat diperiksa dengan `php artisan data:prune`; tambahkan `--execute` untuk benar-benar menghapus data yang memenuhi cutoff. Jangan menjalankan `migrate:fresh` pada database yang berisi data penting.

Tidak menggunakan Prisma, scraping, browser login media sosial, cookie extraction, atau bypass API.

## Status data nyata

Mode demo pada instalasi lokal sudah dinonaktifkan. OAuth Instagram/Threads, penyimpanan token terenkripsi, sinkronisasi akun terotorisasi, pagination postingan, dan status coverage tersedia. Worker lokal menggunakan database queue karena Redis belum tersedia. **Belum ada data nyata yang berhasil diambil**: aplikasi Meta Developer, kredensial, callback HTTPS, dan otorisasi akun belum disiapkan. Baca [panduan data nyata](docs/REAL_DATA_SETUP.md) atau buka halaman Integrations.

Pengujian terbaru: 35 tests lulus (151 assertions), termasuk kontrak OAuth/collection dengan Http::fake. Hasil tersebut tidak menggantikan validasi end-to-end Meta. Koleksi komentar/replies terbatas 25 awal per postingan dan tidak diklaim lengkap. Data nyata tidak diberi sentimen palsu; statusnya UNANALYZED sampai AI dihubungkan.

## Unified login

Backend awal kini mendukung mode Instagram Unified login dengan Configuration ID, Graph Facebook, verifikasi App ID/token/expiry, dan pemilihan ID akun Instagram eksplisit. Konfigurasi publik dari dashboard Meta telah disimpan pada .env lokal; App Secret dan ID akun tetap perlu diisi pengguna. [Panduan konfigurasi Unified](docs/REAL_DATA_SETUP.md). Pengujian terkini: 41 tests, 178 assertions, seluruhnya lulus; belum ada otorisasi akun Meta nyata.
