<?php

namespace App\Models;

use App\Enums\TktCalculationMethod;
use Database\Factories\TktInstrumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Instrumen pengukuran TKT berversi. Asesmen menyimpan instrumen yang dipakai sehingga
 * perubahan indikator pada versi berikutnya tidak mengubah hasil historis (blueprint 11.1).
 */
#[Fillable(['code', 'version', 'name', 'field', 'description', 'source_file', 'passing_threshold', 'calculation_method', 'is_active'])]
class TktInstrument extends Model
{
    /** @use HasFactory<TktInstrumentFactory> */
    use HasFactory;

    public const LEVELS = [1, 2, 3, 4, 5, 6, 7, 8, 9];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'calculation_method' => 'berurutan',
        'passing_threshold' => 80,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'passing_threshold' => 'integer',
            'calculation_method' => TktCalculationMethod::class,
            'is_active' => 'boolean',
        ];
    }

    public function indicators(): HasMany
    {
        return $this->hasMany(TktIndicator::class)->orderBy('level')->orderBy('position')->orderBy('id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(TktAssessment::class);
    }

    /**
     * Instrumen yang sudah dipakai asesmen tidak boleh diubah; buat versi baru.
     */
    public function isLocked(): bool
    {
        return $this->assessments()->exists();
    }

    /**
     * Aktifkan versi ini dan nonaktifkan versi lain dengan kode yang sama.
     */
    public function activate(): void
    {
        DB::transaction(function () {
            static::where('code', $this->code)->whereKeyNot($this->id)->update(['is_active' => false]);
            $this->update(['is_active' => true]);
        });
    }

    /**
     * Salin instrumen beserta indikatornya sebagai versi baru (nonaktif).
     */
    public function createNewVersion(): self
    {
        return DB::transaction(function () {
            $copy = $this->replicate(['is_active']);
            $copy->version = (int) static::where('code', $this->code)->max('version') + 1;
            $copy->is_active = false;
            $copy->save();

            foreach ($this->indicators as $indicator) {
                $copy->indicators()->create($indicator->only(['level', 'position', 'statement', 'weight', 'requires_evidence']));
            }

            return $copy;
        });
    }
}
