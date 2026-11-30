<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

/**
 * Pengumuman umum LPPM. Audiens null berarti semua pengguna; selain itu daftar nama role.
 * Pengumuman tampil bila sudah diterbitkan dan belum melewati tanggal berakhir.
 */
#[Fillable(['title', 'body', 'audience', 'is_pinned', 'published_at', 'expires_at', 'notified_at', 'created_by'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => 'array',
            'is_pinned' => 'boolean',
            'published_at' => 'datetime',
            'expires_at' => 'date',
            'notified_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Pengumuman terbit yang ditujukan untuk pengguna ini.
     *
     * @param  Builder<Announcement>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $roles = $user->roles->pluck('name')->all();

        $query->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhereDate('expires_at', '>=', today()))
            ->where(function (Builder $query) use ($roles) {
                $query->whereNull('audience');
                foreach ($roles as $role) {
                    $query->orWhereJsonContains('audience', $role);
                }
            })
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(today());
    }

    /**
     * Isi pengumuman sebagai HTML aman: teks di-escape, tautan http(s) dapat diklik, baris baru dipertahankan.
     */
    public function bodyHtml(): HtmlString
    {
        $escaped = e($this->body);
        $linked = preg_replace(
            '~(https?://[^\s<]+[^\s<.,;:!?)\]\'"])~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer" class="link">$1</a>',
            $escaped,
        ) ?? $escaped;

        return new HtmlString(nl2br($linked));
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
     * Penerima notifikasi pengumuman: pengguna aktif sesuai audiens.
     *
     * @return Builder<User>
     */
    public function recipientsQuery(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->when(! empty($this->audience), fn (Builder $query) => $query->whereHas('roles', fn (Builder $query) => $query->whereIn('name', $this->audience)));
    }
}
