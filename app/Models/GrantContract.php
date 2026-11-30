<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kontrak hibah (blueprint bagian 10): nomor, tanggal, nilai dana, dan tahapan pencairan.
 */
#[Fillable(['contract_number', 'signed_at', 'amount', 'first_tranche_percent', 'file_path', 'file_name', 'recorded_by'])]
class GrantContract extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signed_at' => 'date',
            'amount' => 'decimal:2',
            'first_tranche_percent' => 'integer',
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

    public function firstTrancheAmount(): float
    {
        return round((float) $this->amount * $this->first_tranche_percent / 100, 2);
    }

    public function secondTrancheAmount(): float
    {
        return round((float) $this->amount - $this->firstTrancheAmount(), 2);
    }
}
