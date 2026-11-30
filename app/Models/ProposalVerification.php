<?php

namespace App\Models;

use App\Enums\VerificationResult;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat verifikasi administrasi proposal. Setiap keputusan disimpan sebagai baris baru.
 */
#[Fillable(['verifier_id', 'result', 'checklist', 'notes'])]
class ProposalVerification extends Model
{
    /**
     * Butir pemeriksaan administrasi (blueprint bagian 9.1).
     *
     * @var array<string, string>
     */
    public const CHECKLIST = [
        'documents' => 'Dokumen wajib lengkap dan dapat dibuka',
        'format' => 'Format proposal sesuai template',
        'team' => 'Identitas dan komposisi tim sesuai ketentuan skema',
        'scheme_requirements' => 'Memenuhi persyaratan skema',
        'member_approval' => 'Seluruh anggota telah menyetujui',
        'budget' => 'RAB layak secara administratif dan tidak melebihi pagu',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => VerificationResult::class,
            'checklist' => 'array',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_id');
    }
}
