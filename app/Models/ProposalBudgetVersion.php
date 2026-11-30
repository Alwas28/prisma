<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salinan RAB pada saat proposal diajukan / diajukan ulang (tidak dapat diubah).
 *
 * @property list<array{category: string, description: string, volume: float, unit: string, unit_cost: float, total: float}> $items
 */
#[Fillable(['version', 'label', 'items', 'total', 'created_by'])]
class ProposalBudgetVersion extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
            'total' => 'decimal:2',
            'version' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Ringkasan perubahan dibanding versi sebelumnya.
     *
     * @return array{added: int, removed: int, changed: int, delta: float}
     */
    public function changesFrom(?self $previous): array
    {
        if (! $previous) {
            return ['added' => count($this->items), 'removed' => 0, 'changed' => 0, 'delta' => (float) $this->total];
        }

        $key = fn (array $item) => $item['category'].'|'.mb_strtolower(trim($item['description']));
        $current = collect($this->items)->keyBy($key);
        $before = collect($previous->items)->keyBy($key);

        return [
            'added' => $current->keys()->diff($before->keys())->count(),
            'removed' => $before->keys()->diff($current->keys())->count(),
            'changed' => $current->filter(fn (array $item, string $itemKey) => $before->has($itemKey)
                && (abs($before[$itemKey]['total'] - $item['total']) > 0.009 || $before[$itemKey]['unit'] !== $item['unit']))->count(),
            'delta' => (float) $this->total - (float) $previous->total,
        ];
    }
}
