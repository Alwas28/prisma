<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jawaban satu indikator: persentase ketercapaian (0–100, kelipatan 20).
 */
#[Fillable(['tkt_indicator_id', 'achievement', 'note'])]
class TktResponse extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'achievement' => 'integer',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(TktAssessment::class, 'tkt_assessment_id');
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(TktIndicator::class, 'tkt_indicator_id');
    }
}
