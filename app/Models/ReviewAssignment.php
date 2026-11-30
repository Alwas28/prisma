<?php

namespace App\Models;

use App\Enums\ReviewAssignmentStatus;
use App\Enums\ReviewRecommendation;
use Database\Factories\ReviewAssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penugasan satu reviewer pada satu proposal beserta hasil penilaiannya (blueprint bagian 9.3).
 */
#[Fillable(['reviewer_id', 'assigned_by', 'status'])]
class ReviewAssignment extends Model
{
    /** @use HasFactory<ReviewAssignmentFactory> */
    use HasFactory;

    /**
     * Skala skor per kriteria (mengikuti BIMA: tanpa nilai 4).
     *
     * @var array<int, string>
     */
    public const SCORE_SCALE = [
        1 => 'Buruk',
        2 => 'Sangat Kurang',
        3 => 'Kurang',
        5 => 'Cukup',
        6 => 'Baik',
        7 => 'Sangat Baik',
    ];

    public const MAX_SCORE = 7;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'ditugaskan',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReviewAssignmentStatus::class,
            'recommendation' => ReviewRecommendation::class,
            'recommended_amount' => 'decimal:2',
            'total_score' => 'decimal:2',
            'declared_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(ReviewScore::class)->orderBy('id');
    }

    /**
     * Reviewer boleh membuka isi proposal hanya setelah menyatakan bebas konflik.
     */
    public function grantsProposalAccess(): bool
    {
        return in_array($this->status, [ReviewAssignmentStatus::InProgress, ReviewAssignmentStatus::Submitted], true);
    }

    /**
     * Nilai tertimbang = Σ skor × bobot (%) ; maksimal 7 × 100 = 700.
     */
    public function calculateTotal(): float
    {
        return (float) $this->scores->sum(fn (ReviewScore $score) => (int) $score->score * $score->weight);
    }

    public static function maxTotal(): int
    {
        return self::MAX_SCORE * 100;
    }
}
