<?php

namespace App\Models;

use App\Enums\ProposalSection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isi satu bagian substansi proposal (tabel proposal_sections).
 */
#[Fillable(['section_key', 'content'])]
class ProposalSectionContent extends Model
{
    protected $table = 'proposal_sections';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'section_key' => ProposalSection::class,
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }
}
