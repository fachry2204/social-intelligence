# Mengaktifkan data nyata

Status 7 November 2026: kredensial Instagram telah tersambung dan data akun sendiri tersedia. Proyek isu publik serta impor CSV sudah tersedia; akses API hashtag publik masih ditolak Meta (kode 10). Lihat docs/PUBLIC_LISTENING.md untuk cakupan terbaru. Petunjuk di bawah menjelaskan konfigurasi OAuth; bukan syarat membuat proyek atau mengimpor dataset publik.

## 1. Buat aplikasi Meta Developer

Buka https://developers.facebook.com/apps/ dengan akun Anda dan buat aplikasi untuk use case Instagram/Threads yang sesuai. Tambahkan akun Anda sebagai role/tester sesuai konfigurasi produk. Penyelesaian registrasi developer, verifikasi, persetujuan ketentuan, dan otorisasi akun harus Anda lakukan sendiri.

Instagram: gunakan Instagram API with Instagram Login untuk akun profesional Business/Creator. Ambil Instagram App ID dan Instagram App Secret dari konfigurasi produk Instagram; jangan tertukar dengan kredensial aplikasi induk. Scope yang diminta kode: instagram_business_basic dan instagram_business_manage_comments.

Threads: aktifkan Threads API. Gunakan Threads App ID dan Threads App Secret untuk produk tersebut. Scope yang diminta kode: threads_basic dan threads_read_replies. Akses akun di luar tester/role serta izin tambahan mengikuti App Review dan persetujuan Meta.

## 2. Callback HTTPS pada origin aplikasi yang sama

HTTPS lokal sekarang tersedia di https://osint.test:8443. Callback Instagram: https://osint.test:8443/oauth/instagram/callback. Callback Threads: https://osint.test:8443/oauth/threads/callback. Baca LOCAL_HTTPS.md untuk konfigurasi yang sudah dipasang. Contoh generik berikut perlu disesuaikan dengan origin lokal tersebut. Jangan mempublikasikan aplikasi Laravel 11 ini ke internet sebelum advisori framework diperbaiki. Anda dapat memakai domain development lokal + konfigurasi HTTPS XAMPP dan sertifikat development yang dipercaya browser.

Contoh konfigurasi (ganti domain dengan domain development milik Anda):

APP_URL=https://osint.example.test
META_CLIENT_ID=<Instagram App ID>
META_CLIENT_SECRET=<Instagram App Secret>
META_REDIRECT_URI=https://osint.example.test/oauth/instagram/callback
THREADS_CLIENT_ID=<Threads App ID>
THREADS_CLIENT_SECRET=<Threads App Secret>
THREADS_REDIRECT_URI=https://osint.example.test/oauth/threads/callback
SANCTUM_STATEFUL_DOMAINS=osint.example.test
SESSION_SECURE_COOKIE=true
DEMO_MODE=false

Daftarkan kedua callback pada pengaturan redirect URI produk Meta dengan URL yang sama persis. Buka aplikasi melalui APP_URL HTTPS tersebut agar cookie sesi dan OAuth state tersedia pada callback. Jangan mulai koneksi melalui 127.0.0.1 lalu mengembalikannya ke domain lain.

Isi secret hanya dalam .env lokal/server, bukan chat, frontend, dokumentasi, atau repository. Jalankan php artisan config:clear setelah mengubah konfigurasi. Tidak ada token yang dibuat otomatis sebelum Anda mengotorisasi OAuth.

## 3. Hubungkan dan sinkronkan

Masuk sebagai admin, buka Integrations. Checklist menunjukkan App ID, App Secret, dan kesiapan origin HTTPS tanpa menampilkan secret. Tombol Hubungkan aktif setelah konfigurasi lengkap. Klik dan selesaikan otorisasi resmi Meta. Setelah callback berhasil, koneksi dan token terenkripsi disimpan dalam database pengguna tersebut. Izin ditampilkan hanya jika berhasil diverifikasi dari API; jika tidak, statusnya tidak tersedia.

Klik Sinkronkan pada akun terhubung. Aplikasi membuat proyek data nyata tersendiri serta collection job. Untuk development tanpa Redis, ubah QUEUE_CONNECTION=database dan jalankan:

php artisan config:clear
php artisan queue:work database --tries=1 --timeout=120

Queue retry_after dikonfigurasi 180 detik pada koneksi database agar lebih panjang dari timeout worker. Untuk Redis, jalankan layanan Redis dahulu, set QUEUE_CONNECTION=redis, dan gunakan queue:work redis dengan retry_after yang juga lebih panjang dari 120 detik.

Refresh Integrations untuk melihat status collection job. Queued berarti menunggu worker, bukan sinkronisasi berhasil. Completed berarti halaman API yang dijangkau berhasil diproses; partial berarti sebagian komentar/replies gagal atau belum seluruhnya terbaca. Failed berarti error API/token/pagination/worker yang tercatat dengan kode aman tanpa token.

