<?php

use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Volt\Component;

new class extends Component
{
    public Proposal $proposal;

    public string $search = '';

    public ?int $selectedUserId = null;

    public string $contribution = '';

    public function selectUser(int $userId): void
    {
        $this->selectedUserId = $userId;
        $this->search = '';
    }

    public function addMember(): void
    {
        $this->authorize('update', $this->proposal);

        $this->validate([
            'selectedUserId' => ['required', 'integer'],
            'contribution' => ['required', 'string', 'max:1000'],
        ], [
            'selectedUserId.required' => 'Pilih dosen terlebih dahulu.',
        ], ['contribution' => 'tugas/kontribusi']);

        $candidate = $this->candidateQuery()->find($this->selectedUserId);

        if (! $candidate) {
            $this->addError('selectedUserId', 'Dosen tidak valid atau sudah menjadi anggota.');

            return;
        }

        if ($this->proposal->members()->count() >= $this->proposal->scheme->max_members) {
            $this->addError('selectedUserId', "Skema ini membatasi maksimal {$this->proposal->scheme->max_members} anggota.");

            return;
        }

        $member = $this->proposal->members()->create([
            'user_id' => $candidate->id,
            'contribution' => $this->contribution,
        ]);
        Notifier::memberInvited($member);

        $this->reset('selectedUserId', 'contribution', 'search');
        $this->dispatch('proposal-saved');
        $this->dispatch('toast', type: 'success', message: "Undangan dikirim ke {$candidate->name}.");
    }

    public function removeMember(int $memberId): void
    {
        $this->authorize('update', $this->proposal);

        $this->proposal->members()->whereKey($memberId)->delete();

        $this->dispatch('proposal-saved');
        $this->dispatch('toast', type: 'success', message: 'Anggota dihapus dari tim.');
    }

    /**
     * Dosen aktif yang dapat diundang: bukan ketua dan belum menjadi anggota.
     */
    protected function candidateQuery(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereKeyNot($this->proposal->leader_id)
            ->whereHas('roles', fn ($query) => $query->where('name', Role::DOSEN))
            ->whereNotIn('id', $this->proposal->members()->select('user_id'));
    }

    public function with(): array
    {
        $term = trim($this->search);

        return [
            'members' => $this->proposal->members()->with('user')->get(),
            'leader' => $this->proposal->leader,
            'results' => mb_strlen($term) >= 2
                ? $this->candidateQuery()
                    ->where(fn ($query) => $query->where('name', 'like', "%{$term}%")->orWhere('nidn', 'like', "%{$term}%"))
                    ->limit(6)
                    ->get()
                : collect(),
            'selected' => $this->selectedUserId ? User::find($this->selectedUserId) : null,
        ];
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-users a-text"></i>Tim Pengusul</div>
        <span class="badge badge-gray">{{ $members->count() }} / {{ $proposal->scheme->max_members }} anggota</span>
    </div>

    <div style="padding:8px 0">
        <div class="member-row">
            <x-user-avatar :user="$leader" class="a-grad member-avatar" />
            <div class="min-w-0" style="flex:1">
                <div style="font-size:13.5px;font-weight:600">{{ $leader->name }}</div>
                <div style="font-size:12px;color:var(--muted)">NIDN {{ $leader->nidn ?? '—' }} · {{ $leader->email }}</div>
            </div>
            <span class="badge badge-accent">Ketua</span>
        </div>

        @foreach ($members as $member)
            <div class="member-row" wire:key="member-{{ $member->id }}">
                <x-user-avatar :user="$member->user" class="a-bg-lt a-text member-avatar" />
                <div class="min-w-0" style="flex:1">
                    <div style="font-size:13.5px;font-weight:600">{{ $member->user->name }}</div>
                    <div style="font-size:12px;color:var(--muted)">NIDN {{ $member->user->nidn ?? '—' }}</div>
                    <div style="font-size:12px;color:var(--sub);margin-top:2px">{{ $member->contribution }}</div>
                </div>
                <span class="badge {{ $member->status->badge() }}">{{ $member->status->label() }}</span>
                <button type="button" class="row-btn danger" title="Hapus anggota" wire:click="removeMember({{ $member->id }})"
                    wire:confirm="Hapus {{ $member->user->name }} dari tim?">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        @endforeach
    </div>

    @if ($members->count() < $proposal->scheme->max_members)
        <form wire:submit="addMember" class="card-body flex flex-col gap-3" style="border-top:1px solid var(--border)">
            <div style="font-size:13px;font-weight:600">Undang Anggota</div>

            @if ($selected)
                <div class="member-row" style="padding:10px 12px;border:1px solid var(--ac);border-radius:12px;background:var(--ac-lt2)">
                    <x-user-avatar :user="$selected" class="a-bg-lt a-text member-avatar" />
                    <div class="min-w-0" style="flex:1">
                        <div style="font-size:13px;font-weight:600">{{ $selected->name }}</div>
                        <div style="font-size:12px;color:var(--muted)">NIDN {{ $selected->nidn ?? '—' }}</div>
                    </div>
                    <button type="button" class="row-btn" title="Ganti" wire:click="$set('selectedUserId', null)"><i class="fa-solid fa-xmark"></i></button>
                </div>
            @else
                <div class="relative">
                    <div class="f-input-icon">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="search" class="f-input" placeholder="Cari nama atau NIDN dosen (min. 2 huruf)" wire:model.live.debounce.300ms="search">
                    </div>
                    @if ($results->isNotEmpty())
                        <div class="search-results">
                            @foreach ($results as $user)
                                <button type="button" class="search-result" wire:click="selectUser({{ $user->id }})" wire:key="result-{{ $user->id }}">
                                    <span style="font-weight:600">{{ $user->name }}</span>
                                    <span style="color:var(--muted)">NIDN {{ $user->nidn ?? '—' }}</span>
                                </button>
                            @endforeach
                        </div>
                    @elseif (mb_strlen(trim($search)) >= 2)
                        <div class="f-hint">Tidak ada dosen yang cocok.</div>
                    @endif
                </div>
            @endif
            <x-input-error :messages="$errors->get('selectedUserId')" />

            <div>
                <x-input-label for="member-contribution" value="Tugas / Kontribusi" />
                <x-text-input wire:model="contribution" id="member-contribution" placeholder="Mis. Pengumpulan dan analisis data" />
                <x-input-error :messages="$errors->get('contribution')" />
            </div>

            <div class="f-hint" style="margin-top:0">
                Anggota yang diundang harus menyetujui undangan melalui menu <strong>Proposal Saya</strong> sebelum proposal dapat diajukan.
            </div>

            <div style="display:flex;justify-content:flex-end">
                <x-primary-button wire:loading.attr="disabled" wire:target="addMember">
                    <i class="fa-solid fa-user-plus"></i>Undang
                </x-primary-button>
            </div>
        </form>
    @endif
</div>
