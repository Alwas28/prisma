<?php

namespace App\Models;

use App\Enums\ProposalDocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dokumen proposal versi lama: disimpan ketika dokumen diganti atau dihapus setelah
 * proposal pernah diajukan, sehingga riwayat revisi tetap dapat diperiksa.
 */
#[Fillable(['proposal_id', 'type', 'path', 'original_name', 'size', 'uploaded_by', 'uploaded_at', 'replaced_by', 'replaced_at'])]
class ProposalDocumentVersion extends Model
{
    public $timestamps = false;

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
            'uploaded_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }

    /**
     * Arsipkan dokumen yang akan diganti/dihapus (berkas tidak dihapus dari penyimpanan).
     */
    public static function archive(ProposalDocument $document, ?User $replacedBy): self
    {
        return self::create([
            'type' => $document->type,
            'path' => $document->path,
            'original_name' => $document->original_name,
            'size' => $document->size,
            'uploaded_by' => $document->uploaded_by,
            'uploaded_at' => $document->updated_at,
            'replaced_by' => $replacedBy?->id,
            'replaced_at' => now(),
            'proposal_id' => $document->proposal_id,
        ]);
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
