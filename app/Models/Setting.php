<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pengaturan global (key-value) yang dikelola Super Admin. Nilai dibaca dari cache;
 * kunci yang belum pernah disimpan memakai nilai bawaan di DEFAULTS.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    private const CACHE_KEY = 'simhit.settings';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var array<string, string>
     */
    public const DEFAULTS = [
        'app_name' => '',
        'app_description' => 'Sistem informasi hibah internal penelitian dan pengabdian kepada masyarakat: pengajuan proposal, seleksi, pelaksanaan, pelaporan, serta direktori kepakaran dan karya riset dosen.',
        'institution_name' => 'Universitas Muhammadiyah Kendari',
        'lppm_name' => 'Lembaga Penelitian dan Pengabdian kepada Masyarakat (LPPM)',
        'address' => 'Jl. K.H. Ahmad Dahlan No. 10, Kendari, Sulawesi Tenggara',
        'contact' => '',
        'city' => 'Kendari',
        'chairman_title' => 'Ketua LPPM',
        'chairman_name' => '',
        'chairman_nidn' => '',
        'logo_path' => '',
        'mail_enabled' => '1',
        'reminder_days' => '3,1',
        'research_ids_required' => '1',
        'public_portal_enabled' => '1',
        'openalex_mailto' => '',
        'openalex_api_key' => '',
        'sister_base_url' => '',
        'sister_username' => '',
        'sister_password' => '',
        'sister_id_pengguna' => '',
    ];

    public static function get(string $key): string
    {
        return self::cachedValues()[$key] ?? self::DEFAULTS[$key] ?? '';
    }

    public static function enabled(string $key): bool
    {
        return self::get($key) === '1';
    }

    /**
     * Hari sebelum tenggat yang memicu pengingat, mis. "3,1" → [3, 1].
     *
     * @return list<int>
     */
    public static function reminderDays(): array
    {
        $days = collect(explode(',', self::get('reminder_days')))
            ->map(fn (string $day) => (int) trim($day))
            ->filter(fn (int $day) => $day >= 0 && $day <= 30)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return $days !== [] ? $days : [3, 1];
    }

    /**
     * Nama aplikasi dari Pengaturan (bila diisi) menggantikan APP_NAME di .env: dipakai judul halaman,
     * meta tag berbagi tautan, template email, dan nama pengirim email yang masih mengikuti APP_NAME.
     * Dipanggil saat aplikasi boot.
     */
    public static function applyApplicationName(): void
    {
        $default = (string) (config('simhit.default_app_name') ?? config('app.name'));
        config(['simhit.default_app_name' => $default]);

        $name = trim(self::get('app_name'));
        $current = (string) config('app.name');
        $target = $name !== '' ? $name : $default;

        if ($target === $current) {
            return;
        }

        config(['app.name' => $target]);

        if (in_array(config('mail.from.name'), [$default, $current], true)) {
            config(['mail.from.name' => $target]);
        }
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                self::updateOrCreate(['key' => $key], ['value' => (string) $value]);
            }
        }

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, string>
     */
    private static function cachedValues(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => Schema::hasTable('settings')
                ? self::query()->pluck('value', 'key')->map(fn ($value) => (string) $value)->all()
                : []);
        } catch (Throwable) {
            return [];
        }
    }
}
