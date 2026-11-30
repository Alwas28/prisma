<?php

namespace App\Support\Research;

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Konektor Web Service SISTER (penelitian, pengabdian, publikasi/HKI) berdasarkan NIDN dosen.
 *
 * Kredensial diberikan Kementerian kepada perguruan tinggi dan diisi Super Admin di Pengaturan
 * (kata sandi disimpan terenkripsi). Nama endpoint & kolom mengikuti pola umum Web Service SISTER
 * dan dibaca secara toleran; sesuaikan dengan dokumentasi resmi yang diterima kampus.
 */
class SisterClient
{
    public const DEFAULT_BASE_URL = 'https://sister-api.kemdikbud.go.id/ws.php/1.0';

    private const TOKEN_CACHE_KEY = 'simhit.sister.token';

    public static function isConfigured(): bool
    {
        return filled(Setting::get('sister_username')) && filled(Setting::get('sister_id_pengguna')) && filled(self::password());
    }

    public static function encryptPassword(string $password): string
    {
        return Crypt::encryptString($password);
    }

    public static function forgetToken(): void
    {
        Cache::forget(self::TOKEN_CACHE_KEY);
    }

    /**
     * Uji autentikasi ke SISTER dengan kredensial yang tersimpan.
     */
    public function testConnection(): void
    {
        if (! self::isConfigured()) {
            throw new ResearchSyncException('Lengkapi username, kata sandi, dan ID pengguna SISTER.');
        }

        self::forgetToken();
        $this->token();
    }

    /**
     * Seluruh penelitian, pengabdian, dan publikasi/HKI dosen sebagai kandidat rekam riset.
     *
     * @return list<array<string, mixed>>
     */
    public function records(string $nidn): array
    {
        if (! self::isConfigured()) {
            throw new ResearchSyncException('Koneksi SISTER belum dikonfigurasi oleh Super Admin.');
        }

        $sdmId = $this->sdmId($nidn);

        return [
            ...$this->map($this->get('penelitian', ['id_sdm' => $sdmId]), fn () => ResearchRecordType::Research),
            ...$this->map($this->get('pengabdian', ['id_sdm' => $sdmId]), fn () => ResearchRecordType::CommunityService),
            ...$this->map($this->get('publikasi', ['id_sdm' => $sdmId]), fn (array $item) => $this->publicationType($item)),
        ];
    }

    private function sdmId(string $nidn): string
    {
        $people = $this->get('referensi/sdm', ['nidn' => $nidn]);
        $id = $people[0]['id_sdm'] ?? $people[0]['id'] ?? null;

        if (! $id) {
            throw new ResearchSyncException("Dosen dengan NIDN {$nidn} tidak ditemukan di SISTER.");
        }

        return (string) $id;
    }

    /**
     * @param  array<string, string>  $query
     * @return list<array<string, mixed>>
     */
    private function get(string $endpoint, array $query): array
    {
        $response = ResearchHttp::send('SISTER', fn () => ResearchHttp::client()
            ->withToken($this->token())
            ->get($this->baseUrl().'/'.$endpoint, $query), nullOnNotFound: true);

        $json = $response?->json() ?? [];
        $items = array_is_list($json) ? $json : ($json['data'] ?? []);

        return array_values(array_filter(is_array($items) ? $items : [], 'is_array'));
    }

    private function token(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addMinutes(50), function () {
            $json = ResearchHttp::send('SISTER', fn () => ResearchHttp::client()->post($this->baseUrl().'/authorize', [
                'username' => Setting::get('sister_username'),
                'password' => self::password(),
                'id_pengguna' => Setting::get('sister_id_pengguna'),
            ]))->json();

            $token = $json['token'] ?? $json['access_token'] ?? $json['data']['token'] ?? null;

            if (! $token) {
                throw new ResearchSyncException('Autentikasi SISTER gagal. Periksa kredensial di Pengaturan.');
            }

            return (string) $token;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  callable(array<string, mixed>): ResearchRecordType  $type
     * @return list<array<string, mixed>>
     */
    private function map(array $items, callable $type): array
    {
        return collect($items)
            ->filter(fn (array $item) => filled($item['judul'] ?? null))
            ->map(function (array $item) use ($type) {
                $recordType = $type($item);
                $date = (string) ($item['tahun_pelaksanaan'] ?? $item['tahun'] ?? $item['tanggal'] ?? $item['tanggal_terbit'] ?? '');

                return [
                    'type' => $recordType->value,
                    'source' => ResearchRecordSource::Sister->value,
                    'external_id' => isset($item['id']) ? (string) $item['id'] : null,
                    'title' => mb_substr(trim(strip_tags((string) $item['judul'])), 0, 500),
                    'year' => preg_match('/(19|20)\d{2}/', $date, $match) ? (int) $match[0] : null,
                    'venue' => $item['nama_jurnal'] ?? $item['judul_buku'] ?? $item['penerbit'] ?? $item['nama_skim'] ?? $item['skema'] ?? null,
                    'doi' => $item['doi'] ?? null,
                    'issn' => $item['issn'] ?? null,
                    'isbn' => $item['isbn'] ?? null,
                    'url' => $item['tautan'] ?? $item['url'] ?? null,
                    'ipr_number' => $recordType === ResearchRecordType::IntellectualProperty ? ($item['nomor_paten'] ?? $item['nomor'] ?? null) : null,
                    'funding_source' => $item['sumber_dana'] ?? $item['nama_lembaga_pemberi_dana'] ?? null,
                    'funding_amount' => is_numeric($item['dana'] ?? $item['jumlah_dana'] ?? null) ? (float) ($item['dana'] ?? $item['jumlah_dana']) : null,
                    'role' => $this->role($item),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function publicationType(array $item): ResearchRecordType
    {
        $category = strtolower((string) ($item['kategori_kegiatan'] ?? $item['jenis_publikasi'] ?? $item['kategori'] ?? ''));

        return match (true) {
            str_contains($category, 'paten') || str_contains($category, 'cipta') || str_contains($category, 'kekayaan')
                || str_contains($category, 'merek') || str_contains($category, 'desain') => ResearchRecordType::IntellectualProperty,
            str_contains($category, 'bab') || str_contains($category, 'chapter') => ResearchRecordType::BookChapter,
            str_contains($category, 'buku') => ResearchRecordType::Book,
            str_contains($category, 'prosiding') || str_contains($category, 'seminar') || str_contains($category, 'konferensi') => ResearchRecordType::Proceeding,
            str_contains($category, 'media massa') || str_contains($category, 'koran') => ResearchRecordType::MassMedia,
            str_contains($category, 'jurnal') || str_contains($category, 'artikel') || $category === '' => ResearchRecordType::Article,
            default => ResearchRecordType::Other,
        };
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function role(array $item): ?string
    {
        $role = strtolower((string) ($item['peran'] ?? $item['jenis_peran'] ?? ''));

        return match (true) {
            str_contains($role, 'ketua') => 'ketua',
            str_contains($role, 'anggota') => 'anggota',
            default => null,
        };
    }

    private function baseUrl(): string
    {
        return rtrim(Setting::get('sister_base_url') ?: self::DEFAULT_BASE_URL, '/');
    }

    private static function password(): ?string
    {
        $encrypted = Setting::get('sister_password');

        if ($encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }
}
