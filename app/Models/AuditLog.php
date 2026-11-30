<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Jejak audit aktivitas penting (blueprint bagian 13). Hanya dapat ditambah, tidak dapat diubah/dihapus.
 */
#[Fillable(['user_id', 'action', 'description', 'auditable_type', 'auditable_id', 'properties', 'ip_address', 'user_agent'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * Kelompok aksi untuk filter tampilan: [awalan aksi => label].
     *
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'auth' => 'Autentikasi',
        'user' => 'Pengguna & Role',
        'program' => 'Program Hibah',
        'proposal' => 'Proposal',
        'verification' => 'Verifikasi',
        'review' => 'Penilaian Reviewer',
        'tkt' => 'TKT',
        'decision' => 'Penetapan & Pengumuman',
        'implementation' => 'Pelaksanaan',
        'research' => 'Profil Riset',
        'export' => 'Ekspor Data',
        'system' => 'Pengaturan Sistem',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Audit log tidak dapat dihapus.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[strtok($this->action, '.')] ?? 'Lainnya';
    }
}
