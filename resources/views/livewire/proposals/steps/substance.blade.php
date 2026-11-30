<?php

use App\Enums\ProposalSection;
use App\Models\Proposal;
use Livewire\Volt\Component;

new class extends Component
{
    public Proposal $proposal;

    /**
     * @var array<string, string>
     */
    public array $contents = [];

    public function mount(): void
    {
        $saved = $this->proposal->sectionContents();

        foreach (ProposalSection::cases() as $section) {
            $this->contents[$section->value] = $saved[$section->value] ?? '';
        }
    }

    public function save(): void
    {
        $this->authorize('update', $this->proposal);

        $rules = [];
        foreach (ProposalSection::cases() as $section) {
            $rules["contents.{$section->value}"] = ['nullable', 'string', 'max:20000'];
        }
        $this->validate($rules);

        foreach (ProposalSection::cases() as $section) {
            $this->proposal->sections()->updateOrCreate(
                ['section_key' => $section->value],
                ['content' => trim($this->contents[$section->value] ?? '') ?: null],
            );
        }

        $this->dispatch('proposal-saved');
        $this->dispatch('toast', type: 'success', message: 'Substansi proposal tersimpan.');
    }

    public function with(): array
    {
        return ['sections' => ProposalSection::cases()];
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-align-left a-text"></i>Substansi Proposal</div>
        <span style="font-size:12px;color:var(--muted)">Bagian wajib minimal {{ ProposalSection::MIN_LENGTH }} karakter</span>
    </div>
    <form wire:submit="save" class="card-body flex flex-col gap-5">
        @foreach ($sections as $section)
            <div wire:key="section-{{ $section->value }}" x-data="{ length: $wire.contents['{{ $section->value }}']?.length ?? 0 }">
                <div style="display:flex;align-items:baseline;justify-content:space-between;gap:10px">
                    <x-input-label :for="'section-'.$section->value" :value="$section->label().($section->isRequired() ? ' *' : '')" />
                    <span style="font-size:11px" :style="{ color: length < {{ ProposalSection::MIN_LENGTH }} && {{ $section->isRequired() ? 'true' : 'false' }} ? '#d97706' : 'var(--muted)' }"
                        x-text="length + ' karakter'"></span>
                </div>
                <div class="f-hint" style="margin-top:-2px;margin-bottom:6px">{{ $section->hint() }}</div>
                <textarea wire:model="contents.{{ $section->value }}" id="section-{{ $section->value }}" rows="6" class="f-input"
                    style="resize:vertical;line-height:1.6" x-on:input="length = $event.target.value.length"></textarea>
                <x-input-error :messages="$errors->get('contents.'.$section->value)" />
            </div>
        @endforeach

        <div style="display:flex;justify-content:flex-end;position:sticky;bottom:12px">
            <x-primary-button wire:loading.attr="disabled" wire:target="save" style="box-shadow:0 8px 24px rgba(0,0,0,.15)">
                <i class="fa-solid fa-floppy-disk"></i>Simpan Substansi
            </x-primary-button>
        </div>
    </form>
</div>
