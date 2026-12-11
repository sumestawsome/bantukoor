# Browser Performance Benchmark — BantuKoor (MCP Playwright)

Seluruh pengukuran dilakukan langsung di Chromium melalui **MCP Playwright** dan Browser Performance API terhadap backend `http://127.0.0.1:8000` (`php artisan serve` + MySQL `3306`) dan frontend `http://127.0.0.1:5173` (Vite dev). Data mentah tersimpan di `docs/qa-evidence/benchmark_raw.json` dan `docs/qa-evidence/benchmark_summary.csv`.

## 1. Cold Load & Warm Full Reload (`N = 3` per skenario)

*Catatan metodologi: `N = 3` konteks terisolasi penuh dipilih untuk Cold/Warm reload agar eksekusi browser tetap deterministik di bawah single-threaded PHP CLI Windows, sedangkan SPA Navigation diukur penuh dengan `N = 5` sampel.*

| Page | Scenario | Samples | TTFB (Med) | API Max (Med) | Primary Data Ready (Min / Med / Max) | All Data Ready (Med) | API Reqs | Duplicate Reqs | Status |
|---|---|---|---|---|---|---|---|---|---|
| Login | Cold | 3 | 6 ms | 0 ms | 328 / **401** / 401 ms | 1.101 ms | 0 | 0 | PASS |
| Login | Warm | 3 | 3 ms | 0 ms | 91 / **96** / 203 ms | 596 ms | 0 | 0 | PASS |
| PublicWorkspace (Before) | Cold | 3 | 6 ms | 758 ms | 1.391 / **1.476** / 1.707 ms | 2.033 ms | 2 | 3 (1/run) | FIXED |
| PublicWorkspace (Before) | Warm | 3 | 3 ms | 768 ms | 1.133 / **1.173** / 1.277 ms | 1.664 ms | 2 | 3 (1/run) | FIXED |
| PublicWorkspace (After `cachedGet`) | Warm | 3 | - | - | 806 / **823** / 905 ms | - | 1 | **0** | PASS |
| Dashboard | Cold | 3 | 6 ms | 2.746 ms | 4.091 / **4.137** / 4.256 ms | 4.574 ms | 5 | 0 | OBSERVED (Single-Worker PHP CLI) |
| Dashboard | Warm | 3 | 4 ms | 1.721 ms | 2.090 / **2.172** / 2.313 ms | 2.619 ms | 5 | 0 | OBSERVED |
| Tasks | Cold | 3 | 6 ms | 2.595 ms | 4.048 / **4.069** / 4.207 ms | 4.530 ms | 5 | 0 | OBSERVED |
| Tasks | Warm | 3 | 4 ms | 1.476 ms | 2.069 / **2.096** / 2.198 ms | 2.577 ms | 5 | 0 | OBSERVED |
| Calendar | Cold | 3 | 6 ms | 699 ms | 1.944 / **1.998** / 2.154 ms | 2.488 ms | 2 | 0 | PASS |
| Calendar | Warm | 3 | 3 ms | 493 ms | 901 / **904** / 995 ms | 1.400 ms | 2 | 0 | PASS |
| Settings | Cold | 3 | 5 ms | 1.230 ms | 2.577 / **2.593** / 2.630 ms | 2.962 ms | 3 | 0 | OBSERVED |
| Settings | Warm | 3 | 3 ms | 817 ms | 1.277 / **1.305** / 1.351 ms | 1.729 ms | 3 | 0 | OBSERVED |

## 2. SPA Navigation Benchmark (Warm Session, `N = 5` sampel)

| Page | Samples | Primary Ready Min | Primary Ready Median | Primary Ready Max | Extra API Reqs | Duplicate Reqs | Status |
|---|---|---|---|---|---|---|---|
| Dashboard (`/dashboard`) | 5 | 21 ms | **21 ms** | 25 ms | 0 | 0 | PASS (<500 ms) |
| Tasks (`/dashboard/tasks`) | 5 | 170 ms | **171 ms** | 719 ms | 0 | 0 | PASS (<500 ms) |
| Calendar (`/dashboard/calendar`) | 5 | 11 ms | **14 ms** | 296 ms | 0 | 0 | PASS (<500 ms) |
| Events (`/dashboard/events`) | 5 | 11 ms | **12 ms** | 31 ms | 0 | 0 | PASS (<500 ms) |
| Members (`/dashboard/members`) | 5 | 18 ms | **20 ms** | 87 ms | 0 | 0 | PASS (<500 ms) |
| References (`/dashboard/references`) | 5 | 15 ms | **17 ms** | 61 ms | 0 | 0 | PASS (<500 ms) |
| Settings (`/dashboard/settings`) | 5 | 25 ms | **26 ms** | 29 ms | 0 | 0 | PASS (<500 ms) |
| Profile (`/dashboard/profile`) | 5 | 8 ms | **9 ms** | 11 ms | 0 | 0 | PASS (<500 ms) |

## 3. Root Cause Analysis Performa Lokal

1. **Mengapa Cold/Warm Full Reload 5-API mencapai ~2,1–4,1 detik di lokal Windows?**
   - `php artisan serve` (`php -S`) di Windows berjalan **single-threaded** (tanpa dukungan `PHP_CLI_SERVER_WORKERS`) dengan `opcache` CLI tidak aktif pada Laragon (`php -m` hanya memuat `mbstring`, `openssl`, `pdo_mysql`, `zip`).
   - Saat Dashboard menembak 5 endpoint secara paralel (`/api/auth/me`, `/api/events`, `/api/tasks`, `/api/divisions`, `/api/risk-summary`), server PHP CLI mengeksekusinya **secara serial (~380–450 ms per request)** sehingga request ke-5 terantre hingga `~1.721 ms` (warm) / `~2.746 ms` (cold).
   - Selain itu, soket HTTP/1.1 keep-alive browser pada `php -S` sempat menahan koneksi berurutan (`curl` di belakang soket Chromium tercatat `8.438 ms`, sedangkan request tepat setelahnya `291,9 ms`).
2. **Performa Query Database Aktual:**
   - Profiling SQL langsung pada `RiskEngineService::analyzeForUser` hanya membutuhkan **102,94 ms (10 query batch terindeks)** saat uncached dan **8,38 ms (0 query)** saat cached.
   - Endpoint CRUD tunggal (`/up`) selesai dalam `186,9 ms` bahkan tanpa OPcache.
3. **Kesimpulan Lingkungan:** Aplikasi dan React (`SPA Warm` 9–171 ms, `0` duplikat setelah fix `TaskWorkspacePage.jsx`) bukan bottleneck-nya; antrean lokal berasal dari `php artisan serve` single-threaded tanpa OPcache. Pada server produksi cPanel (LiteSpeed/PHP-FPM multi-worker + OPcache) atau Apache VirtualHost Laragon, request paralel dieksekusi bersamaan tanpa antrean serial.
