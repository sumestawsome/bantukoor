# Playwright Automated Browser Test Report — BantuKoor

Pengujian dilakukan via **MCP Playwright** (`browser_run_code_unsafe`, `browser_navigate`, `browser_click`, `browser_fill_form`, `browser_resize`, `browser_take_screenshot`) terhadap `http://127.0.0.1:5173`.

## 1. Ringkasan Eksekusi & Bukti Visual

- **Console Errors / Warnings:** `0` error dan `0` warning di seluruh log `.playwright-mcp/console-2026-12-11T18-15-53-500Z.log` (92 entri teraudit).
- **Bukti Screenshot Aman (Tanpa Token/API Key/Secret):**
  - `docs/qa-evidence/dashboard-desktop.png`
  - `docs/qa-evidence/calendar-desktop.png`
  - `docs/qa-evidence/calendar-mobile-390.png`
  - `docs/qa-evidence/tasks-export-desktop.png`

## 2. Pengujian Fungsional & Regresi Browser

| Area | Alur yang Dijalankan | Hasil Aktual | Status |
|---|---|---|---|
| **Auth Login Security** | Klik Quick Demo `Super Admin` (dev only), submit `/login`, cek DOM alert | Redirect `/dashboard`, zero token snippet di DOM | PASS |
| **Public Task Workspace** | Buka `/jobdesk/cbk-2026/putu/1` tanpa login (3x cold, 3x warm setelah patch `cachedGet`) | Tampil Read-Only, `0` duplikat request (turun dari 3), mobile `360px`/`390px` `overflow: false` | PASS |
| **Dashboard & Risk Engine** | Buka `/dashboard`, cocokkan UI terhadap JSON `/api/risk-summary` | KPI `total_evaluated=8`, `high_count=6`, `overdue_count=5`, semua skor `0–100` | PASS |
| **Interactive Calendar** | Toggle Bulan/Minggu/Agenda, Bulan Sebelumnya, Hari Ini, Filter Status, buka Modal `#28` | HTTP `200`, 3 tampilan + modal detail berfungsi tanpa error | PASS |
| **Job Desk & Export** | Search `"Tes Bot WA"`, buka Modal Detail, klik `Export CSV` & `Export Excel (.xlsx)`, uji 7 scope export | CSV (`200`, UTF-8 BOM, 9 baris), XLSX (`200`, valid 7-part OOXML ZIP), 7 scope HTTP `200` | PASS |
| **Bank Referensi** | Muat `/dashboard/references`, cek payload list, klik detail modal | List tanpa blob `files` (24 item), modal memicu lazy fetch `/api/references/{id}` (`200`) | PASS |
| **AI Provider Settings** | Klik `Test Connection` Gemini (`4.895 ms`), Groq (`931 ms`), dan `Check All Providers` sebagai `super_admin` | Preferred & Active `GEMINI` (`gemini-3.5-flash-lite`), Standby `GROQ`, API key ter-masking | PASS |
| **WhatsApp Bot Simulator** | Jalankan 14 command deterministik + 3 tanya AI (`auto`, `gemini`, `groq`) dengan `dry_run=true`, `send_to_whatsapp=false` | 17/17 HTTP `200`, DB Task `#28` tidak berubah sebelum/sesudah | PASS |
| **Responsive 6 Viewports** | Resize `1920x1080`, `1440x900`, `1280x720`, `768x1024`, `390x844`, `360x800` pada 6 halaman | `overflow: false` di seluruh halaman (setelah fix `SettingsPage.jsx` & `TaskWorkspacePage.jsx`) | PASS |
