<?php

use App\Enums\ActivityType;
use App\Models\Proposal;
use Livewire\Volt\Component;

new class extends Component
{
    public Proposal $proposal;

    public string $title = '';

    public string $summary = '';

    public string $keywords = '';

    public string $field_of_study = '';

    public string $duration_months = '';

    public string $location = '';

    public string $partner = '';

    public function mount(): void
    {
        $this->fill([
            'title' => $this->proposal->title,
            'summary' => $this->proposal->summary ?? '',
            'keywords' => $this->proposal->keywords ?? '',
            'field_of_study' => $this->proposal->field_of_study ?? '',
            'duration_months' => (string) ($this->proposal->duration_months ?? ''),
            'location' => $this->proposal->location ?? '',
            'partner' => $this->proposal->partner ?? '',
        ]);
    }

    public function save(): void
    {
        $this->authorize('update', $this->proposal);

        $isCommunityService = $this->proposal->scheme->activity_type === ActivityType::CommunityService;

        $validated = $this->validate([
            'title' => ['required', 'string', 'min:10', 'max:500'],
            'summary' => ['required', 'string', 'max:3000'],
            'keywords' => ['required', 'string', 'max:255'],
            'field_of_study' => ['required', 'string', 'max:255'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:'.$this->proposal->scheme->duration_months],
            'location' => ['nullable', 'string', 'max:255'],
            'partner' => [$isCommunityService ? 'required' : 'nullable', 'string', 'max:255'],
        ], [], [
            'title' => 'judul',
            'summary' => 'ringkasan',
            'keywords' => 'kata kunci',
            'field_of_study' => 'bidang ilmu',
            'duration_months' => 'durasi',
            'location' => 'lokasi',
            'partner' => 'mitra',
        ]);

        $this->proposal->update([
            ...$validated,
            'location' => $validated['location'] ?: null,
            'partner' => $validated['partner'] ?: null,
        ]);

        $this->dispatch('proposal-saved');
        $this->dispatch('toast', type: 'success', message: 'Identitas proposal tersimpan.');
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-id-card a-text"></i>Identitas Proposal</div>
    </div>
    <form wire:submit="save" class="card-body flex flex-col gap-4">
        <div>
            <x-input-label for="identity-title" value="Judul" />
            <textarea wire:model="title" id="identity-title" rows="2" class="f-input" style="resize:vertical"></textarea>
            <x-input-error :messages="$errors->get('title')" />
        </div>

        <div>
            <x-input-label for="identity-summary" value="Ringkasan" />
            <textarea wire:model="summary" id="identity-summary" rows="5" class="f-input" style="resize:vertical"
                placeholder="Ringkasan latar belakang, tujuan, metode, dan luaran (maks. 3000 karakter)"></textarea>
            <x-input-error :messages="$errors->get('summary')" />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <x-input-label for="identity-keywords" value="Kata Kunci" />
                <x-text-input wire:model="keywords" id="identity-keywords" placeholder="Pisahkan dengan koma" />
                <x-input-error :messages="$errors->get('keywords')" />
            </div>
            <div>
                <x-input-label for="identity-field" value="Bidang Ilmu" />
                <x-text-input wire:model="field_of_study" id="identity-field" placeholder="Mis. Teknik Informatika" />
                <x-input-error :messages="$errors->get('field_of_study')" />
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <x-input-label for="identity-duration" value="Durasi (bulan)" />
                <x-text-input wire:model="duration_months" id="identity-duration" type="number" min="1" :max="$proposal->scheme->duration_months" />
                <div class="f-hint">Maks. {{ $proposal->scheme->duration_months }} bulan sesuai skema.</div>
                <x-input-error :messages="$errors->get('duration_months')" />
            </div>
            <div>
                <x-input-label for="identity-location" value="Lokasi Kegiatan" />
                <x-text-input wire:model="location" id="identity-location" placeholder="Opsional" />
                <x-input-error :messages="$errors->get('location')" />
            </div>
            <div>
                <x-input-label for="identity-partner" :value="$proposal->scheme->activity_type === ActivityType::CommunityService ? 'Mitra *' : 'Mitra (opsional)'" />
                <x-text-input wire:model="partner" id="identity-partner" placeholder="Nama mitra / desa" />
                <x-input-error :messages="$errors->get('partner')" />
            </div>
        </div>

        <div style="display:flex;justify-content:flex-end">
            <x-primary-button wire:loading.attr="disabled" wire:target="save">
                <i class="fa-solid fa-floppy-disk"></i>Simpan
            </x-primary-button>
        </div>
    </form>
</div>
