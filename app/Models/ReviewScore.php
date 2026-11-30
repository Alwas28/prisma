<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Skor satu kriteria. Nama dan bobot kriteria disalin agar perubahan rubrik tidak mengubah nilai historis.
 */
#[Fillable(['review_criterion_id', 'criterion_name', 'weight', 'score', 'comment'])]
class ReviewScore extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight' => 'integer',
            'score' => 'integer',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ReviewAssignment::class, 'review_assignment_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(ReviewCriterion::class, 'review_criterion_id');
    }
}
