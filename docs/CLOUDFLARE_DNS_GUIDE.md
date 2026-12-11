# Panduan Konfigurasi DNS & SSL di Cloudflare

Domain induk: `sumestawsome.xyz`  
Subdomain target:
- Frontend SPA: `bantukoor.sumestawsome.xyz` $\rightarrow$ Cloudflare Pages
- Backend API: `api-bantukoor.sumestawsome.xyz` $\rightarrow$ Server cPanel Rumahweb

## Langkah 1 — Record DNS untuk Backend API (`api-bantukoor`)

1. Login ke **Cloudflare Dashboard** $\rightarrow$ pilih domain `sumestawsome.xyz`.
2. Buka menu **DNS** $\rightarrow$ **Records** $\rightarrow$ klik **Add record**.
3. Isi:
   - **Type:** `A`
   - **Name:** `api-bantukoor`
   - **IPv4 address:** `<IP_PUBLIC_CPANEL_RUMAHWEB>` (cek di panel kanan cPanel bagian *Shared IP Address*)
   - **Proxy status:** `Proxied` (awan oranye) atau `DNS only` saat proses penerbitan SSL AutoSSL di cPanel jika dibutuhkan.
   - **TTL:** `Auto`
4. Klik **Save**.

## Langkah 2 — Record DNS untuk Frontend (`bantukoor`)

1. Masuk ke project Cloudflare Pages (`bantukoor`) $\rightarrow$ tab **Custom domains** $\rightarrow$ klik **Set up a custom domain**.
2. Ketik `bantukoor.sumestawsome.xyz` lalu klik **Continue** $\rightarrow$ **Activate domain**.
3. Cloudflare otomatis menambahkan record `CNAME` `bantukoor` $\rightarrow$ `<project-name>.pages.dev` (Proxy status: `Proxied`).

## Langkah 3 — Pengaturan SSL/TLS

1. Di Cloudflare Dashboard $\rightarrow$ menu **SSL/TLS** $\rightarrow$ **Overview**.
2. Pilih mode **Full (strict)** setelah sertifikat SSL AutoSSL cPanel aktif untuk `api-bantukoor.sumestawsome.xyz` (atau **Full** apabila sertifikat origin belum CA-signed).
3. Di menu **SSL/TLS** $\rightarrow$ **Edge Certificates**, aktifkan **Always Use HTTPS** agar semua trafik otomatis HTTPS (`https://bantukoor.sumestawsome.xyz` dan `https://api-bantukoor.sumestawsome.xyz`).

## Expected Result & Troubleshooting

- **Expected result:** `https://api-bantukoor.sumestawsome.xyz/up` dan `https://bantukoor.sumestawsome.xyz` terbuka dengan gembok SSL valid tanpa error *Redirect Loop* atau *Mixed Content*.
- **Error `Too many redirects` (ERR_TOO_MANY_REDIRECTS):** Pastikan mode SSL di Cloudflare **bukan** `Flexible` (gunakan `Full` / `Full (strict)`).
- **AutoSSL cPanel gagal memvalidasi domain:** Ubah sementara record `api-bantukoor` di Cloudflare menjadi `DNS only` (awan abu-abu), jalankan **AutoSSL** di cPanel hingga sertifikat terbit, lalu aktifkan kembali `Proxied` jika diinginkan.

## Rollback

- Kembalikan record DNS sebelumnya atau set `Paused Cloudflare on Site` sementara bila diperlukan isolasi masalah DNS/CDN.