## Cakupan dan keterbatasan

- Koleksi ini mengambil postingan akun yang diotorisasi, bukan seluruh Instagram atau Threads.
- Pagination postingan berlanjut melalui cursor API, 5 post per queue job. URL next dari API tidak diikuti sebagai URL bebas.
- Komentar/replies dibatasi maksimal 25 records pertama per postingan pada versi ini. Jika masih ada pagination atau izin gagal, coverage ditandai partial; tidak diklaim lengkap atau nol.
- API dapat menahan identitas, teks, metrik, komentar, atau source link. Nilai yang tidak tersedia tetap null.
- Posting ulang sinkronisasi memakai constraint deduplikasi sehingga sumber yang sama tidak digandakan dalam proyek tersebut.
- Jumlah engagement yang tersedia bukan seluruh interaksi akun. Threads basic tidak otomatis memberi insights.
- AI belum dihubungkan. Data nyata yang masuk berstatus UNANALYZED dan tidak diberi label fixture demo.
- Pencarian publik keyword Threads, topic tag, dan hashtag Instagram perlu adapter serta izin yang sesuai; belum tersedia pada collector akun ini.
- Belum ada refresh token terjadwal atau disconnect/revoke UI. Jika kedaluwarsa, lakukan OAuth kembali. Untuk mencabut otorisasi, gunakan pengaturan aplikasi terhubung pada Meta/Instagram/Threads; collection job akan menandai kegagalan token ketika akses ditolak.

## Validasi

Unit/feature tests menggunakan Http::fake untuk kontrak API, state OAuth, deduplikasi, serta kegagalan izin. Ini bukan bukti otorisasi Meta atau pengambilan data nyata sudah berhasil. Validasi end-to-end baru bisa dilakukan setelah Anda membuat aplikasi, mengisi konfigurasi, dan mengotorisasi akun.

Rujukan resmi:
- https://www.postman.com/meta/instagram/collection/6yqw8pt/instagram-api
- https://www.postman.com/meta/threads/documentation/dht3nzz/threads-api
- https://github.com/fbsamples/threads_api

## Unified login pada aplikasi Meta yang baru dibuat

Status lokal: META_LOGIN_MODE=unified, META_CLIENT_ID=2226189397927473, META_CONFIG_ID=1154994257223204. Kedua ID bersifat publik dan berasal dari URL Login pada screenshot Meta pengguna. Callback tersimpan di Meta: https://osint.test:8443/oauth/instagram/callback.

Untuk alur ini gunakan App Secret aplikasi Meta induk dari Pengaturan aplikasi > Dasar. Instruksi Instagram App ID terpisah pada bagian sebelumnya hanya untuk mode Instagram Login lama, bukan konfigurasi Unified yang dipakai sekarang.

Jalankan skrip berikut dari PowerShell lokal dalam folder proyek untuk memasukkan App Secret tanpa menampilkannya pada layar atau argumen command line:

.\scripts\configure-meta-secret.ps1

ID aset akun Instagram yang akan diotorisasi juga perlu dimasukkan ke META_INSTAGRAM_ACCOUNT_ID pada .env. Ini harus ID numerik akun Instagram profesional yang Anda kelola, bukan username, App ID, ID portofolio bisnis, atau Configuration ID. Aplikasi memverifikasi aset tersebut menggunakan token OAuth pada endpoint Graph sebelum menyimpan koneksi. Setelah mengubah .env jalankan php artisan config:clear dan mulai ulang queue worker agar membaca konfigurasi terbaru.

Kode Unified menggunakan facebook.com/dialog/oauth dengan config_id, response_type=code, override_default_response_type=true, state sesi sekali pakai, dan callback terdaftar. Daftar izin mengikuti konfigurasi Meta; kode tidak menambahkan scope Instagram Login lama ke URL Unified. Pilih izin minimum yang dibutuhkan di Meta. Pengumpulan menggunakan graph.facebook.com untuk koneksi Unified, dan graph.instagram.com untuk koneksi Instagram Login lama; mode tersimpan per koneksi.

Token diperiksa melalui debug_token, termasuk kecocokan app_id, is_valid, scopes yang tersedia, expiry token, dan batas data_access_expires_at. Token hanya ditandai tidak memiliki expiry jika Meta secara eksplisit mengembalikan expires_at=0. Expiry yang hilang atau tidak valid tidak diasumsikan permanen. Akses tetap dapat dicabut sewaktu-waktu. Sistem tidak menggunakan ig_exchange_token untuk token SUAT.

Pengujian terbaru: 41 lulus, 178 assertions. Validasi Unified memakai respons HTTP simulasi; belum ada otorisasi Meta nyata karena App Secret dan ID akun Instagram belum diisi. Penemuan aset otomatis belum diterapkan; satu ID akun dipilih pada konfigurasi, dan dapat diganti sebelum mengotorisasi akun tambahan yang dimiliki pengguna.
