# Referensi Teknis Resmi Green-API (WhatsApp REST API)

Dokumen ini disusun berdasarkan eksplorasi langsung ke dokumentasi resmi Green-API (`https://green-api.com/en/docs/`) menggunakan Playwright MCP. Dokumen ini menjadi sumber kebenaran utama (*source of truth*) untuk seluruh integrasi WhatsApp Gateway BantuKoor yang memanfaatkan Green-API.

---

## 1. Arsitektur Host & Struktur URL

Setiap instance Green-API memiliki 4 parameter utama:
1. **`idInstance`**: Nomor pengenal unik instance (contoh: `710722801308`).
2. **`apiTokenInstance`**: Kunci token akses instance (contoh: `9695a061914146e1ba28dc814a9b1f0b0e9049210e2c4623a6`).
3. **`apiUrl`**: URL host untuk mengeksekusi metode API umum (kirim teks, status, daftar grup/chat, dll).
4. **`mediaUrl`**: URL host untuk upload dan pemrosesan media/berkas.

### Subdomain Klaster Dinamis
Pada akun atau klaster tertentu, Green-API menggunakan subdomain berbasis ID klaster (misal 4 digit awal instance `7107...`):
- `apiUrl` = `https://7107.api.greenapi.com` (atau domain global `https://api.green-api.com`)
- `mediaUrl` = `https://7107.api.greenapi.com` (atau domain media global `https://media.green-api.com`)

Struktur umum endpoint Green-API:
```
{{apiUrl}}/waInstance{{idInstance}}/{{methodName}}/{{apiTokenInstance}}
```
Untuk metode pengunggahan file multipart:
```
{{mediaUrl}}/waInstance{{idInstance}}/sendFileByUpload/{{apiTokenInstance}}
```

---

## 2. Format Chat ID (`chatId` & `groupId`)

Green-API menggunakan notifikasi ID standar WhatsApp:
- **Pesan Pribadi (Personal Chat)**: `{{nomorTelepon}}@c.us`
  * Nomor telepon harus menggunakan format internasional tanpa tanda plus (`+`) atau awalan `0` (contoh: `08123456789` -> `628123456789@c.us`).
- **Grup WhatsApp (Group Chat)**: `{{groupId}}@g.us`
  * Format grup modern: `120363043968066561@g.us`
  * Format grup legacy: `628123456789-1581234048@g.us`

---

## 3. Spesifikasi Metode Pengiriman (Sending Methods)

### A. `SendMessage` (Kirim Pesan Teks)
- **Metode HTTP**: `POST`
- **URL**: `{{apiUrl}}/waInstance{{idInstance}}/sendMessage/{{apiTokenInstance}}`
- **Content-Type**: `application/json; charset=utf-8`
- **Payload Request**:
  | Parameter | Tipe | Wajib | Keterangan |
  | :--- | :--- | :--- | :--- |
  | `chatId` | string | Ya | ID chat tujuan (`628xxx@c.us` atau `xxx@g.us`) |
  | `message` | string | Ya | Isi teks pesan. Maksimal 20.000 karakter, UTF-8 tanpa BOM |
  | `quotedMessageId` | string | Tidak | ID pesan yang ingin dibalas / dikutip |
  | `linkPreview` | boolean | Tidak | Menampilkan cuplikan tautan (default: true) |
  | `typingTime` | integer | Tidak | Simulasi status mengetik (1000 - 20000 ms) |
- **Contoh Request**:
  ```json
  {
    "chatId": "628123456789@c.us",
    "message": "Halo dari BantuKoor!"
  }
  ```
- **Contoh Response (HTTP 200)**:
  ```json
  {
    "idMessage": "3EB0C767D097B7C7C030"
  }
  ```

---

