# HTTPS lokal XAMPP untuk callback Meta

Alamat aplikasi: **https://osint.test:8443**

URL Pengalihan Instagram yang dapat dimasukkan pada Meta Developer:

```text
https://osint.test:8443/oauth/instagram/callback
```

Callback Threads:

```text
https://osint.test:8443/oauth/threads/callback
```

URL di atas untuk OAuth login, bukan endpoint webhook. Kolektor belum memakai webhook. Simpan URL pengalihan yang sama persis, termasuk port 8443 dan tanpa mengubah path. Penerimaan URL oleh Meta tetap harus diperiksa di dashboard Meta; pengujian HTTPS lokal bukan bukti bahwa konfigurasi Meta atau otorisasi akun sudah berhasil.

## Yang telah disiapkan

- Hosts Windows memetakan osint.test ke 127.0.0.1, tanpa mengganti entri lain.
- Apache XAMPP dijalankan memakai konfigurasi terpisah `infra/apache/local-https.conf`. Konfigurasi XAMPP utama tidak diganti.
- Listener hanya `127.0.0.1:8443`; tidak dibuka untuk LAN atau internet.
- DocumentRoot hanya folder public Laravel; file .env dan dotfile diblokir.
- Sertifikat khusus DNS osint.test, EKU serverAuth, BasicConstraints CA:FALSE. Ini bukan CA yang dapat menerbitkan sertifikat situs lain.
- Sertifikat publik dipercaya pada Cert:\CurrentUser\Root setelah pengguna menerima dialog Windows. Tidak dipasang pada trust store seluruh mesin.
- Private key berada di D:\xampp\apache\conf\osint-local, di luar repository, dengan ACL khusus akun Windows saat ini dan SYSTEM. Jangan membagikan atau memasukkan private key ke Git.
- Sertifikat berlaku sampai 4 November 2027. Setelah kedaluwarsa, buat sertifikat baru dan perbarui kepercayaan browser; jangan melewati peringatan sertifikat.
- Access log Apache menggunakan path tanpa query string agar kode OAuth tidak masuk ke access log.
- APP_URL, callback Instagram/Threads, domain Sanctum, dan cookie Secure dalam .env telah diarahkan ke origin HTTPS yang sama.

Login melalui alamat HTTPS baru. Cookie dari http://127.0.0.1:8000 tidak digunakan pada domain baru. Kredensial akun aplikasi tidak berubah.

## Menjalankan server setelah komputer dinyalakan ulang

```powershell
.\scripts\https-local.ps1 start
.\scripts\https-local.ps1 status
```

Worker database tetap diperlukan untuk sinkronisasi:

```powershell
D:\xampp\php\php.exe artisan queue:work database --sleep=3 --tries=1 --timeout=120
```

## Pemeriksaan TLS dan aplikasi

```powershell
curl.exe --noproxy osint.test https://osint.test:8443/
```

Jangan memakai -k, --insecure, atau mematikan verifikasi TLS. Chrome/Edge yang sudah terbuka sebelum pemasangan sertifikat mungkin perlu ditutup dan dibuka kembali agar membaca perubahan trust store. Firefox dapat memerlukan konfigurasi trust tersendiri; belum diverifikasi.

Untuk smoke test Node.js dengan verifikasi sertifikat:

```powershell
$env:NODE_EXTRA_CA_CERTS='D:\xampp\apache\conf\osint-local\osint.test.crt'
$env:SMOKE_BASE_URL='https://osint.test:8443'
$env:SMOKE_USERNAME='fachry'
$env:SMOKE_PASSWORD='<password akun lokal Anda>'
node scripts/http-smoke.mjs
Remove-Item Env:\NODE_EXTRA_CA_CERTS,Env:\SMOKE_BASE_URL,Env:\SMOKE_USERNAME,Env:\SMOKE_PASSWORD
```

Smoke test hanya menerima osint.test jika DNS-nya benar-benar menuju loopback. Sertifikat eksplisit dipakai untuk Node; verifikasi hostname dan rantai TLS tetap aktif.

## Batas Meta saat ini

Dashboard Meta pada aplikasi yang baru dibuat menampilkan **Unified login / Facebook Login for Business**, sedangkan backend Instagram awal menggunakan **Instagram Login**. HTTPS lokal ini menyiapkan callback, tetapi implementasi awal backend Unified login kini tersedia, dengan Configuration ID dan ID aset Instagram eksplisit; App Secret dan ID akun masih harus diisi, kemudian otorisasi nyata harus diuji. Threads memiliki konfigurasi OAuth terpisah. App ID/App Secret belum diisi dan belum ada akun Meta yang berhasil diotorisasi.

## Pembatalan perubahan lokal

Hentikan instance Apache dengan konfigurasi ini, hapus hanya baris hosts untuk osint.test, dan hapus hanya sertifikat ber-thumbprint `24963CB53962CA13E4DA42EC03C52CE1E6875BC2` dari CurrentUser\Root. Jangan menghapus sertifikat lain atau menimpa seluruh hosts dengan backup lama jika telah ada perubahan baru. Konfigurasi aplikasi harus dikembalikan ke HTTP dan SESSION_SECURE_COOKIE=false jika HTTPS tidak lagi digunakan. Private key dan sertifikat lokal dapat dihapus setelah server dihentikan.

## Hasil verifikasi pada komputer ini

- Apache configuration: Syntax OK.
- Listener: 127.0.0.1:8443, tanpa listener LAN/internet untuk instance ini.
- curl Windows menggunakan trust store normal: HTTP 200, ssl_verify_result=0, tanpa --insecure.
- Node smoke test HTTPS dengan sertifikat eksplisit: login username, CSRF, API, dan invalidasi sesi logout lulus.
- Permintaan /.env melalui HTTPS: 403.
- Browser dalam aplikasi Codex masih melaporkan ERR_CERT_AUTHORITY_INVALID saat pemeriksaan. Tidak ada peringatan yang dilewati atau verifikasi yang dinonaktifkan. Browser tersebut mungkin perlu restart untuk membaca perubahan trust; keberhasilan browser belum terverifikasi. Buka alamat baru di Chrome/Edge dan periksa hasilnya. Jika peringatan tetap muncul, jangan melewatinya dan laporkan agar konfigurasi trust diperiksa lebih lanjut.
