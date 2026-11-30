<?php

namespace App\Models;

use App\Enums\ProposalDocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Metadata dokumen proposal. Berkas disimpan di disk privat "local" dan hanya
 * dapat diunduh melalui route yang memeriksa izin.
 */
#[Fillable(['type', 'path', 'original_name', 'size', 'uploaded_by'])]
class ProposalDocument extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProposalDocumentType::class,
            'size' => 'integer',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