### B. `SendFileByUpload` (Kirim Berkas / Gambar / Dokumen via Multipart Form-Data)
- **Metode HTTP**: `POST`
- **URL**: `{{mediaUrl}}/waInstance{{idInstance}}/sendFileByUpload/{{apiTokenInstance}}`
- **Content-Type**: `multipart/form-data`
- **Payload Request (Form Fields & File)**:
  | Parameter | Tipe | Wajib | Keterangan |
  | :--- | :--- | :--- | :--- |
  | `chatId` | string | Ya | ID chat tujuan (`628xxx@c.us` atau `xxx@g.us`) |
  | `file` | file (binary) | Ya | Berkas yang diunggah (maksimal 100 MB) |
  | `fileName` | string | Tidak | Nama berkas beserta ekstensinya (contoh: `brief-desain.pdf`) |
  | `caption` | string | Tidak | Keterangan berkas (maksimal 1.024 karakter) |
  | `quotedMessageId` | string | Tidak | ID pesan yang dikutip |
  | `typingTime` | integer | Tidak | Simulasi status mengetik / merekam audio |
- **Aturan Berkas**:
  - Ukuran berkas maksimal 100 MB.
  - Gambar/video/audio yang didukung otomatis ditampilkan sebagai media native WhatsApp. Dokumen (PDF, ZIP, DOCX, dll.) dikirim sebagai berkas lampiran.
- **Contoh Response (HTTP 200)**:
  ```json
  {
    "idMessage": "3EB0C767D097B7C7C030",
    "urlFile": "https://sw-media-out.storage.yandexcloud.net/710722801308/c1aabd48-c1c2-49b1-8f2d-f575a41777be.jpg"
  }
  ```
  *Tautan `urlFile` tersimpan dan berlaku selama 15 hari.*

---

### C. `SendFileByUrl` (Kirim Berkas Berdasarkan Tautan Eksternal)
- **Metode HTTP**: `POST`
- **URL**: `{{apiUrl}}/waInstance{{idInstance}}/sendFileByUrl/{{apiTokenInstance}}`
- **Content-Type**: `application/json`
- **Payload Request**:
  | Parameter | Tipe | Wajib | Keterangan |
  | :--- | :--- | :--- | :--- |
  | `chatId` | string | Ya | ID chat tujuan (`628xxx@c.us` atau `xxx@g.us`) |
  | `urlFile` | string | Ya | URL berkas langsung (harus direct link unduhan) |
  | `fileName` | string | Ya | Nama berkas dengan ekstensi (contoh: `laporan.pdf`) |
  | `caption` | string | Tidak | Keterangan berkas (maksimal 1.024 karakter) |
- **Contoh Request**:
  ```json
  {
    "chatId": "120363043968066561@g.us",
    "urlFile": "https://my.site.com/assets/poster.png",
    "fileName": "poster.png",
    "caption": "Poster Dies Natalis 2026"
  }
  ```
- **Contoh Response (HTTP 200)**:
  ```json
  {
    "idMessage": "3EB0C767D097B7C7C030"
  }
  ```

---

### D. Mention / Tag Pengguna di Dalam Grup WhatsApp
- **Mekanisme Resmi**:
  Green-API mendukung penandaan (*mention* / *tagging*) anggota di dalam grup WhatsApp (`chatId: "...@g.us"`) secara langsung melalui teks parameter `message` pada metode `SendMessage` atau parameter `caption` pada metode `SendFileByUpload` / `SendFileByUrl`.
- **Aturan Penulisan Tag**:
  - Gunakan simbol `@` diikuti langsung oleh nomor telepon anggota bersangkutan dalam **format internasional standar tanpa spasi, tanda hubung, atau tanda tambah (`+`)**.
  - Contoh: Jika nomor anggota adalah `0812-3456-7890`, tuliskan `@6281234567890`.
  - Format dalam teks: `@6281234567890` atau `@6281234567890 (Nama Lengkap)`.
- **Perilaku di Aplikasi WhatsApp**:
  - Anggota grup dengan nomor tersebut akan menerima notifikasi prioritas tinggi (*tag banner/badge*) dan teks `@nomor` otomatis dirender menjadi nama kontak berwarna biru interaktif di aplikasi WhatsApp penerima.
  - Jika nomor tidak terdaftar atau bukan anggota grup tersebut, teks akan tetap tampil sebagai teks biasa tanpa error.
