# Arsitektur Dual AI Provider BantuKoor (Gemini + Groq)

BantuKoor menerapkan arsitektur **Multi-Provider AI Modular** agar fitur asisten tanya-jawab Bot WhatsApp (`!bantukoor tanya` / `!bk tanya` serta reply pesan bot) tahan terhadap gangguan kuota, timeout, atau perubahan ketersediaan model.

## 1. Struktur Komponen (`backend/app/Services/AI/`)

| Komponen | Lokasi | Peran |
|---|---|---|
| `AiProviderInterface` | `Contracts/AiProviderInterface.php` | Kontrak seragam: `name()`, `isEnabled()`, `isConfigured()`, `getModel()`, `generateText()`, `healthCheck()`. |
| `GeminiProvider` | `Providers/GeminiProvider.php` | Adaptor REST Google Gemini Developer API (`v1beta/models/{model}:generateContent`) menggunakan header `X-goog-api-key`. |
| `GroqProvider` | `Providers/GroqProvider.php` | Adaptor REST GroqCloud (`api.groq.com/openai/v1/chat/completions`), termasuk dukungan `reasoning_effort: low` untuk model seri `gpt-oss`. |
| `AiContextBuilder` | `AiContextBuilder.php` | Pembentuk prompt & context payload JSON tunggal yang sudah difilter RBAC dan terlindung tag `<UNTRUSTED_CONTEXT_DATA>`. |
| `AiHealthCheckService` | `AiHealthCheckService.php` | Penyimpan status kesehatan provider persisten di Laravel Cache (`bantukoor:ai_provider_health_v1`), circuit breaker cooldown, recovery, dan probe terjadwal. |
| `AiProviderManager` | `AiProviderManager.php` | Penentu `active_provider`, `fallback_provider`, urutan prioritas (`gemini -> groq`), serta eksekutor runtime failover. |
| `GroqBotAssistantService` | `app/Services/GroqBotAssistantService.php` | Facade backward-compatible dengan kuota harian atomik `10 req/user/hari` (timezone `Asia/Makassar`) dan batas balasan `750` karakter. |

## 2. Preferred Provider vs Active Provider

- **`preferred_provider`**: Selalu **`gemini`** (tidak pernah ditimpa permanen oleh kondisi gangguan sementara).
- **Urutan Prioritas**: `Gemini -> Groq -> Non-AI Fallback`.
- **`active_provider`**: Provider sehat teratas pada prioritas saat runtime:

| Status Gemini | Status Groq | Active Provider |
|---|---|---|
| `NOT_CONFIGURED` | `READY` | `GROQ` |
| `READY` | `READY` | `GEMINI` |
| `READY` | `UNAVAILABLE` | `GEMINI` |
| `RATE_LIMITED` / `TIMEOUT` / `AUTH_ERROR` | `READY` | `GROQ` |
| `READY` | `NOT_CONFIGURED` | `GEMINI` |
| `UNAVAILABLE` / `NOT_CONFIGURED` | `UNAVAILABLE` / `NOT_CONFIGURED` | `NONE` (Non-AI Fallback) |
| Pulih kembali (`READY`) | `READY` | `GEMINI` (Automatic Recovery) |

## 3. Lifecycle Runtime Failover & Keamanan

1. **Validasi Webhook & RBAC:** Webhook memverifikasi secret token, group-only (`@g.us`), allowlist, anti-echo, anti-looping, deduplikasi `idMessage`, serta identitas pengirim sebelum menyentuh AI.
2. **Kuota Atomik Bersama:** Slot kuota `10/hari` (`Asia/Makassar`) dikunci atomik melalui `Cache::lock` sebelum memanggil AI. Failover dari Gemini ke Groq tetap dihitung **1 permintaan** (tidak ganda). Bila kedua provider gagal karena kendala infrastruktur, slot dikembalikan.
3. **Single Context Build:** `AiContextBuilder` menyusun konteks DB satu kali saja (terisolasi per `event`/`division` + RBAC) lalu dikirim ke `AiProviderManager::generateWithFailover()`.
4. **Safety Refusal Isolation:** Jika provider menolak konten karena kebijakan keselamatan (`CONTENT_SAFETY`), sistem menghentikan siklus tanpa failover ke provider kedua.
5. **Non-AI Fallback:** Jika Gemini & Groq tidak tersedia, bot mengembalikan pesan informatif yang mengarahkan ke perintah deterministik (`!bk tugas saya`, `!bk detail #ID`, `!bk bantu`). Perintah deterministik CRUD tidak pernah bergantung pada AI.
