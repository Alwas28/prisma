<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Berkas bukti TKT pada disk privat "local".
 */
#[Fillable(['tkt_indicator_id', 'path', 'original_name', 'size', 'description', 'uploaded_by'])]
class TktEvidence extends Model
{
    protected $table = 'tkt_evidences';

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(TktAssessment::class, 'tkt_assessment_id');
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(TktIndicator::class, 'tkt_indicator_id');
    }
}