- **Contoh Payload Request**:
  ```json
  {
    "chatId": "120363043968066561@g.us",
    "message": "Halo @6281234567890, ada tugas baru yang ditugaskan kepada kamu. Mohon periksa detailnya."
  }
  ```

---

## 4. Metode Layanan & Status Perangkat (Service & Account Methods)

### A. `GetStateInstance` (Cek Status Otorisasi WhatsApp)
- **Metode HTTP**: `GET`
- **URL**: `{{apiUrl}}/waInstance{{idInstance}}/getStateInstance/{{apiTokenInstance}}`
- **Contoh Response (HTTP 200)**:
  ```json
  {
    "stateInstance": "authorized"
  }
  ```
- **Nilai `stateInstance` yang Mungkin**:
  - `authorized`: Perangkat WhatsApp aktif dan terhubung.
  - `notAuthorized`: Belum dipindai QR code.
  - `sleepMode`: Ponsel WhatsApp sedang mati atau tidak tersambung internet.
  - `starting`: Server instance sedang boot/reboot (memerlukan waktu hingga 5 menit).
  - `blocked` / `suspended`: Nomor terblokir atau dibatasi oleh WhatsApp.

---

### B. `GetChats` (Ambil Seluruh Daftar Obrolan & Grup)
- **Metode HTTP**: `GET`
- **URL**: `{{apiUrl}}/waInstance{{idInstance}}/getChats/{{apiTokenInstance}}`
- **Query Parameter Opsional**: `count` (integer)
- **Contoh Response (HTTP 200)**:
  ```json
  [
    {
      "archive": false,
      "id": "628123456789@c.us",
      "ephemeralExpiration": 0,
      "ephemeralSettingTimestamp": 0,
      "name": "Budi Pengurus",
      "type": "user",
      "unreadCount": 0
    },
    {
      "archive": false,
      "id": "120363377024327776@g.us",
      "ephemeralExpiration": 0,
      "ephemeralSettingTimestamp": 0,
      "name": "Panitia Dies Natalis 2026",
      "type": "group",
      "unreadCount": 0
    }
  ]
  ```
- **Penyaringan Grup**:
  Entri yang merupakan grup WhatsApp memiliki `type: "group"` atau `id` yang berakhiran `@g.us`.

---

### C. `GetGroupData` (Ambil Rincian Grup & Partisipan)
- **Metode HTTP**: `POST`
- **URL**: `{{apiUrl}}/waInstance{{idInstance}}/getGroupData/{{apiTokenInstance}}`
- **Content-Type**: `application/json`
- **Payload Request**:
  ```json
  {
    "groupId": "120363043968066561@g.us"
  }
  ```
- **Contoh Response (HTTP 200)**:
  ```json
  {
    "groupId": "120363043968066561@g.us",
    "owner": "628123456789@c.us",
    "subject": "Panitia Dies Natalis 2026",
    "description": "Grup koordinasi divisi publikasi & dokum",
    "creation": 1704067200,
    "size": 25,
    "participants": [
      {
        "id": "628123456789@c.us",
        "isAdmin": true,
        "isSuperAdmin": true
      }
    ]
  }
  ```

---

## 5. Implementasi & Penyelarasan di BantuKoor

1. **Host Default**:
   Gunakan URL spesifik klaster akun aktif:
   - `GREEN_API_URL=https://7107.api.greenapi.com`
   - `GREEN_API_MEDIA_URL=https://7107.api.greenapi.com`
   - `GREEN_API_ID_INSTANCE=710722801308`
   - `GREEN_API_TOKEN_INSTANCE=9695a061914146e1ba28dc814a9b1f0b0e9049210e2c4623a6`
2. **Kirim File**:
   Endpoint `SendFileByUpload` menerima `file` (binary) melalui multipart form-data, disertai `chatId`, `fileName`, dan `caption` (dipotong maksimal 1024 karakter sesuai batasan resmi).
3. **Daftar Grup**:
   Endpoint `getChats` memfilter objek di mana `type === 'group'` atau `str_ends_with($id, '@g.us')`.

