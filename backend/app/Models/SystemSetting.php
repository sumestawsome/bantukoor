<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    use HasFactory;

    public const CACHE_KEY = 'bantukoor:system_settings_map';

    protected $guarded = ['id'];

    /**
     * Cache in-request agar berulang kali memanggil ::get() tidak menyentuh cache/DB berkali-kali.
     */
    private static ?array $requestCache = null;

    protected static function booted(): void
    {
        static::saved(fn () => static::clearCache());
        static::deleted(fn () => static::clearCache());
    }

    public static function clearCache(): void
    {
        static::$requestCache = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Ambil seluruh key => value setting sekaligus dalam 1 query / cache hit.
     */
    public static function getCachedMap(): array
    {
        if (static::$requestCache !== null) {
            return static::$requestCache;
        }

        $map = Cache::rememberForever(self::CACHE_KEY, function () {
            return static::query()->pluck('value', 'key')->all();
        });

        static::$requestCache = is_array($map) ? $map : [];

        return static::$requestCache;
    }

    /**
     * Ambil nilai setting berdasarkan key.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $map = static::getCachedMap();
        if (! array_key_exists($key, $map) || $map[$key] === null) {
            return $default;
        }

        $raw = (string) $map[$key];
        $trimmed = trim($raw);

        // Hanya decode JSON jika memang struktur JSON / boolean / null,
        // agar ID numerik panjang (seperti Green-API idInstance) tetap bertipe string.
        if (
            $trimmed !== ''
            && (
                str_starts_with($trimmed, '{')
                || str_starts_with($trimmed, '[')
                || in_array(strtolower($trimmed), ['true', 'false', 'null'], true)
            )
        ) {
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $raw;
    }

    /**
     * Ambil nilai setting sebagai string non-kosong yang sudah di-trim.
     */
    public static function getString(string $key, ?string $default = null): string
    {
        $map = static::getCachedMap();
        if (! array_key_exists($key, $map) || $map[$key] === null) {
            return trim((string) ($default ?? ''));
        }

        $trimmed = trim((string) $map[$key]);

        return $trimmed === '' ? trim((string) ($default ?? '')) : $trimmed;
    }

    /**
     * Simpan nilai setting berdasarkan key.
     */
    public static function set(string $key, mixed $value): static
    {
        $valToStore = is_array($value) || is_object($value)
            ? json_encode($value, JSON_UNESCAPED_UNICODE)
            : (string) $value;

        $record = static::updateOrCreate(
            ['key' => $key],
            ['value' => $valToStore]
        );

        static::clearCache();

        return $record;
    }

    /**
     * Ambil secret terenkripsi (kompatibel mundur dengan nilai plaintext lama).
     */
    public static function getSecret(string $key, ?string $default = null): string
    {
        $raw = static::getString($key, '');
        if ($raw === '') {
            return trim((string) ($default ?? ''));
        }

        if (str_starts_with($raw, 'enc::')) {
            try {
                return trim(Crypt::decryptString(substr($raw, 5)));
            } catch (\Throwable) {
                return trim((string) ($default ?? ''));
            }
        }

        return $raw;
    }

    /**
     * Simpan secret terenkripsi menggunakan Laravel Crypt at rest.
     */
    public static function setSecret(string $key, string $plainValue): static
    {
        $trimmed = trim($plainValue);
        if ($trimmed === '') {
            return static::set($key, '');
        }

        $encrypted = 'enc::'.Crypt::encryptString($trimmed);

        return static::set($key, $encrypted);
    }

    public static function deleteKey(string $key): void
    {
        static::where('key', $key)->delete();
        static::clearCache();
    }
}

