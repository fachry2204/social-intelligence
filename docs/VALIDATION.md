# Catatan validasi Phase 1

Tanggal: 4 November 2026. Lingkungan: Windows/XAMPP, PHP 8.2.12, PDO MySQL, MariaDB 10.4.32, Node.js/npm. File environment tidak disertakan dalam dokumentasi.

| Pemeriksaan | Hasil |
|---|---|
| Migration seluruh skema pada database development khusus | Lulus pada MariaDB 10.4.32 |
| Seed development | 3 proyek, 144 posts, 288 comments, 432 label manual |
| Unit + feature tests | 27 lulus, 114 assertions, SQLite in-memory |
| Pint code style | Lulus |
| Vite production build | Lulus; chunk ECharts sekitar 560 KB sebelum gzip, peringatan ukuran masih ada |
| npm audit dependencies produksi | 0 vulnerability |
| Composer audit | Gagal: 5 advisori pada laravel/framework 11.57.1, termasuk critical |
| Live HTTP smoke terhadap database lokal | Lulus |
| MySQL 8 Docker | Belum dijalankan; Docker tidak tersedia |
| Redis worker end-to-end | Belum dijalankan; Redis tidak tersedia |
| Workflow CI MySQL 8/Redis | Source workflow disediakan; belum dieksekusi di GitHub |
| Meta OAuth / API | Belum diimplementasikan, Phase 3 |
| FastAPI / NLP | Belum diimplementasikan, Phase 4 |
| Ekspor dan deployment | Belum diimplementasikan, Phase 6 |

## Perilaku yang diuji

Pengujian memverifikasi route API menolak pengguna anonim; login username salah/benar; penolakan email sebagai pengganti username; username wajib dan unik saat registrasi; invalidasi sesi saat logout; registrasi analyst dan workspace kosong; password lemah; pembatasan login; hitungan agregasi dari database; filter platform, proyek, tanggal, sentimen, dan teks literal melalui API; pagination komentar; penolakan input tidak valid; null untuk engagement yang tidak tersedia; pemisahan UNANALYZED dari UNCERTAIN/NEUTRAL; isolasi pengguna terhadap konten dan alert; demo yang tersembunyi saat nonaktif/production; seed idempotent; detail konteks dan model fixture; token terenkripsi serta tersembunyi; pembatasan queue job untuk admin; eksekusi handler health job; preferensi profil/retensi/password; dry run serta penghapusan retensi berantai; dan notifikasi dibaca.

Live HTTP smoke menggunakan cookie nyata, bukan bypass middleware testing: API anonim menghasilkan 401, login tanpa token CSRF menghasilkan 419, login dengan cookie/token berhasil, total distribusi sentimen sama dengan total mentions, filter komentar Threads negatif benar, logout menghasilkan 204, dan akses berikutnya menghasilkan 401.

## Browser

Login akun demo pada aplikasi lokal berhasil. Dashboard menampilkan 432 mentions dan distribusi 108 positive, 108 negative, 108 neutral, 54 mixed, 54 uncertain. Filter komentar negatif menghasilkan 72 komentar. Dialog detail memuat teks asli, konteks post, topik, emosi, confidence, dan model `demo-fixtures-v1`; informasi demo ditampilkan eksplisit dan tidak memiliki source permalink fiktif.

Tampilan diperiksa pada breakpoint desktop 1440px dan mobile 390px. Data tabel menggunakan scroll horizontal pada layar sempit. Snapshot visual tersedia dalam direktori screenshots setelah pemeriksaan browser.

## Batas kesimpulan

Pengujian ini memvalidasi fondasi development, bukan sertifikasi keamanan/Meta compliance, akurasi AI, performa volume produksi, maupun keberhasilan integrasi Redis/MySQL 8. Belum ada deployment publik. Advisory Laravel 11 harus diselesaikan dengan migrasi framework yang didukung sebelum produksi. Jadwal fase lanjutan dijelaskan pada UI dan ARCHITECTURE.md.

