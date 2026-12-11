# Fitur Export Rekap Laporan (CSV & Excel `.xlsx`)

## 1. Endpoint & Otorisasi Backend
- **Endpoint:** `GET /api/reports/export` (`ReportExportController@export`)
- **Authorization Ketat di Backend:**
  - `super_admin`: Akses ekspor penuh sesuai filter.
  - `koordinator_divisi` / `sekretaris_divisi`: Diizinkan pada cakupan divisinya (ditolak `403` bila meminta `division_id` lain).
  - `koordinator_acara`: Hanya diizinkan mengekspor acara yang menjadi wewenangnya (`EventPolicy::update`).
  - `anggota`: Ditolak `403`, kecuali menjabat `ketua_panitia`, `wakil_ketua`, `sekretaris`, atau `koor_sie` pada `event_id` yang diekspor.

## 2. Parameter Scope & Filter
- `format`: `csv` atau `xlsx`.
- `scope`: `all`, `by_division`, `by_pic`, `by_status`, `deadline`, `risk`, `event_progress`.
- Filter halaman (`event_id`, `division_id`, `pic_id`, `status`, `priority`, `type`, `deadline_filter`, `include_archived`, `search`) ikut diterapkan agar hasil unduhan konsisten dengan tampilan **Job Desk & Daftar Tugas**.

## 3. Struktur Kolom & Format File
Kolom pada sheet utama (**Rekap Job Desk**):
`Task ID`, `Event`, `Division`, `Judul Jobdesk`, `PIC`, `Coordinator`, `Priority`, `Status`, `Deadline`, `Checklist Progress`, `Jumlah Revisi`, `Risk Score`, `Risk Level`, `Created At`, `Updated At`, `Completed At`.

- **CSV:** Streamed download UTF-8 dengan BOM (`\xEF\xBB\xBF`) agar karakter dan pemisah kolom terbaca normal oleh Microsoft Excel.
- **XLSX Asli (Native OOXML):** Dibangun menggunakan `ZipArchive` PHP 8.3 (berisi `[Content_Types].xml`, `_rels/.rels`, `xl/workbook.xml`, `xl/styles.xml`, `xl/worksheets/sheet1.xml`, serta sheet ke-2 `Progres Kepanitiaan`), kompatibel langsung dengan shared hosting cPanel tanpa dependensi Composer tambahan.
- **Keamanan:** Tidak menyertakan password, API key, token, atau secret, serta melindungi seluruh sel string dari **CSV/Excel Formula Injection** dengan memberi awalan petik tunggal (`'`) bila teks dimulai dari `=`, `+`, `-` (selain placeholder `-` tunggal), `@`, TAB, atau CR.
