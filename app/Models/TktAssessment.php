<?php

namespace App\Models;

use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Support\TktCalculator;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Pengukuran TKT satu proposal pada satu tahap (awal, kemajuan, akhir).
 * Level hasil hitung sistem dan level tervalidasi disimpan terpisah.
 */
#[Fillable(['stage', 'tkt_instrument_id', 'status', 'validator_id'])]
class TktAssessment extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => TktAssessmentStage::class,
            'status' => TktAssessmentStatus::class,
            'calculated_level' => 'integer',
            'validated_level' => 'integer',
            'submitted_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(TktInstrument::class, 'tkt_instrument_id');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validator_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(TktResponse::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(TktEvidence::class);
    }

    /**
     * Indikator wajib bukti pada level yang diklaim tercapai, tetapi belum memiliki bukti.
     *
     * @return Collection<int, TktIndicator>
     */
    public function indicatorsMissingEvidence(): Collection
    {
        $this->loadMissing(['instrument.indicators', 'evidences']);
        $withEvidence = $this->evidences->pluck('tkt_indicator_id')->filter()->unique();

        return $this->instrument->indicators
            ->filter(fn (TktIndicator $indicator) => $indicator->requires_evidence
                && $indicator->level <= (int) $this->calculated_level
                && ! $withEvidence->contains($indicator->id))
            ->values();
    }

    /**
     * Masalah yang harus diselesaikan sebelum pengukuran dapat diajukan.
     *
     * @return list<string>
     */
    public function completionIssues(?int $target): array
    {
        $this->loadMissing(['instrument.indicators', 'responses']);

        if ($this->responses->count() < $this->instrument->indicators->count()) {
            return ['Jawaban seluruh indikator TKT belum disimpan.'];
        }

        $issues = [];

        if ((int) $this->calculated_level < 1) {
            $issues[] = 'Hasil pengukuran belum mencapai TKT 1.';
        }
        if ($this->stage === TktAssessmentStage::Initial && (! $target || $target < (int) $this->calculated_level)) {
            $issues[] = 'Target TKT belum diisi atau lebih rendah dari TKT awal.';
        }

        $missing = $this->indicatorsMissingEvidence()->count();
        if ($missing > 0) {
            $issues[] = "Bukti belum diunggah untuk {$missing} indikator yang wajib bukti.";
        }

        return $issues;
    }

    /**
     * Hitung ulang level dari jawaban indikator dan simpan sebagai calculated_level.
     */
    public function recalculate(): int
    {
        $this->loadMissing('instrument.indicators');
        $this->load('responses');

        $level = TktCalculator::calculate(
            $this->instrument,
            $this->responses->pluck('achievement', 'tkt_indicator_id')->all(),
        )['level'];

        $this->forceFill(['calculated_level' => $level])->save();

        return $level;
    }
}