## Pembaruan pengujian integrasi awal

Pengujian terbaru: 35 lulus, 151 assertions. Tambahan memverifikasi konfigurasi App/HTTPS yang belum siap menolak OAuth; state salah/replay ditolak; respons OAuth simulasi menyimpan identitas dan token terenkripsi; queue sync terscope pengguna; post/comment tidak diduplikasi; tidak ada analisis AI yang direkayasa; error permission menyebabkan coverage partial tanpa membocorkan pesan provider/token. Semua pengujian Meta menggunakan Http::fake. Belum ada panggilan akun Meta nyata yang tervalidasi karena aplikasi dan kredensial belum tersedia. Worker database lokal dijalankan sebagai alternatif development untuk Redis.

## Validasi Unified login

41 tests lulus (178 assertions). Tambahan memverifikasi authorization URL menggunakan config_id tanpa scope lama, callback memverifikasi aset Instagram, token tanpa expiry hanya diterima setelah debug_token yang eksplisit, unknown expiry dan app_id lain ditolak, data-access expiry membatasi lifetime, dan job koleksi mengikuti mode yang tersimpan pada koneksi. Respons Meta disimulasikan. Belum ada akun nyata terhubung.

## Public listening update — 7 November 2026
- 56 tests passed / 260 assertions; Vite production build passed (chart bundle size warning remains).
- Real HTTPS smoke passed: login, CSRF, dataset totals, comment filters, logout.
- Browser verified Monitoring Projects and issue form on local HTTPS; screenshot: screenshots/public-listening-projects.png.
- Local migration applied; queue worker and scheduler running during verification.
- Existing owned-account data: 445 real posts at inspection. No public dataset or synthetic project was inserted into the live workspace by this change.
- Real Instagram hashtag lookup for jakarta denied by Meta: HTTP 400, code 10. Public-source approval remains disabled. Live public ingestion is not verified; API adapter tests use mocks.
- For capabilities and unimplemented features see PUBLIC_LISTENING.md.

## Discovery menus update — 8 November 2026
- 65 tests passed / 312 assertions. Vite build passed; large chart bundle warning remains.
- Live HTTPS smoke verifies five-platform public discovery, news, Hot Topik, authentication and CSRF.
- UI verified: new sidebar, native social search links, live keyword news query (100 links for banjir), and Hot Topik evidence.
- Legacy owned-account projects/posts remain stored and are excluded from the public workspace, dashboard, search and Hot Topik.
- Real headline fetch returned 38 links; keyword search returned up to 100. Hot ranking reflects this sampled corpus, not global popularity.
- Source requirements and ranking limits are documented in DISCOVERY.md; no live Facebook/TikTok/X collector was added.
- Screenshots: screenshots/discovery-news.png, screenshots/discovery-hot-topik.png.

## Social search feedback and dispatch — 8 November 2026
- Search now POSTs a source plan, displays submitted query, per-platform blocked/queued/failed states and stored-result count.
- Ready sources dispatch only the typed query in the selected active public project. Instagram requires an explicit hashtag. Query rules are never rewritten.
- UI polls queued collections; filters and route changes cancel or isolate stale updates.
- 69 tests passed / 354 assertions. Production frontend build and live HTTP/CSRF smoke passed.
- Browser verification with the actual dmasiv project shows 0 public results and specific source blockers. No credentials or public access approvals were changed.
- Screenshot: screenshots/social-search-status.png.

## News table and date-range collection — 8 November 2026
- 73 tests passed / 390 assertions; Vite production build passed (existing chart bundle warning remains).
- New range tests verify 120 unique articles across three mocked source requests, deduplication, pagination beyond 100, single-day saturation, exact UTC date boundaries, pause/resume and tenant isolation.
- Local migration applied. Live browser submission and database queue completed dmasiv collection for 2026-10-08 through 2026-11-07: 79 unique links, 58 publisher domains, one source request.
- Browser verified date inputs, total cards, collection progress and table with Lihat Link buttons. Screenshot: screenshots/news-table-date-range.png.
- A completed run means all windows returned below the detected source cap; Google News does not guarantee exhaustive coverage. The live run above is not evidence of more than 100 results; that scenario is covered by mocked tests.

