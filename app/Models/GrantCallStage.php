<?php

namespace App\Models;

use App\Enums\GrantStage;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stage', 'start_date', 'end_date'])]
class GrantCallStage extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => GrantStage::class,
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(GrantCall::class, 'grant_call_id');
    }

    /**
     * Tanggal mulai dan selesai bersifat inklusif.
     */
    public function isOngoing(?CarbonInterface $at = null): bool
    {
        $today = ($at ?? now())->copy()->startOfDay();

        return $today->betweenIncluded($this->start_date, $this->end_date);
    }

    /**
     * Status tahapan relatif terhadap hari ini: done, ongoing, atau upcoming.
     */
    public function status(?CarbonInterface $at = null): string
    {
        $today = ($at ?? now())->copy()->startOfDay();

        return match (true) {
            $today->gt($this->end_date) => 'done',
            $today->lt($this->start_date) => 'upcoming',
            default => 'ongoing',
        };
    }
}
