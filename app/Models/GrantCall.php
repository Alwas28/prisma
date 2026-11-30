<?php

namespace App\Models;

use App\Enums\GrantStage;
use Carbon\CarbonInterface;
use Database\Factories\GrantCallFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Pembukaan hibah dalam satu periode, beserta jadwal setiap tahapan.
 */
#[Fillable(['grant_period_id', 'name', 'description', 'is_published'])]
class GrantCall extends Model
{
    /** @use HasFactory<GrantCallFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'results_published_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(GrantPeriod::class, 'grant_period_id');
    }

    public function schemes(): BelongsToMany
    {
        return $this->belongsToMany(GrantScheme::class, 'grant_call_scheme')
            ->using(GrantCallScheme::class)
            ->withPivot(['budget_limit', 'quota']);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(GrantCallStage::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    /**
     * Pembukaan hibah yang dipublikasikan dan tahapan tertentu sedang berlangsung.
     *
     * @param  Builder<GrantCall>  $query
     */
    public function scopeInStage(Builder $query, GrantStage $stage, ?CarbonInterface $at = null): void
    {
        $date = ($at ?? now())->toDateString();

        $query->where('is_published', true)
            ->whereHas('stages', fn (Builder $query) => $query
                ->where('stage', $stage->value)
                ->whereDate('start_date', '<=', $date)
                ->whereDate('end_date', '>=', $date));
    }

    public function stage(GrantStage $stage): ?GrantCallStage
    {
        return $this->stages->firstWhere('stage', $stage);
    }

    /**
     * Apakah aksi pada tahapan ini diperbolehkan pada tanggal tertentu (default: hari ini).
     */
    public function isStageOpen(GrantStage $stage, ?CarbonInterface $at = null): bool
    {
        return $this->is_published && (bool) $this->stage($stage)?->isOngoing($at);
    }

    /**
     * Tahap terbuka; bila tahap itu tidak dijadwalkan, gunakan tahap cadangan.
     */
    public function isStageOpenOrFallback(GrantStage $stage, GrantStage $fallback, ?CarbonInterface $at = null): bool
    {
        return $this->stage($stage) ? $this->isStageOpen($stage, $at) : $this->isStageOpen($fallback, $at);
    }

    public function hasStageStarted(GrantStage $stage, ?CarbonInterface $at = null): bool
    {
        $scheduled = $this->stage($stage);

        return $this->is_published && $scheduled && ! ($at ?? now())->copy()->startOfDay()->lt($scheduled->start_date);
    }

    public function hasStageEnded(GrantStage $stage, ?CarbonInterface $at = null): bool
    {
        $scheduled = $this->stage($stage);

        return $scheduled && ($at ?? now())->copy()->startOfDay()->gt($scheduled->end_date);
    }

    /**
     * Hasil seleksi sudah diumumkan kepada pengusul.
     */
    public function hasPublishedResults(): bool
    {
        return $this->results_published_at !== null;
    }

    /**
     * Penetapan penerima dapat dilakukan sejak tahap penilaian dimulai hingga tahap pengumuman berakhir,
     * selama hasil belum diumumkan.
     */
    public function isDecisionWindowOpen(?CarbonInterface $at = null): bool
    {
        return ! $this->hasPublishedResults()
            && $this->hasStageStarted(GrantStage::Review, $at)
            && ! $this->hasStageEnded(GrantStage::Announcement, $at);
    }

    /**
     * Tahapan yang sedang berlangsung (bisa lebih dari satu bila jadwal beririsan).
     *
     * @return Collection<int, GrantCallStage>
     */
    public function ongoingStages(?CarbonInterface $at = null): Collection
    {
        return $this->stages->filter(fn (GrantCallStage $stage) => $stage->isOngoing($at))->values();
    }

    public function startsAt(): ?CarbonInterface
    {
        return $this->stages->min('start_date');
    }

    public function endsAt(): ?CarbonInterface
    {
        return $this->stages->max('end_date');
    }

    /**
     * Status keseluruhan berdasarkan jadwal: draft, upcoming, ongoing, atau finished.
     */
    public function phase(?CarbonInterface $at = null): string
    {
        $today = ($at ?? now())->copy()->startOfDay();

        return match (true) {
            ! $this->is_published => 'draft',
            $this->stages->isEmpty() || $today->lt($this->startsAt()) => 'upcoming',
            $today->gt($this->endsAt()) => 'finished',
            default => 'ongoing',
        };
    }
}