## Meta login in Settings — 8 November 2026
- Settings now loads the same OAuth controls as Sumber Data, including Meta / Instagram and Threads readiness, saved connection/token state, public-source approval configuration and the latest safe probe result.
- Connections API exposes tenant-scoped public-source capabilities without tokens. Existing OAuth endpoints retain CSRF/session state, admin authorization and encrypted token storage.
- 9 SocialIntegrationTest tests passed / 47 assertions; production Vite build passed (existing chart chunk warning remains).
- Browser verified Settings: Instagram configuration ready; fachry2204 token locally valid, public approval unconfigured and last probe permission_denied. Threads App ID and secret missing. No approvals or credentials changed, and no new external OAuth consent was submitted.
- Screenshot: screenshots/settings-meta-login.png.

## Live Meta credential follow-up — 8 November 2026
- Existing encrypted Instagram token successfully read the configured profile; returned username fachry2204 and account ID matched the stored connection.
- Repeated an already-recorded hashtag lookup (no new distinct hashtag) against the public API. Meta returned HTTP 400, permission_denied, provider code 10. Stored only safe diagnostic fields in public_source.probed.
- Public-source approval flags remain disabled; no new scope consent or credentials were changed. Live public collection remains blocked by Meta permissions.

## Full-page news card — 27 November 2026
- Table provides Lihat Berita Full links to /#/berita-online/:id. Detail uses the current dark/teal brand and shows source, publication/collection dates, image/description when available, and external full-article link.
- Authenticated detail API is tenant scoped. Optional metadata uses cached, bounded HTTPS requests with public IPv4 validation and curl DNS pinning per redirect. Generic Google News landing metadata is excluded. Full publisher article bodies are not copied.
- All 84 tests passed / 459 assertions. Vite build passed (existing chart chunk warning remains).
- Playwright verified live news record 340 with genuine missing-image/summary state at 1440x1000. Google returned generic metadata, which was suppressed.
- Isolated browser-only fixtures verified image rendering, broken-image fallback, missing article, back navigation and 390x844 layout without horizontal overflow. No fixture article or image was persisted in the database. The image-positive case is simulated, not proof the live source provided an article image.
- Reviewed screenshots: screenshots/news-full-page.png (live), screenshots/news-detail-mobile-qa.png (clearly labeled UI fixture).

## CSRF session recovery — 27 November 2026
- Removed static X-CSRF-TOKEN meta header; Axios reads the current XSRF cookie. A failed write with HTTP 419 triggers one shared cookie refresh and one retry. Other statuses are never retried automatically; session errors have Indonesian instructions.
- node --test tests/js/csrf.test.mjs: 3 tests passed, including concurrent requests, retry header removal, persistent failure cap and non-419 failures. Production Vite build passed.
- Real Playwright test intentionally set an invalid CSRF cookie, submitted mpr news collection, and observed 419 -> /sanctum/csrf-cookie 204 -> retry 202 with no CSRF alert. The source then returned news_network_error; this is independent of CSRF and the collection remains resumable.
- Restarted missing database worker and scheduler as hidden background processes. Screenshot: screenshots/news-csrf-recovered.png.
- One explicit resume recovered the temporary source failure; the same run processed two source requests and continued queued with errors cleared.

## Blank-keyword news recovery — 27 November 2026
- Root causes: blank searches were sent to RSS search with date operators only, yielding zero results; run #15 also paused on a transient connection error.
- Blank keyword now fetches the headline RSS endpoint and filters actual publication timestamps against inclusive UTC dates. It does not repeatedly partition the same headline feed. The run is explicitly partial with a coverage notice because headline feeds are not historical archives.
- Source requests retry one connection failure (bounded two attempts); paused errors now show actionable Indonesian messages, and the UI explains the first-response zero state.
- 86 PHP tests passed / 470 assertions, including blank query selection, range filtering, no headline partition loops and network retry. Vite build passed; existing chart chunk warning remains.
- Restarted worker to load code and resumed the user's existing run #15 through Playwright. Actual source returned 38 stored links, one processed request, no errors, partial status. Screenshot: screenshots/news-empty-query-fixed.png.

