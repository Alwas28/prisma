<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kriteria rubrik penilaian substansi per skema (blueprint bagian 9.2).
 */
#[Fillable(['name', 'description', 'weight', 'position'])]
class ReviewCriterion extends Model
{
    protected $table = 'review_criteria';

    /**
     * Contoh bobot rancangan awal blueprint (bukan bobot resmi BIMA).
     *
     * @var list<array{name: string, weight: int, description: string}>
     */
    public const BLUEPRINT_DEFAULTS = [
        ['name' => 'Urgensi dan rumusan masalah', 'weight' => 15, 'description' => 'Kejelasan masalah dan pentingnya kegiatan.'],
        ['name' => 'Kebaruan dan kontribusi', 'weight' => 20, 'description' => 'State of the art, kebaruan, dan kontribusi keilmuan/masyarakat.'],
        ['name' => 'Metodologi dan kelayakan', 'weight' => 25, 'description' => 'Ketepatan metode dan kelayakan pelaksanaan.'],
        ['name' => 'Rekam jejak dan kapasitas tim', 'weight' => 10, 'description' => 'Kompetensi dan pembagian peran tim.'],
        ['name' => 'Luaran dan dampak', 'weight' => 15, 'description' => 'Kejelasan target luaran dan dampaknya.'],
        ['name' => 'Kewajaran RAB dan jadwal', 'weight' => 10, 'description' => 'Kesesuaian anggaran dan jadwal dengan kegiatan.'],
        ['name' => 'Kesesuaian roadmap', 'weight' => 5, 'description' => 'Keterkaitan dengan roadmap penelitian/PkM.'],
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight' => 'integer',
            'position' => 'integer',
        ];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(GrantScheme::class, 'grant_scheme_id');
    }
}
