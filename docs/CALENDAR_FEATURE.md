# Fitur Kalender Interaktif Operasional (`/dashboard/calendar`)

## 1. Tujuan & Cakupan
Kalender Interaktif menyajikan jadwal Hari-H acara kepanitiaan dan deadline seluruh job desk berdasarkan zona waktu **WITA (`Asia/Makassar`)**.

## 2. Arsitektur Endpoint Backend (`GET /api/calendar`)
- **Controller:** `App\Http\Controllers\Api\CalendarController@index`
- **Query Range Ketat:** Menerima parameter `start` & `end` (`YYYY-MM-DD`) dengan batas maksimum rentang `95 hari`. Query hanya mengambil tugas dalam rentang `deadline` tersebut menggunakan index komposit `tasks_active_deadline_idx` (`is_archived, deadline`).
- **Pemisahan Tugas Tanpa Tenggat:** Tugas tanpa `deadline` dikembalikan terpisah pada `no_deadline_tasks` & `no_deadline_count` agar grid tanggal tetap bersih.
- **RBAC Scoping:**
  - `super_admin`, `koordinator_divisi`, `sekretaris_divisi`: melihat seluruh tugas aktif sesuai filter.
  - `koordinator_acara`: melihat acara yang dikelola/diikuti beserta tugas terkait.
  - `anggota`: melihat tugas yang ditugaskan kepadanya, acara yang diikuti, serta opsi filter PIC terbatas sesuai izin.

## 3. Fitur UI (`frontend/src/pages/CalendarPage.jsx`)
- **3 Mode Tampilan:** `Bulan`, `Minggu`, dan `Agenda`.
- **Navigasi Cepat:** Tombol sebelumnya/berikutnya serta tombol **Hari Ini** berbasis tanggal WITA.
- **5 Filter Terpadu:** Acara, Divisi, PIC (terfilter RBAC), Status (termasuk `Overdue`), dan Prioritas.
- **Aksesibilitas & Indikator Ganda:** Memadukan warna semantik dengan label status yang dapat dibaca langsung (`Belum Dimulai`, `Sedang Dikerjakan`, `Menunggu Materi`, `Stuck`, `Waiting Review`, `Need Revision`, `Approved`, `Overdue`) tanpa mengandalkan warna saja.
- **Detail Modal:** Klik pada tugas mana saja membuka `TaskDetailModal` lengkap beserta tautan Public Task Workspace (`/jobdesk/...`).
