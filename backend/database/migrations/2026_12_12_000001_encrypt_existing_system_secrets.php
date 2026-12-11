<?php

use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const SECRET_KEYS = [
        'gemini_api_key',
        'groq_api_key',
        'wa_green_api_token_instance',
        'green_api_token_instance',
        'wa_fonnte_token',
        'fonnte_api_token',
        'wa_gowa_basic_pass',
        'gowa_basic_pass',
    ];

    /**
     * Migrasi non-destruktif: enkripsi kredensial plaintext legacy di system_settings.
     */
    public function up(): void
    {
        foreach (self::SECRET_KEYS as $key) {
            $raw = SystemSetting::where('key', $key)->value('value');
            if (is_string($raw) && trim($raw) !== '' && ! str_starts_with($raw, 'enc::')) {
                SystemSetting::setSecret($key, trim($raw));
            }
        }
    }

    /**
     * Tidak perlu dekripsi ulang saat rollback; data tetap aman.
     */
    public function down(): void
    {
        // Non-destructive: biarkan nilai terenkripsi tetap utuh karena SystemSetting::getSecret/get mendukungnya
    }
};
