<?php

namespace App\Livewire\Forms;

use App\Models\Faculty;
use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

class UserForm extends Form
{
    public ?User $user = null;

    public string $name = '';

    public string $nidn = '';

    public string $email = '';

    public string $phone = '';

    /**
     * Program studi (dosen) atau, bila kosong, fakultas saja (mis. auditor/pimpinan fakultas).
     */
    public string $study_program_id = '';

    public string $faculty_id = '';

    /**
     * @var list<string>
     */
    public array $roles = [];

    /**
     * Kata sandi awal (opsional saat membuat akun; kosong = dibuat otomatis).
     */
    public string $password = '';

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nidn' => ['nullable', 'string', 'regex:/^\d{8,18}$/', Rule::unique(User::class)->ignore($this->user?->id)],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->user?->id)],
            'phone' => ['nullable', 'string', 'regex:/^(\+62|62|0)8\d{7,12}$/'],
            'study_program_id' => ['nullable', 'integer', Rule::exists(StudyProgram::class, 'id')],
            'faculty_id' => ['nullable', 'integer', Rule::exists(Faculty::class, 'id')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(Role::assignableBy(Auth::user()))],
            'password' => $this->user ? ['prohibited'] : ['nullable', 'string', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'roles.required' => 'Pilih minimal satu role.',
            'roles.min' => 'Pilih minimal satu role.',
            'roles.*.in' => 'Anda tidak berwenang memberikan role tersebut.',
            'nidn.regex' => 'NIDN/NIDK harus berupa 8–18 digit angka.',
            'phone.regex' => 'Nomor HP tidak valid (contoh: 081234567890).',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nama lengkap',
            'nidn' => 'NIDN/NIDK',
            'phone' => 'nomor HP',
            'roles' => 'role',
            'password' => 'kata sandi',
            'study_program_id' => 'program studi',
            'faculty_id' => 'fakultas',
        ];
    }

    public function setUser(User $user): void
    {
        $this->user = $user;
        $this->name = $user->name;
        $this->nidn = $user->nidn ?? '';
        $this->email = $user->email;
        $this->phone = $user->phone ?? '';
        $this->study_program_id = (string) ($user->study_program_id ?? '');
        $this->faculty_id = (string) ($user->faculty_id ?? '');
        $this->roles = $user->roles->pluck('name')->all();
    }

    /**
     * Simpan akun. Mengembalikan [pengguna, kata sandi awal bila dibuat otomatis/diisi].
     *
     * @return array{0: User, 1: ?string}
     *
     * @throws ValidationException
     */
    public function save(): array
    {
        $this->email = Str::lower(trim($this->email));
        $validated = $this->validate();
        $actor = Auth::user();

        if ($this->user?->is($actor) && $actor->hasRole(Role::SUPER_ADMIN) && ! in_array(Role::SUPER_ADMIN, $validated['roles'], true)) {
            throw ValidationException::withMessages(['form.roles' => 'Anda tidak dapat melepas role Super Admin dari akun sendiri.']);
        }

        $plainPassword = null;

        $user = DB::transaction(function () use ($validated, $actor, &$plainPassword) {
            $attributes = [
                'name' => $validated['name'],
                'nidn' => $validated['nidn'] ?: null,
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?: null,
                'study_program_id' => $validated['study_program_id'] ?: null,
                'faculty_id' => $validated['study_program_id']
                    ? StudyProgram::whereKey($validated['study_program_id'])->value('faculty_id')
                    : ($validated['faculty_id'] ?: null),
            ];

            if ($this->user) {
                $user = $this->user;
                $user->update($attributes);
            } else {
                $plainPassword = $validated['password'] ?: Str::password(10, symbols: false);
                $user = User::create([...$attributes, 'password' => $plainPassword]);
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            // Role di luar kewenangan pengubah dipertahankan apa adanya.
            $assignable = Role::assignableBy($actor);
            $kept = $user->roles()->whereNotIn('name', $assignable)->pluck('roles.id');
            $chosen = Role::whereIn('name', $validated['roles'])->pluck('id');
            $user->roles()->sync($kept->merge($chosen)->unique()->all());
            $user->unsetRelation('roles');

            return $user;
        });

        $this->reset();

        return [$user, $plainPassword];
    }
}
