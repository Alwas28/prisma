<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\AccessControl;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'nidn', 'email', 'phone', 'password', 'is_active', 'notify_by_email', 'faculty_id', 'study_program_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'notify_by_email' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'notify_by_email' => 'boolean',
        ];
    }

    /**
     * Fakultas selalu mengikuti program studi bila program studi diisi.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('study_program_id') && $user->study_program_id) {
                $user->faculty_id = StudyProgram::whereKey($user->study_program_id)->value('faculty_id');
            }
        });

        static::deleted(function (User $user) {
            if ($user->photo_path) {
                Storage::disk('local')->delete($user->photo_path);
            }
        });
    }

    /**
     * URL foto profil (dengan penanda versi agar cache diperbarui saat foto diganti), atau null bila belum ada.
     */
    public function photoUrl(): ?string
    {
        return $this->photo_path
            ? route('users.photo', ['user' => $this->id, 'v' => substr(md5($this->photo_path), 0, 8)])
            : null;
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    /**
     * Fakultas yang membatasi data yang boleh dilihat: berlaku untuk Auditor/Pimpinan Fakultas
     * yang memiliki fakultas dan tidak memegang role tingkat universitas.
     */
    public function scopedFacultyId(): ?int
    {
        if (! $this->faculty_id || ! $this->hasRole(Role::AUDITOR) || $this->isAdmin() || $this->hasRole(Role::PIMPINAN)) {
            return null;
        }

        return $this->faculty_id;
    }

    public function unitLabel(): ?string
    {
        if ($this->study_program_id) {
            return $this->studyProgram?->fullName().' · '.$this->faculty?->name;
        }

        return $this->faculty?->name;
    }

    public function researcherProfile(): HasOne
    {
        return $this->hasOne(ResearcherProfile::class);
    }

    public function researchRecords(): HasMany
    {
        return $this->hasMany(ResearchRecord::class);
    }

    /**
     * Identitas peneliti wajib (ORCID, SINTA, Scopus/"belum memiliki", Google Scholar) sudah lengkap.
     */
    public function hasCompleteResearchIdentifiers(): bool
    {
        return $this->researcherProfile?->isComplete() ?? false;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withTimestamps();
    }

    /**
     * Proposal yang diketuai pengguna.
     */
    public function ledProposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'leader_id');
    }

    /**
     * Keanggotaan pengguna pada tim proposal lain.
     */
    public function proposalMemberships(): HasMany
    {
        return $this->hasMany(ProposalMember::class);
    }

    public function reviewAssignments(): HasMany
    {
        return $this->hasMany(ReviewAssignment::class, 'reviewer_id');
    }

    /**
     * Determine whether the user has any of the given roles.
     */
    public function hasRole(string ...$roles): bool
    {
        return $this->roles->pluck('name')->intersect($roles)->isNotEmpty();
    }

    /**
     * Hak akses yang dapat diatur Super Admin (lihat AccessControl).
     */
    public function hasPermission(string $permission): bool
    {
        return AccessControl::allows($this, $permission);
    }

    public function assignRole(string $role): void
    {
        $this->roles()->syncWithoutDetaching(Role::where('name', $role)->firstOrFail());
        $this->unsetRelation('roles');
    }

    /**
     * Apakah pengguna ini satu-satunya Super Admin yang masih aktif.
     */
    public function isLastActiveSuperAdmin(): bool
    {
        if (! $this->hasRole(Role::SUPER_ADMIN)) {
            return false;
        }

        return ! static::query()
            ->whereKeyNot($this->id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', Role::SUPER_ADMIN))
            ->exists();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(...Role::ADMIN_ROLES);
    }

    /**
     * Label of the user's most significant role, for display.
     */
    public function roleLabel(): string
    {
        $order = array_keys(Role::definitions());

        $role = $this->roles
            ->sortBy(fn (Role $role) => array_search($role->name, $order))
            ->first();

        return $role?->label ?? 'Pengguna';
    }

    public function initials(): string
    {
        return collect(explode(' ', preg_replace('/[^\pL\s]/u', '', $this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    }
}
