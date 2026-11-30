<?php

namespace App\Models;

use App\Enums\ReportStatus;
use App\Enums\ReportType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan kemajuan atau laporan akhir beserta hasil evaluasi/monev (blueprint bagian 10).
 */
#[Fillable([
    'type', 'status', 'progress_percent', 'activities', 'budget_used', 'obstacles', 'next_plan',
    'file_path', 'file_name', 'financial_path', 'financial_name',
])]
class GrantReport extends Model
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
            'type' => ReportType::class,
            'status' => ReportStatus::class,
            'progress_percent' => 'integer',
            'budget_used' => 'decimal:2',
            'submitted_at' => 'datetime',
            'evaluated_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }
}
