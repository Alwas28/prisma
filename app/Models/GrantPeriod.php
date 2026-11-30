<?php

namespace App\Models;

use Database\Factories\GrantPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Periode = tahun anggaran hibah (mis. Periode 2026). Jadwal tahapan diatur pada GrantCall.
 */
#[Fillable(['year', 'description'])]
class GrantPeriod extends Model
{
    /** @use HasFactory<GrantPeriodFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
        ];
    }

    /**
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => "Periode {$this->year}");
    }

    public function calls(): HasMany
    {
        return $this->hasMany(GrantCall::class);
    }
}
