<?php

namespace App\Models;

use Database\Factories\HelpArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Artikel Panduan Penggunaan SIMHIT (Markdown), dikelompokkan per kategori dan dapat dibatasi untuk role tertentu.
 */
#[Fillable(['category', 'title', 'slug', 'summary', 'body', 'audience', 'sort_order', 'is_published'])]
class HelpArticle extends Model
{
    /** @use HasFactory<HelpArticleFactory> */
    use HasFactory;

    /**
     * @var array<string, array{0: string, 1: string}> kunci => [label, ikon]
     */
    public const CATEGORIES = [
        'memulai' => ['Memulai', 'fa-rocket'],
        'proposal' => ['Pengajuan Proposal', 'fa-file-signature'],
        'tkt' => ['Pengukuran TKT', 'fa-gauge-high'],
        'penilaian' => ['Penilaian & Validasi', 'fa-user-check'],
        'pelaksanaan' => ['Pelaksanaan Hibah', 'fa-person-digging'],
        'profil_riset' => ['Profil Riset & Portal', 'fa-id-badge'],
        'administrasi' => ['Administrasi LPPM', 'fa-sliders'],
        'laporan' => ['Laporan & Penetapan', 'fa-chart-column'],
        'faq' => ['Pertanyaan Umum', 'fa-circle-question'],
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => 'array',
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Artikel terbit yang ditujukan untuk role pengguna (atau untuk semua pengguna).
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $roles = $user->roles->pluck('name')->all();

        $query->where('is_published', true)->where(function (Builder $query) use ($roles) {
            $query->whereNull('audience');
            foreach ($roles as $role) {
                $query->orWhereJsonContains('audience', $role);
            }
        });
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->can('manage-help')) {
            return true;
        }

        return $this->is_published && ($this->audience === null || $user->roles->pluck('name')->intersect($this->audience)->isNotEmpty());
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category][0] ?? 'Lainnya';
    }

    public function categoryIcon(): string
    {
        return self::CATEGORIES[$this->category][1] ?? 'fa-book';
    }

    public function audienceLabel(): string
    {
        if (empty($this->audience)) {
            return 'Semua pengguna';
        }

        $definitions = Role::definitions();

        return collect($this->audience)->map(fn (string $role) => $definitions[$role]['label'] ?? $role)->implode(', ');
    }

    /**
     * Isi artikel sebagai HTML aman: HTML mentah dibuang dan tautan berbahaya (javascript:) diabaikan.
     */
    public function bodyHtml(): HtmlString
    {
        return new HtmlString(Str::markdown($this->body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]));
    }

    /**
     * Teks polos isi artikel (untuk cuplikan pencarian).
     */
    public function plainText(): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags($this->bodyHtml()->toHtml())));
    }

    /**
     * Cuplikan di sekitar kata pencarian dengan kata yang cocok ditandai; aman untuk ditampilkan tanpa escape.
     */
    public function excerpt(?string $term = null, int $length = 180): HtmlString
    {
        $text = $this->plainText();
        $term = trim((string) $term);
        $position = $term !== '' ? mb_stripos($text, $term) : false;

        if ($position === false) {
            return new HtmlString(e(Str::limit($this->summary ?: $text, $length)));
        }

        $start = max(0, $position - intdiv($length, 3));
        $snippet = mb_substr($text, $start, $length);
        $escaped = e(($start > 0 ? '…' : '').$snippet.($start + $length < mb_strlen($text) ? '…' : ''));
        $highlighted = preg_replace('/('.preg_quote(e($term), '/').')/iu', '<mark>$1</mark>', $escaped);

        return new HtmlString($highlighted ?? $escaped);
    }

    /**
     * Slug unik dari judul.
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'panduan';
        $slug = $base;
        $suffix = 2;

        while (self::query()->where('slug', $slug)->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