## Stale collection display — 27 November 2026
- Rechecked run #15: 38 articles, one request, partial, errors empty. The submitted screenshot showed the previous paused state and previous frontend error text.
- History selection now fetches current collection status before loading results, synchronizes displayed input dates/query, and only polls if the returned status is active. Added direct /#/berita-online?collection=15 navigation.
- Build passed. Playwright verified direct link, stale paused history fixture refreshed to actual partial status, and unavailable collection error. No new source collection was started in these checks.
- Screenshot: screenshots/news-collection-15-current.png.

## News table card appearance — 27 November 2026
- Removed visible provider label from news rows and detail header. Stored provenance and collector remain intact.
- News-only table now uses separate rounded cards per row, spacing, subtle shadow, publisher badges, number badges and a highlighted detail action. Under 900px each row becomes a labeled card; table controls and navigation remain.
- Build passed. Playwright screenshots inspected at 1440x1000 and 390x844; long title/publisher wrapping reviewed and mobile page has no horizontal overflow. Verified page 2 shows 13 of 38 rows, detail opens and source link remains available.
- Screenshots: screenshots/news-card-table-desktop.png and screenshots/news-card-table-mobile.png.

## Full-screen news gallery — 27 November 2026
- Full Screen link beside Perbarui berita opens /#/berita-online/fullscreen with current collection, query, project and dates. Authenticated gallery and gallery-origin detail render without app sidebar/topbar/footer.
- Responsive 3/4-column desktop and 1-column phone gallery supports stored-title search, inclusive date filters, reset, pagination, article/source links, close-to-workspace and optional native browser fullscreen.
- Optional images load on intersection with at most three active metadata requests; abort on unmount. Source absence/error falls back to labeled empty artwork. No generated article photos or copied full article text.
- 87 PHP tests passed / 477 assertions; 3 JS CSRF tests passed. Production build passed; existing chart chunk warning remains.
- Playwright verified current run #15: 12 cards/page, no app chrome, MotoGP search (one result), date+title filter (one result), empty search, reset, page 2, detail round-trip, close restores sidebar, native fullscreen enter/exit, and 390x844 layout without page overflow.
- Positive image rendering and 404 fallback verified with browser-only labeled fixtures, not persisted. Live source cards in the reviewed screenshot did not supply usable article images.
- Reviewed screenshots: screenshots/news-fullscreen-gallery.png and screenshots/news-fullscreen-gallery-mobile.png.

## News display cleanup — 28 November 2026
- Removed the collection status/coverage panel and both news guidance notices shown in the supplied screenshots. Kept the paused-run resume action in the toolbar, collection history, metrics, filters, stored data and pagination.
- Removed Lihat Berita Full from table and gallery and deleted the individual frontend page. Old numeric article URLs redirect to the news list; preview API remains for gallery images.
- Fixed source-image resolution through the public Google redirect response, restricted to the recorded publisher with public-address checks. Positive previews cache 12 hours; unavailable previews retry after 45 seconds. No retries on 403/429.
- Live article 545 returned publisher image metadata, and Playwright verified the actual image loaded with naturalWidth greater than zero. Other publishers can still lack usable images.
- Production build passed; 89 PHP tests passed (482 assertions), Pint passed for changed PHP files.
- Playwright reviewed 1440x1000 and 390x844 screenshots: removed UI absent, 25 source links retained, gallery 12 cards without app chrome, legacy URL redirect correct, mobile scrollWidth equals viewport 390.
- Evidence: screenshots/news-clean-panels-desktop.png, screenshots/news-clean-panels-mobile.png, screenshots/news-gallery-clean-actions.png.
