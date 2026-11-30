<?php

namespace App\Models;

use App\Enums\OutputAchievement;
use App\Enums\OutputType;
use App\Enums\OutputValidationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Luaran hibah dan validasinya oleh LPPM.
 */
#[Fillable(['type', 'title', 'achievement', 'reference', 'evidence_path', 'evidence_name'])]
class GrantOutput extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'validation_status' => 'menunggu',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OutputType::class,
            'achievement' => OutputAchievement::class,
            'validation_status' => OutputValidationStatus::class,
            'validated_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
