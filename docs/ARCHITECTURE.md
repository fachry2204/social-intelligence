# Arsitektur dan analisis kebutuhan

## Batas implementasi saat ini

Phase 1 membangun aplikasi monolit Laravel 11 dengan Vue 3 SPA, autentikasi sesi Sanctum, skema relasional lengkap, data development, query analitik, konfigurasi Redis, dan pemeriksaan queue. UI menampilkan cakupan implementasi secara eksplisit. Belum ada permintaan ke Meta, inferensi NLP, generator laporan, ekspor, atau klaim deteksi anomali.

| Kebutuhan | Implementasi Phase 1 | Fase berikutnya |
|---|---|---|
| Authentication | Register, login, logout, CSRF, sesi, pembatasan login | Verifikasi email dan pemulihan password sebelum penggunaan organisasi |
| Database | Seluruh tabel domain, FK, indeks, constraint, encrypted casts | Optimasi volume besar dan staging |
| Dashboard | Agregasi dari database, filter tanggal/proyek/platform/teks | Pembaruan setelah koleksi dan agregasi terjadwal |
| Proyek | Daftar konfigurasi dari database dan fixture | CRUD, Boolean parser, jadwal pada Phase 2 |
| Pencarian | Pencarian literal konten lokal, username, sentimen, topik, emosi | Pencarian sumber resmi sesuai capability adapter |
| Koleksi | Kontrak adapter, DTO availability, konfigurasi queue, health job | Pipeline staging/deduplikasi/retry/pagination Phase 2–3 |
| Integrasi | Status koneksi dari database, token terenkripsi, env terpisah | OAuth state, refresh, permission review, revoke pada Phase 3 |
| AI | Penyimpanan label dan model version, UNANALYZED terpisah | FastAPI dan model Indonesia yang dievaluasi pada Phase 4 |
| Tren dan akun | Frekuensi konten serta akun yang teramati | Baseline historis, anomaly scoring, alerts pada Phase 5 |
| Laporan | Tabel dan daftar laporan pengguna | Bukti, generator, PDF/XLSX/CSV Phase 5–6 |
| Retensi | Preferensi per pengguna, dry run, penghapusan postingan beserta turunannya, scheduler | Workflow deletion akun dan kebijakan legal produksi |

## Arsitektur

```mermaid
flowchart LR
  Browser[Vue 3 + Tailwind + shadcn-vue + ECharts] -->|Cookie sesi + CSRF| Laravel[Laravel 11 / Sanctum]
  Laravel --> Scope[IntelligenceQuery: scope pengguna + filter + mode demo]
  Scope --> SQL[(MySQL 8 / Eloquent)]
  Laravel --> Redis[(Redis 7)]
  Redis --> Worker[Laravel Queue Worker]
  Worker --> Health[QueueHealthCheck]
  Worker -. Phase 2 .-> Collector[Staging / deduplication / collection jobs]
  Collector -. Phase 3 .-> Adapters[InstagramAdapter / ThreadsAdapter]
  Adapters -. official OAuth only .-> Meta[Meta APIs]
  Collector -. Phase 4 .-> AI[Python FastAPI / Indonesian NLP]
  AI -. model version + confidence .-> SQL
```

Garis putus-putus adalah rencana; tidak ada koneksi produksi yang disimulasikan. API tidak dianggap memiliki kemampuan yang belum diverifikasi. Adapter harus melaporkan pagination, rate limit, permission error, serta availability secara eksplisit. Komentar tidak diasumsikan dapat dicari global melalui Instagram API.

## Struktur

```text
app/Contracts/            Kontrak adapter dan halaman koleksi
app/Http/Controllers/     Autentikasi dan endpoint workspace
app/Http/Requests/        Validasi parameter filter
app/Models/               Eloquent domain, relasi, encrypted casts
app/Services/             Query terscope dan agregasi sentimen
app/Jobs/                 Queue health job
app/Console/Commands/     Retensi dengan dry run
database/migrations/      Skema infrastruktur dan domain
database/seeders/         Role dan fixture development idempotent
resources/js/             Vue router, shared state, UI, charts, pages
resources/css/            Tailwind dan design system dark dashboard
docs/                     Arsitektur, ERD, OpenAPI, instalasi, validasi
scripts/                  Perintah PowerShell untuk server dan pengujian
compose.yaml              MySQL 8 + Redis 7 untuk development
tests/                    Unit dan feature tests
```

## Batas kepercayaan dan data

Semua query konten bersumber dari monitoring_projects milik pengguna terautentikasi. Pengguna tidak bisa mengakses detail, alert, atau proyek pengguna lain dengan mengubah ID. Admin hanya memiliki akses tambahan untuk mengirim health job; admin tidak diberi akses lintas tenant. Pendaftaran selalu mendapatkan role analyst, mengabaikan role yang dikirim klien.

Browser menggunakan session cookie HttpOnly; CSRF melalui endpoint Sanctum dan XSRF cookie, bukan token localStorage. Semua route API berada dalam middleware web + auth:sanctum, sehingga CSRF tetap berlaku. Token OAuth disimpan dengan encrypted cast Laravel dan disembunyikan dari serialisasi. APP_KEY tidak boleh hilang atau berubah tanpa migrasi enkripsi.

Data tidak tersedia tetap null; jumlah engagement merupakan penjumlahan nilai yang tersedia dan jumlah cakupannya ditampilkan. UNANALYZED berarti belum ada analisis; UNCERTAIN berarti model/label secara eksplisit menyatakan ketidakpastian. Source link demo kosong dan tidak diarahkan ke akun publik nyata.

## Batas performa Phase 1

Tabel mentions menggunakan pagination SQL. Dashboard membaca seluruh konten dalam filter untuk menghitung breakdown, hashtag, dan timeline secara konsisten. Pendekatan ini belum cocok untuk jutaan records. Phase 6 harus menambahkan materialized aggregates, batas rentang, chunking/streaming, dan profiling sebelum produksi. Account intelligence saat ini adalah agregasi dataset terbatas, bukan profil menyeluruh akun.

Tanggal disimpan dalam timezone APP_TIMEZONE dan JSON menyertakan offset. Rentang tanggal bersifat inklusif. Dokumentasikan timezone deployment dan gunakan UTC untuk ingest produksi pada Phase 2. Chart hanya menampilkan hari dengan observasi, tanpa mengarang nol untuk hari yang tidak tercakup. Default dashboard menampilkan semua periode tersimpan; pengguna dapat membatasi dengan filter.

## Pembaruan implementasi awal data nyata

Tersedia MetaPlatform (klien resmi host tetap), SocialIntegrationController (state OAuth sekali pakai, terikat sesi/user, kedaluwarsa 10 menit), dan CollectConnectedAccount (queue job per halaman, deduplikasi, coverage parsial). Ini menggantikan status rencana OAuth/koleksi akun di atas untuk cakupan akun terotorisasi saja. Diagram dan tabel Phase 1 di atas adalah snapshot fondasi awal; pencarian publik, adapters lengkap, refresh terjadwal, revoke UI, dan NLP tetap belum selesai. Dokumentasi operasional terkini: REAL_DATA_SETUP.md.
