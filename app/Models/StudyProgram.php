<?php

namespace App\Models;

use Database\Factories\StudyProgramFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Program studi di bawah satu fakultas.
 */
#[Fillable(['faculty_id', 'code', 'name', 'level'])]
class StudyProgram extends Model
{
    /** @use HasFactory<StudyProgramFactory> */
    use HasFactory;

    public const LEVELS = ['D3', 'D4', 'S1', 'S2', 'S3', 'Profesi'];

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function fullName(): string
    {
        return "{$this->level} {$this->name}";
    }
}
