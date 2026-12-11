# Panduan Setup & Migrasi Database MySQL Produksi (Rumahweb cPanel)

Pilih salah satu metode berikut sesuai kondisi database Anda. Jangan menjalankan `DatabaseSeeder` demo di server produksi karena berisi akun contoh dan data dummy.

---

## Metode A — Fresh Production Database (Database Kosong Baru)

1. **Buat Database & User di cPanel:**
   - Buka cPanel $\rightarrow$ **MySQL Databases**.
   - Pada *Create New Database*, isi nama (misal `<CPANEL_USER>_bantukoor`), klik **Create Database**.
   - Pada *Add New User*, buat user baru dengan password kuat, klik **Create User**.
   - Pada *Add User To Database*, pilih User & Database tersebut $\rightarrow$ **Add** $\rightarrow$ centang **ALL PRIVILEGES** $\rightarrow$ **Make Changes**.
2. **Isi `.env` & Generate `APP_KEY` Baru:**
   - Isi `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` pada `/home/CPANEL_USERNAME/bantukoor-backend/.env`.
   - Buka cPanel $\rightarrow$ **Terminal**:
     ```bash
     cd /home/CPANEL_USERNAME/bantukoor-backend
     php artisan key:generate
     php artisan migrate --force
     ```
3. **Buat Data Organisasi Awal & Akun `super_admin` Pertama yang Sah:**
   - Di Terminal cPanel, buka `php artisan tinker`:
     ```php
     $campus = \App\Models\Campus::create(['name' => 'Universitas Pendidikan Ganesha', 'code' => 'UNDIKSHA', 'slug' => 'undiksha', 'city' => 'Singaraja']);
     $ormawa = \App\Models\Ormawa::create(['campus_id' => $campus->id, 'name' => 'FORKOM KIP', 'short_name' => 'FORKOM KIP', 'slug' => 'forkom-kip', 'type' => 'KOMUNITAS']);
     $div = \App\Models\Division::create(['ormawa_id' => $ormawa->id, 'name' => 'Humas & Media Kreatif', 'slug' => 'humas_media_kreatif', 'is_active' => true, 'is_core' => true]);
     \App\Models\User::create([
         'ormawa_id' => $ormawa->id,
         'division_id' => $div->id,
         'name' => 'Nama Admin Utama',
         'email' => 'admin-asli@domain-anda.com',
         'password' => \Illuminate\Support\Facades\Hash::make('GANTI_PASSWORD_KUAT_ANDA'),
         'whatsapp_number' => '628xxxxxxxxxx',
         'global_role' => 'super_admin',
         'is_active' => true,
     ]);
     exit;
     ```
4. Login sebagai `super_admin` di web $\rightarrow$ buka **Pengaturan WA** untuk mengisi API key Gemini/Groq/Green-API secara terenkripsi, lalu input data kepanitiaan nyata.

---

## Metode B — Migrasi Database Development Existing (Memindahkan Data Terkini)

1. **Backup Database Lokal (Laragon):**
   - Buka Laragon $\rightarrow$ **Database** (HeidiSQL/phpMyAdmin) atau jalankan `mysqldump`:
     ```bash
     mysqldump -u root bantukoor_db > backup_lokal.sql
     ```
   - *Peringatan:* Jangan pernah memasukkan file `.sql` backup ke dalam GitHub maupun ZIP rilis!
2. **Import ke MySQL cPanel:**
   - Buat database & user baru di cPanel *MySQL Databases* (sama seperti langkah 1 Metode A).
   - Buka cPanel $\rightarrow$ **phpMyAdmin** $\rightarrow$ pilih database target $\rightarrow$ tab **Import** $\rightarrow$ pilih `backup_lokal.sql` $\rightarrow$ klik **Go/Import**.
3. **Pertahankan `APP_KEY` & Terapkan Migrasi Baru:**
   - **WAJIB:** Salin nilai `APP_KEY` dari `backend/.env` lokal ke `/home/CPANEL_USERNAME/bantukoor-backend/.env` agar kredensial terenkripsi (`gemini_api_key`, `groq_api_key`, dll.) di tabel `system_settings` tetap dapat didekripsi.
   - Jalankan di Terminal cPanel:
     ```bash
     cd /home/CPANEL_USERNAME/bantukoor-backend
     php artisan migrate --force
     php artisan migrate:status
     ```
4. **Verifikasi Akun & File Upload:**
   - Pastikan tabel `users`, `events`, `divisions`, `tasks`, dan `design_references` terbaca via `php artisan tinker` (`\App\Models\User::count()`).
   - Jika terdapat file upload nyata pada `backend/storage/app/public/task_uploads/`, unggah folder tersebut secara terpisah ke `/home/CPANEL_USERNAME/bantukoor-backend/storage/app/public/` melalui File Manager cPanel.

---

## Peringatan Keamanan & Rollback

- **DILARANG** menjalankan `php artisan migrate:fresh` atau `php artisan db:wipe` pada database produksi.
- **Troubleshooting `DecryptException`:** Jika pesan ini muncul setelah migrasi, `APP_KEY` tidak cocok dengan data di `system_settings`; kembalikan `APP_KEY` asal atau hapus baris secret lama lalu input ulang lewat UI `super_admin`.
- **Rollback Database:** Sebelum menjalankan `migrate --force` saat update rilis berikutnya, selalu export dump SQL terlebih dahulu melalui phpMyAdmin agar dapat di-restore dalam hitungan detik bila terjadi kegagalan.
