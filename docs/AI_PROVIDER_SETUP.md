# Panduan Setup & Pengujian Provider AI (Gemini + Groq)

Dokumen ini menjelaskan cara mengonfigurasi, menguji, dan memantau Google Gemini AI dan Groq AI pada BantuKoor secara aman tanpa menampilkan kredensial.

## 1. Menambahkan Gemini API Key di Masa Depan

1. Buat API key di Google AI Studio: <https://aistudio.google.com/apikey>.
2. Login ke dashboard BantuKoor sebagai **`super_admin`** dan buka **Pengaturan WhatsApp Gateway**.
3. Gulir ke panel **AI Assistant & Provider Management (Gemini + Groq Failover)**.
4. Pada kartu **Google Gemini AI (Preferred)**:
   - Pastikan kotak centang **Aktifkan Provider Gemini AI** aktif.
   - Tempel API Key pada kolom **Gemini API Key** (tersimpan terenkripsi at rest menggunakan Laravel `Crypt` dengan prefix internal `enc::` dan tidak pernah dikembalikan dalam bentuk plaintext ke frontend).
   - Isi **Gemini Model** dengan model stabil yang tersedia di akun Anda (rekomendasi default: `gemini-2.5-flash`).
5. Klik **Simpan Konfigurasi AI Provider**. Sistem otomatis menginvalidasi status kesehatan Gemini lama.
6. Klik **Test Connection** pada kartu Gemini. Jika sukses, `Preferred Provider` (`GEMINI`) otomatis menjadi `Active Provider`.

> **Catatan:** Selama Gemini belum memiliki API key atau model belum aktif, sistem otomatis memakai Groq apabila tersedia dan tidak memblokir berjalannya aplikasi maupun bot WhatsApp.

## 2. Mengelola Konfigurasi Groq AI

1. Pada kartu **Groq AI (Fallback / Active)**:
   - API Key Groq yang sudah tersimpan ditandai badge `TERSIMPAN (ter-masking)` dan tidak akan terhapus bila kolom input dikosongkan saat menyimpan pengaturan lain.
   - Model yang didukung akun self-serve saat ini misalnya `openai/gpt-oss-120b` atau `openai/gpt-oss-20b` (tergantung tier akun di <https://console.groq.com/docs/overview>).
   - Klik **Test Connection** untuk menguji Groq secara eksplisit, atau klik **Hapus Key** untuk menghapus API Key yang tersimpan di database melalui dialog konfirmasi.

## 3. Menjalankan Health Check Manual

Dari folder `backend/`:

```bash
php artisan ai:health-check
```

Gunakan flag `--force` untuk memaksa probe seluruh provider terkonfigurasi walaupun masih dalam interval sehat atau cooldown:

```bash
php artisan ai:health-check --force
```

Health Check:
- Menggunakan prompt minimal (`"OK"`, tanpa data pengguna) dan output token minimal.
- **Tidak** mengurangi kuota harian pengguna (`10 req/hari/user`).
- **Tidak** mengirim pesan ke WhatsApp.
- Terjadwal otomatis setiap 15 menit via Laravel Scheduler (`routes/console.php`), terpisah dari Cron Reminder 12:00 WITA.

## 4. Menguji Simulator & Failover Lokal

1. Buka panel **Simulator Chat Bot WA 2-Arah (!bantukoor / !bk & Groq AI)** di halaman **Pengaturan WhatsApp Gateway** (`super_admin`).
2. Biarkan opsi kirim ke WhatsApp **tidak dicentang** untuk uji coba dry-run lokal yang aman.
3. Pilih **Mode Seleksi Provider AI**:
   - `Auto Provider Selection`: Menguji alur prioritas asli (`Gemini -> Groq -> Fallback`) sekaligus melihat indikator `FAILOVER TERJADI` bila provider utama sedang cooldown/gagal.
   - `Test Gemini Saja` / `Test Groq Saja`: Menguji jawaban spesifik dari salah satu provider tanpa menghabiskan kuota chat harian pengguna.
4. Uji perintah mutasi (mis. `!bk status #1 in_progress`) di simulator: Simulator berjalan dalam mode **DRY-RUN**, menampilkan kotak **Preview Mutasi Database** tanpa mengubah data tugas, checklist, PIC, atau binding grup sungguhan.
