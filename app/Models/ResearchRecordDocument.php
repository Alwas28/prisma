<?php

namespace App\Models;

use App\Enums\ResearchDocumentType;
use Database\Factories\ResearchRecordDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumen pendukung rekam riset (kontrak, SK, surat tugas, laporan, LoA, sertifikat, dll.) di penyimpanan privat.
 */
#[Fillable(['type', 'note', 'path', 'original_name', 'size', 'uploaded_by'])]
class ResearchRecordDocument extends Model
{
    /** @use HasFactory<ResearchRecordDocumentFactory> */
    use HasFactory;

    public const MAX_PER_RECORD = 10;

    public const MAX_KILOBYTES = 10240;

    public const MIMES = 'pdf,jpg,jpeg,png,doc,docx';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ResearchDocumentType::class,
            'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (ResearchRecordDocument $document) => Storage::disk('local')->delete($document->path));
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ResearchRecord::class, 'research_record_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function label(): string
    {
        return $this->type->label().($this->note ? ' – '.$this->note : '');
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1, ',', '.').' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
