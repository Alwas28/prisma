<?php

use App\Models\Role;
use App\Support\AccessControl;
use App\Support\Audit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Role & Permission (Super Admin): mengatur hak akses yang dapat dikonfigurasi per role,
 * serta menampilkan hak akses tetap yang melekat pada alur hibah.
 */
new #[Layout('layouts.app', ['header' => 'Role & Permission', 'subtitle' => 'Administrasi Sistem'])] #[Title('Role & Permission')] class extends Component
{
    /**
     * Kunci permission tanpa titik (mis. "reports_view") agar aman untuk wire:model.
     *
     * @var array<string, list<string>> permission → role
     */
    public array $matrix = [];

    public function mount(): void
    {
        $this->authorize('manage-settings');
        $this->loadMatrix(AccessControl::matrix());
    }

    public static function key(string $permission): string
    {
        return str_replace('.', '_', $permission);
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    protected function loadMatrix(array $matrix): void
    {
        $this->matrix = collect($matrix)->mapWithKeys(fn (array $roles, string $permission) => [self::key($permission) => $roles])->all();
    }

    public function save(): void
    {
        $this->authorize('manage-settings');

        $configurable = array_values(array_diff(array_keys(Role::definitions()), [Role::SUPER_ADMIN]));
        $matrix = collect(AccessControl::PERMISSIONS)
            ->mapWithKeys(fn (array $definition, string $permission) => [
                $permission => array_values(array_intersect($configurable, (array) ($this->matrix[self::key($permission)] ?? []))),
            ])
            ->all();

        $before = AccessControl::matrix();
        AccessControl::save($matrix);
        $this->loadMatrix(AccessControl::matrix());

        $changes = collect($matrix)
            ->map(fn (array $roles, string $permission) => array_filter([
                'diberikan' => array_values(array_diff($roles, $before[$permission] ?? [])),
                'dicabut' => array_values(array_diff($before[$permission] ?? [], $roles)),
            ]))
            ->filter()
            ->all();

        if ($changes !== []) {
            Audit::log('system.permissions_updated', null, 'Mengubah hak akses role', $changes);
        }

        $this->dispatch('toast', type: 'success', message: 'Hak akses role tersimpan.');
    }

    public function resetDefaults(): void
    {
        $this->loadMatrix(collect(AccessControl::PERMISSIONS)->map(fn (array $definition) => $definition['defaults'])->all());
    }

    public function with(): array
    {
        return [
            'roles' => Role::definitions(),
            'userCounts' => Role::withCount(['users' => fn ($query) => $query->where('is_active', true)])->pluck('users_count', 'name'),
            'permissions' => AccessControl::PERMISSIONS,
            'fixed' => AccessControl::FIXED,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-user-shield a-text"></i>Role</div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Keterangan</th>
                        <th style="text-align:right">Pengguna Aktif</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($roles as $roleName => $definition)
                        <tr wire:key="role-{{ $roleName }}">
                            <td class="td-main" style="white-space:nowrap">
                                {{ $definition['label'] }}
                                <div style="font-size:11px;color:var(--muted);font-weight:400"><code>{{ $roleName }}</code></div>
                            </td>
                            <td style="font-size:12.5px;min-width:280px">{{ $definition['description'] }}</td>
                            <td style="text-align:right">
                                <a href="{{ route('admin.users', ['role' => $roleName]) }}" wire:navigate class="link">{{ $userCounts[$roleName] ?? 0 }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form wire:submit="save" class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-sliders a-text"></i>Hak Akses yang Dapat Diatur</div>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                <button type="button" class="btn btn-secondary" style="padding:7px 12px;font-size:12.5px" wire:click="resetDefaults">
                    <i class="fa-solid fa-rotate-left"></i>Kembalikan Bawaan
                </button>
                <button type="submit" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:loading.attr="disabled" wire:target="save">
                    <i class="fa-solid fa-floppy-disk"></i>Simpan
                </button>
            </div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Hak Akses</th>
                        @foreach ($roles as $roleName => $definition)
                            <th style="text-align:center;font-size:11px;min-width:84px">{{ $definition['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permissions as $permission => $definition)
                        <tr wire:key="permission-{{ $permission }}">
                            <td class="td-main" style="min-width:240px">
                                {{ $definition['label'] }}
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $definition['description'] }}</div>
                            </td>
                            @foreach ($roles as $roleName => $roleDefinition)
                                <td style="text-align:center">
                                    @if ($roleName === Role::SUPER_ADMIN)
                                        <input type="checkbox" class="f-check" checked disabled title="Super Admin selalu memiliki hak akses ini">
                                    @else
                                        <input type="checkbox" class="f-check" value="{{ $roleName }}" wire:model="matrix.{{ str_replace('.', '_', $permission) }}"
                                            aria-label="{{ $definition['label'] }} untuk {{ $roleDefinition['label'] }}">
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div style="padding:10px 16px;font-size:11.5px;color:var(--muted);border-top:1px solid var(--border)">
            Perubahan berlaku segera: menu dan akses halaman pengguna menyesuaikan hak akses role yang dimilikinya.
        </div>
    </form>

    <div class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-lock a-text"></i>Hak Akses Tetap</div>
        </div>
        <div style="padding:12px 16px 0;font-size:12.5px;color:var(--sub)">
            Hak akses berikut melekat pada alur hibah dan penugasan (mis. reviewer hanya menilai proposal yang ditugaskan, pengusul hanya mengubah proposalnya sendiri), sehingga tidak dapat diubah di sini. Berikan role yang sesuai melalui menu Pengguna.
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Kewenangan</th>
                        @foreach ($roles as $roleName => $definition)
                            <th style="text-align:center;font-size:11px;min-width:84px">{{ $definition['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($fixed as $index => $capability)
                        <tr wire:key="fixed-{{ $index }}">
                            <td style="font-size:12.5px;min-width:240px">{{ $capability['label'] }}</td>
                            @foreach ($roles as $roleName => $definition)
                                <td style="text-align:center">
                                    @if (in_array($roleName, $capability['roles'], true))
                                        <i class="fa-solid fa-check" style="color:#059669" aria-label="Ya"></i>
                                    @else
                                        <span style="color:var(--muted)" aria-label="Tidak">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
