<?php

use App\Livewire\Forms\UserForm;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Pengguna', 'subtitle' => 'Administrasi Sistem'])] #[Title('Pengguna')] class extends Component
{
    use WithPagination;

    public UserForm $form;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $status = '';

    public bool $showForm = false;

    public bool $showPassword = false;

    public ?string $issuedPassword = null;

    public ?string $issuedFor = null;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize('create', User::class);

        $this->form->reset();
        $this->form->roles = [Role::DOSEN];
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $userId): void
    {
        $user = User::with('roles')->findOrFail($userId);
        $this->authorize('update', $user);

        $this->resetValidation();
        $this->form->setUser($user);
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->form->user
            ? $this->authorize('update', $this->form->user)
            : $this->authorize('create', User::class);

        $isNew = $this->form->user === null;
        [$user, $plainPassword] = $this->form->save();

        $this->showForm = false;

        if ($plainPassword) {
            $this->revealPassword($user, $plainPassword);
        }

        Audit::log($isNew ? 'user.created' : 'user.updated', $user, ($isNew ? 'Membuat' : 'Mengubah')." akun {$user->name}", [
            'email' => $user->email,
            'role' => $user->roles()->pluck('name')->all(),
        ]);

        $this->dispatch('toast', type: 'success', message: $isNew
            ? "Akun {$user->name} berhasil dibuat."
            : "Akun {$user->name} berhasil diperbarui.");
    }

    public function toggleActive(int $userId): void
    {
        $user = User::with('roles')->findOrFail($userId);

        if (Auth::user()->cannot('toggleActive', $user)) {
            $this->dispatch('toast', type: 'error', message: $user->is(Auth::user())
                ? 'Anda tidak dapat menonaktifkan akun sendiri.'
                : 'Akun ini tidak dapat dinonaktifkan (Super Admin aktif terakhir atau di luar kewenangan Anda).');

            return;
        }

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        Audit::log($user->is_active ? 'user.activated' : 'user.deactivated', $user, ($user->is_active ? 'Mengaktifkan' : 'Menonaktifkan')." akun {$user->name}");

        $this->dispatch('toast', type: 'success', message: "Akun {$user->name} ".($user->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    public function resetPassword(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('resetPassword', $user);

        $plainPassword = Str::password(10, symbols: false);
        $user->forceFill(['password' => $plainPassword, 'remember_token' => Str::random(60)])->save();

        Audit::log('user.password_reset', $user, "Mengatur ulang kata sandi akun {$user->name}");

        $this->revealPassword($user, $plainPassword);
    }

    protected function revealPassword(User $user, string $plainPassword): void
    {
        $this->issuedPassword = $plainPassword;
        $this->issuedFor = "{$user->name} ({$user->email})";
        $this->showPassword = true;
    }

    public function closePassword(): void
    {
        $this->reset('issuedPassword', 'issuedFor', 'showPassword');
    }

    public function with(): array
    {
        $users = User::query()
            ->with(['roles', 'faculty', 'studyProgram'])
            ->when($this->search, fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%")
                ->orWhere('nidn', 'like', "%{$this->search}%")))
            ->when($this->role, fn ($query) => $query->whereHas('roles', fn ($query) => $query->where('name', $this->role)))
            ->when($this->status !== '', fn ($query) => $query->where('is_active', $this->status === 'aktif'))
            ->orderBy('name')
            ->paginate(15);

        return [
            'users' => $users,
            'roles' => Role::withCount('users')->get()->sortBy(fn (Role $role) => array_search($role->name, array_keys(Role::definitions())))->values(),
            'assignable' => Role::assignableBy(Auth::user()),
            'faculties' => Faculty::with('studyPrograms')->orderBy('name')->get(),
            'totals' => [
                'all' => User::count(),
                'active' => User::where('is_active', true)->count(),
                'inactive' => User::where('is_active', false)->count(),
            ],
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="stat-grid animate-fadeUp">
        @foreach ([
            ['fa-users', 'Total Pengguna', $totals['all'], '', 'var(--ac)', 'var(--ac-lt)'],
            ['fa-user-check', 'Aktif', $totals['active'], 'aktif', '#34d399', 'rgba(16,185,129,.14)'],
            ['fa-user-slash', 'Nonaktif', $totals['inactive'], 'nonaktif', '#f87171', 'rgba(239,68,68,.14)'],
        ] as [$icon, $label, $value, $statusValue, $color, $background])
            <button type="button" wire:click="$set('status', '{{ $statusValue }}')" class="stat-card text-left"
                style="cursor:pointer;{{ $status === $statusValue ? 'border-color:var(--ac)' : '' }}">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div>
                    <div class="stat-num">{{ $value }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </button>
        @endforeach
        <div class="stat-card" style="align-items:flex-start">
            <div class="min-w-0" style="flex:1">
                <div class="stat-label" style="margin:0 0 6px">Per role</div>
                <div style="display:flex;flex-wrap:wrap;gap:4px">
                    @foreach ($roles as $roleItem)
                        <button type="button" wire:click="$set('role', '{{ $role === $roleItem->name ? '' : $roleItem->name }}')"
                            class="badge {{ $role === $roleItem->name ? 'badge-accent' : 'badge-gray' }}" style="border:none;cursor:pointer">
                            {{ Str::before($roleItem->label, ' /') }} {{ $roleItem->users_count }}
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-users a-text"></i>Daftar Pengguna</div>
            <button type="button" class="btn btn-primary" wire:click="create">
                <i class="fa-solid fa-user-plus"></i><span class="hidden sm:inline">Tambah Pengguna</span>
            </button>
        </div>

        <div class="toolbar">
            <div class="f-input-icon" style="flex:1;min-width:200px;max-width:340px">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="f-input" style="width:100%" placeholder="Cari nama, email, atau NIDN..." wire:model.live.debounce.300ms="search">
            </div>
            <select class="f-input" wire:model.live="role">
                <option value="">Semua role</option>
                @foreach ($roles as $roleItem)
                    <option value="{{ $roleItem->name }}">{{ $roleItem->label }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="status">
                <option value="">Semua status</option>
                <option value="aktif">Aktif</option>
                <option value="nonaktif">Nonaktif</option>
            </select>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Pengguna</th>
                        <th>NIDN</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Login Terakhir</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        @php $canManage = auth()->user()->can('update', $user); @endphp
                        <tr wire:key="user-{{ $user->id }}" @unless ($user->is_active) style="opacity:.65" @endunless>
                            <td class="td-main">
                                <div style="display:flex;align-items:center;gap:10px">
                                    <x-user-avatar :user="$user" class="a-bg-lt a-text" style="width:32px;height:32px;border-radius:9px;display:grid;place-items:center;font-size:11px;font-weight:700;flex-shrink:0" />
                                    <div class="min-w-0">
                                        <div style="white-space:nowrap">
                                            {{ $user->name }}
                                            @if ($user->is(auth()->user()))
                                                <span class="badge badge-accent" style="padding:1px 7px">Anda</span>
                                            @endif
                                        </div>
                                        <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $user->email }}{{ $user->phone ? ' · '.$user->phone : '' }}</div>
                                        @if ($user->unitLabel())
                                            <div style="font-size:11px;color:var(--muted);font-weight:400">{{ $user->unitLabel() }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td><code style="font-size:12px">{{ $user->nidn ?? '—' }}</code></td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;max-width:260px">
                                    @forelse ($user->roles as $userRole)
                                        <span class="badge {{ in_array($userRole->name, Role::ADMIN_ROLES, true) ? 'badge-accent' : 'badge-blue' }}">{{ Str::before($userRole->label, ' /') }}</span>
                                    @empty
                                        <span class="badge badge-gray">Tanpa role</span>
                                    @endforelse
                                </div>
                            </td>
                            <td>
                                @if ($user->is_active)
                                    <span class="badge badge-green"><i class="fa-solid fa-check" style="font-size:9px"></i>Aktif</span>
                                @else
                                    <span class="badge badge-red"><i class="fa-solid fa-xmark" style="font-size:9px"></i>Nonaktif</span>
                                @endif
                            </td>
                            <td style="font-size:12px;white-space:nowrap">{{ $user->last_login_at?->diffForHumans() ?? 'Belum pernah' }}</td>
                            <td>
                                @if ($canManage)
                                    <div class="row-actions">
                                        <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $user->id }})"><i class="fa-solid fa-pen"></i></button>
                                        <button type="button" class="row-btn" title="Reset kata sandi" wire:click="resetPassword({{ $user->id }})"
                                            wire:confirm="Buat kata sandi baru untuk {{ $user->name }}? Kata sandi lama tidak berlaku lagi."><i class="fa-solid fa-key"></i></button>
                                        @unless ($user->is(auth()->user()))
                                            <button type="button" class="row-btn {{ $user->is_active ? 'danger' : '' }}" title="{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                                wire:click="toggleActive({{ $user->id }})"
                                                wire:confirm="{{ $user->is_active ? 'Nonaktifkan akun '.$user->name.'? Pengguna akan langsung keluar dari sistem.' : 'Aktifkan kembali akun '.$user->name.'?' }}">
                                                <i class="fa-solid {{ $user->is_active ? 'fa-user-slash' : 'fa-user-check' }}"></i>
                                            </button>
                                        @endunless
                                    </div>
                                @else
                                    <div style="text-align:right;font-size:11.5px;color:var(--muted)" title="Hanya Super Admin yang dapat mengelola akun ini"><i class="fa-solid fa-lock"></i></div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-users"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Tidak ada pengguna yang cocok</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $users->links('partials.pagination') }}
    </div>

    <!-- ── Form pengguna ── -->
    <x-form-modal model="showForm" icon="fa-user-pen" max-width="640px"
        :title="$form->user ? 'Ubah Pengguna' : 'Tambah Pengguna'"
        :subtitle="$form->user ? $form->user->email : 'Akun baru langsung aktif dan terverifikasi.'">
        <form wire:submit="save" style="display:contents">
            <div class="modal-body">
                <div>
                    <x-input-label for="user-name" value="Nama Lengkap (beserta gelar)" />
                    <x-text-input wire:model="form.name" id="user-name" />
                    <x-input-error :messages="$errors->get('form.name')" />
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="user-email" value="Email" />
                        <x-text-input wire:model="form.email" id="user-email" type="email" />
                        <x-input-error :messages="$errors->get('form.email')" />
                    </div>
                    <div>
                        <x-input-label for="user-nidn" value="NIDN / NIDK (opsional)" />
                        <x-text-input wire:model="form.nidn" id="user-nidn" inputmode="numeric" />
                        <x-input-error :messages="$errors->get('form.nidn')" />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="user-phone" value="No. HP / WhatsApp (opsional)" />
                        <x-text-input wire:model="form.phone" id="user-phone" type="tel" />
                        <x-input-error :messages="$errors->get('form.phone')" />
                    </div>
                    @unless ($form->user)
                        <div>
                            <x-input-label for="user-password" value="Kata Sandi Awal (opsional)" />
                            <x-text-input wire:model="form.password" id="user-password" type="text" placeholder="Kosongkan = dibuat otomatis" autocomplete="off" />
                            <x-input-error :messages="$errors->get('form.password')" />
                        </div>
                    @endunless
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="user-program" value="Program Studi" />
                        <select id="user-program" wire:model.live="form.study_program_id" class="f-input" style="width:100%">
                            <option value="">— Tidak ada —</option>
                            @foreach ($faculties as $facultyOption)
                                <optgroup label="{{ $facultyOption->name }}">
                                    @foreach ($facultyOption->studyPrograms as $programOption)
                                        <option value="{{ $programOption->id }}">{{ $programOption->fullName() }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('form.study_program_id')" />
                    </div>
                    <div>
                        <x-input-label for="user-faculty" value="Fakultas" />
                        <select id="user-faculty" wire:model="form.faculty_id" class="f-input" style="width:100%" @disabled($form->study_program_id !== '')>
                            <option value="">— Tidak ada —</option>
                            @foreach ($faculties as $facultyOption)
                                <option value="{{ $facultyOption->id }}">{{ $facultyOption->name }}</option>
                            @endforeach
                        </select>
                        <div class="f-hint">{{ $form->study_program_id !== '' ? 'Mengikuti program studi.' : 'Untuk auditor/pimpinan fakultas: data dibatasi ke fakultas ini.' }}</div>
                        <x-input-error :messages="$errors->get('form.faculty_id')" />
                    </div>
                </div>

                <div>
                    <x-input-label value="Role" />
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($roles as $roleItem)
                            @php $isAssignable = in_array($roleItem->name, $assignable, true); @endphp
                            <label class="scheme-option {{ $isAssignable ? '' : 'is-inactive' }}" style="align-items:flex-start;{{ $isAssignable ? '' : 'cursor:not-allowed' }}"
                                @unless ($isAssignable) title="Hanya Super Admin yang dapat mengubah role ini" @endunless>
                                <input type="checkbox" class="f-check" style="margin-top:2px" value="{{ $roleItem->name }}" wire:model="form.roles" @disabled(! $isAssignable)>
                                <span class="min-w-0">
                                    <span style="display:block;font-size:13px;font-weight:600">{{ $roleItem->label }}</span>
                                    <span style="display:block;font-size:11.5px;color:var(--muted)">{{ $roleItem->description }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('form.roles')" />
                    <x-input-error :messages="collect($errors->get('form.roles.*'))->flatten()->unique()->all()" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showForm', false)">Batal</button>
                <x-primary-button wire:loading.attr="disabled" wire:target="save"><i class="fa-solid fa-check"></i>Simpan</x-primary-button>
            </div>
        </form>
    </x-form-modal>

    <!-- ── Kata sandi sementara ── -->
    <x-form-modal model="showPassword" icon="fa-key" title="Kata Sandi Sementara" max-width="460px">
        <div class="modal-body">
            <p style="font-size:13px;color:var(--sub)">Sampaikan kata sandi ini kepada <strong style="color:var(--text)">{{ $issuedFor }}</strong>. Kata sandi hanya ditampilkan sekali; minta pengguna menggantinya setelah login melalui menu Profil.</p>
            <div x-data="{ copied: false }" style="display:flex;gap:8px;align-items:center">
                <code class="f-input" style="font-size:16px;font-weight:700;letter-spacing:1px;text-align:center;user-select:all">{{ $issuedPassword }}</code>
                <button type="button" class="btn btn-secondary" style="flex-shrink:0"
                    @click="navigator.clipboard.writeText(@js($issuedPassword)); copied = true; setTimeout(() => copied = false, 1500)">
                    <i class="fa-solid" :class="copied ? 'fa-check' : 'fa-copy'"></i><span x-text="copied ? 'Tersalin' : 'Salin'"></span>
                </button>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-primary" wire:click="closePassword">Selesai</button>
        </div>
    </x-form-modal>
</div>
