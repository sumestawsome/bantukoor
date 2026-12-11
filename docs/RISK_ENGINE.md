# Multi-Factor Risk Engine (`RiskEngineService`)

## 1. Sifat Indikator
`RiskEngineService` menghitung **Skor Risiko Operasional (0–100)** secara **100% deterministik berbasis aturan** dan tidak bergantung pada Gemini maupun Groq.

> Skor ini adalah indikator prioritas operasional berbasis aturan, bukan prediksi probabilitas statistik keterlambatan.

## 2. Bobot 6 Faktor Risiko (Total 100 Poin)

| Faktor | Bobot | Cara Penilaian |
|---|---:|---|
| **Urgensi Deadline** | 35% | Overdue (`35`), H-0/H-1 `<= 24j` (`31`), H-3 `<= 72j` (`24`), H-7 (`14`), tanpa tenggat (`10`), `> 7 hari` (`4`). |
| **Status & SLA** | 25% | `stuck`/`butuh_bantuan >= 12j` (`25`, `<12j` `19`), `perlu_revisi` (`21`), `menunggu_materi >= 24j` (`19`), `belum_dimulai` (`15`), `menunggu_approval >= 24j` (`14`), lainnya (`6`). |
| **Beban Kerja PIC** | 20% | Agregasi batch seluruh tugas aktif PIC & irisan tenggat `±2 hari`. `>=5` tugas atau `>=3` mepet bersamaan (`20`), `>=3` atau `>=2` mepet (`13`), tanpa PIC (`14`), lainnya (`2–7`). |
| **Progres Checklist** | 10% | Proporsi item checklist belum selesai `((total - done) / total) * 10`. **Jika `total == 0`, skor faktor ini `0`** (tidak pernah dianggap tidak selesai). |
| **Frekuensi Revisi** | 5% | Dihitung dari `task_status_logs` dengan `to_status = perlu_revisi`: `>=3x` (`5`), `2x` (`4`), `1x` (`2`), `0x` (`0`). |
| **Prioritas** | 5% | `kritis` (`5`), `tinggi` (`4`), `sedang` (`2`), `rendah` (`1`). |

Aturan Khusus:
- Tugas berstatus **`approved`** selalu memiliki skor **`0` (`LOW`)** dan tidak masuk daftar risiko aktif.
- Tugas **overdue** mendapat skor minimum **`65` (`HIGH`)** meski faktor lainnya rendah.

## 3. Kategori Skor
- `0 – 24`: **LOW**
- `25 – 49`: **MEDIUM**
- `50 – 74`: **HIGH**
- `75 – 100`: **CRITICAL**

## 4. Performa & Integrasi
- Endpoint: `GET /api/risk-summary` (terisolasi RBAC).
- Agregasi beban PIC dijalankan secara batch tanpa N+1 query dan di-cache per user + filter dengan invalidasi otomatis (`RiskEngineService::bumpCacheVersion()`) via `AppServiceProvider` saat `Task`, `TaskChecklist`, `TaskUpload`, atau `TaskStatusLog` berubah.
- Tampil langsung pada Dashboard Overview dalam panel **Multi-Factor Risk Engine & Prioritas Tindakan**.
