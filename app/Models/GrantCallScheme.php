<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Skema yang dibuka pada suatu pembukaan hibah, beserta pagu dan kuota yang
 * berlaku khusus untuk pembukaan tersebut.
 */
class GrantCallScheme extends Pivot
{
    protected $table = 'grant_call_scheme';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'budget_limit' => 'decimal:2',
            'quota' => 'integer',
        ];
    }
}
