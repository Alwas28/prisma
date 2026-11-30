<?php

namespace App\Models;

use App\Enums\MonitoringMethod;
use App\Enums\MonitoringStatus;
use Database\Factories\MonitoringVisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jadwal monitoring & evaluasi (monev) satu hibah: jadwal, evaluator, hasil, rekomendasi,
 * kesesuaian target, dan tindak lanjut pengusul.
 */
#[Fillable([
    'scheduled_at', 'method', 'location', 'evaluator_id', 'status', 'target_fit', 'findings',
    'recommendation', 'completed_at', 'follow_up', 'followed_up_at', 'cancel_reason', 'created_by',
])]
class MonitoringVisit extends Model
{
    /** @use HasFactory<MonitoringVisitFactory> */
    use HasFactory;

    /**
     * @var array<string, string>
     */
    public const TARGET_FIT = [
        'sesuai' => 'Sesuai target',
        'sebagian' => 'Sebagian sesuai',
        'tidak_sesuai' => 'Tidak sesuai target',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'dijadwalkan',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'method' => MonitoringMethod::class,
            'status' => MonitoringStatus::class,
            'completed_at' => 'datetime',
            'followed_up_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targetFitLabel(): ?string
    {
        return $this->target_fit ? (self::TARGET_FIT[$this->target_fit] ?? $this->target_fit) : null;
    }

    public function needsFollowUp(): bool
    {
        return $this->status === MonitoringStatus::Completed && filled($this->recommendation) && $this->follow_up === null;
    }
}
