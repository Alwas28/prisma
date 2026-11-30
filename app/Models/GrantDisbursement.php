<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pencairan dana hibah per termin (Tahap I setelah kontrak, Tahap II setelah laporan kemajuan diterima).
 */
#[Fillable(['tranche', 'amount', 'disbursed_on', 'reference', 'note', 'recorded_by'])]
class GrantDisbursement extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tranche' => 'integer',
            'amount' => 'decimal:2',
            'disbursed_on' => 'date',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
