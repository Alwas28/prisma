<?php

namespace App\Models;

use App\Enums\ActivityType;
use Database\Factories\GrantSchemeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'name', 'activity_type', 'description',
    'duration_months', 'max_members', 'requires_tkt', 'requirements', 'configuration', 'is_active',
])]
class GrantScheme extends Model
{
    /** @use HasFactory<GrantSchemeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activity_type' => ActivityType::class,
            'duration_months' => 'integer',
            'max_members' => 'integer',
            'requires_tkt' => 'boolean',
            'configuration' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(ReviewCriterion::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Rubrik siap dipakai bila memiliki kriteria dengan total bobot tepat 100%.
     */
    public function hasValidRubric(): bool
    {
        $criteria = $this->relationLoaded('criteria') ? $this->criteria : $this->criteria()->get();

        return $criteria->isNotEmpty() && $criteria->sum('weight') === 100;
    }

    public function calls(): BelongsToMany
    {
        return $this->belongsToMany(GrantCall::class, 'grant_call_scheme')
            ->using(GrantCallScheme::class)
            ->withPivot(['budget_limit', 'quota']);
    }
}
