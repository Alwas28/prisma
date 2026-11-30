<?php

use App\Enums\TktCalculationMethod;
use App\Models\TktInstrument;
use App\Support\Audit;
use App\Support\TktCalculator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Kelola Instrumen TKT', 'subtitle' => 'Instrumen TKT'])] #[Title('Kelola Instrumen TKT')] class extends Component
{
    public TktInstrument $instrument;

    public string $name = '';

    public string $field = '';

    public string $passing_threshold = '80';

    public string $calculation_method = 'berurutan';

    public string $description = '';

    public bool $showIndicator = false;

    public ?int $editingIndicatorId = null;

    public string $level = '1';

    public string $statement = '';

    public string $weight = '1';

    public bool $requires_evidence = false;

    /**
     * Simulasi ketercapaian: [indicator_id => persen].
     *
     * @var array<int|string, string>
     */
    public array $simulation = [];

    public function mount(): void
    {
        $this->authorize('manage-grant-program');

        $this->name = $this->instrument->name;
        $this->field = $this->instrument->field ?? '';
        $this->description = $this->instrument->description ?? '';
        $this->passing_threshold = (string) $this->instrument->passing_threshold;
        $this->calculation_method = $this->instrument->calculation_method->value;
    }

    protected function ensureEditable(): void
    {
        $this->authorize('manage-grant-program');
        abort_if($this->instrument->isLocked(), 403, 'Instrumen sudah dipakai asesmen. Buat versi baru.');
    }

    public function saveDetails(): void
    {
        $this->ensureEditable();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'field' => ['nullable', 'string', 'max:255'],
            'passing_threshold' => ['required', 'integer', 'between:50,100'],
            'calculation_method' => ['required', Rule::enum(TktCalculationMethod::class)],
            'description' => ['nullable', 'string', 'max:5000'],
        ], [], ['name' => 'nama', 'field' => 'bidang', 'passing_threshold' => 'ambang batas', 'calculation_method' => 'metode perhitungan']);

        $this->instrument->update([
            ...$validated,
            'field' => $validated['field'] ?: null,
            'description' => $validated['description'] ?: null,
        ]);

        Audit::log('tkt.instrument_updated', $this->instrument, "Mengubah detail instrumen {$this->instrument->code} v{$this->instrument->version}", ['metode' => $this->instrument->calculation_method->label(), 'ambang' => $this->instrument->passing_threshold]);
        $this->dispatch('toast', type: 'success', message: 'Detail instrumen tersimpan.');
    }

    public function addIndicator(int $level): void
    {
        $this->reset('editingIndicatorId', 'statement', 'requires_evidence');
        $this->level = (string) $level;
        $this->weight = '1';
        $this->resetValidation();
        $this->showIndicator = true;
    }

    public function editIndicator(int $indicatorId): void
    {
        $indicator = $this->instrument->indicators()->findOrFail($indicatorId);

        $this->editingIndicatorId = $indicator->id;
        $this->level = (string) $indicator->level;
        $this->statement = $indicator->statement;
        $this->weight = rtrim(rtrim((string) $indicator->weight, '0'), '.');
        $this->requires_evidence = $indicator->requires_evidence;
        $this->resetValidation();
        $this->showIndicator = true;
    }

    public function saveIndicator(): void
    {
        $this->ensureEditable();

        $validated = $this->validate([
            'level' => ['required', 'integer', 'between:1,9'],
            'statement' => ['required', 'string', 'max:1000'],
            'weight' => ['required', 'numeric', 'gt:0', 'max:100'],
            'requires_evidence' => ['boolean'],
        ], [], ['statement' => 'pernyataan indikator', 'weight' => 'bobot']);

        if ($this->editingIndicatorId) {
            $this->instrument->indicators()->findOrFail($this->editingIndicatorId)->update($validated);
        } else {
            $validated['position'] = (int) $this->instrument->indicators()->where('level', $validated['level'])->max('position') + 1;
            $this->instrument->indicators()->create($validated);
        }

        $this->showIndicator = false;
        Audit::log('tkt.instrument_updated', $this->instrument, "Menyimpan indikator TKT {$validated['level']} pada {$this->instrument->code} v{$this->instrument->version}");
        $this->dispatch('toast', type: 'success', message: 'Indikator tersimpan.');
    }

    public function deleteIndicator(int $indicatorId): void
    {
        $this->ensureEditable();

        $this->instrument->indicators()->whereKey($indicatorId)->delete();
        Audit::log('tkt.instrument_updated', $this->instrument, "Menghapus indikator pada {$this->instrument->code} v{$this->instrument->version}", ['indikator_id' => $indicatorId]);
        unset($this->simulation[$indicatorId]);
    }

    public function fillSimulation(int $value): void
    {
        foreach ($this->instrument->indicators as $indicator) {
            $this->simulation[$indicator->id] = (string) $value;
        }
    }

    public function with(): array
    {
        $this->instrument->load('indicators');
        $result = TktCalculator::calculate(
            $this->instrument,
            collect($this->simulation)->map(fn ($value) => (int) $value)->all(),
        );

        return [
            'indicatorsByLevel' => $this->instrument->indicators->groupBy('level'),
            'locked' => $this->instrument->isLocked(),
            'result' => $result,
            'options' => TktCalculator::ACHIEVEMENT_OPTIONS,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center">
            <div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $instrument->code }}</code>
                    <span class="badge badge-gray">v{{ $instrument->version }}</span>
                    @if ($instrument->is_active)
                        <span class="badge badge-green">Aktif</span>
                    @else
                        <span class="badge badge-gray">Nonaktif</span>
                    @endif
                    @if ($locked)
                        <span class="badge badge-amber"><i class="fa-solid fa-lock" style="font-size:9px"></i>Terkunci — sudah dipakai asesmen</span>
                    @endif
                </div>
                <div style="font-size:17px;font-weight:700;margin-top:6px">{{ $instrument->name }}</div>
            </div>
            <a href="{{ route('admin.tkt') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                <i class="fa-solid fa-arrow-left"></i>Daftar Instrumen
            </a>
        </div>
    </div>

    <div class="verify-layout animate-fadeUp d1">
        <!-- ── Indikator per level ── -->
        <div class="flex flex-col gap-4">
            @foreach (TktInstrument::LEVELS as $levelNumber)
                @php $indicators = $indicatorsByLevel->get($levelNumber, collect()); @endphp
                <div class="card" wire:key="level-{{ $levelNumber }}">
                    <div class="card-header" style="padding:12px 16px">
                        <div style="display:flex;align-items:center;gap:10px">
                            <span class="badge badge-accent" style="min-width:58px;justify-content:center">TKT {{ $levelNumber }}</span>
                            <span style="font-size:12px;color:var(--muted)">{{ $indicators->count() }} indikator</span>
                        </div>
                        @unless ($locked)
                            <button type="button" class="link" style="font-size:12.5px;background:none;border:none;cursor:pointer" wire:click="addIndicator({{ $levelNumber }})">
                                <i class="fa-solid fa-plus" style="font-size:10px"></i> Indikator
                            </button>
                        @endunless
                    </div>
                    @forelse ($indicators as $indicator)
                        <div class="indicator-row" wire:key="indicator-{{ $indicator->id }}">
                            <span class="indicator-number">{{ $levelNumber }}.{{ $loop->iteration }}</span>
                            <div class="min-w-0" style="flex:1">
                                <div style="font-size:13px">{{ $indicator->statement }}</div>
                                <div style="font-size:11px;color:var(--muted);margin-top:2px">
                                    Bobot {{ rtrim(rtrim((string) $indicator->weight, '0'), '.') }}
                                    @if ($indicator->requires_evidence) · <i class="fa-solid fa-paperclip"></i> wajib bukti @endif
                                </div>
                            </div>
                            <select class="f-input" style="width:86px;padding:5px 8px;font-size:12px" wire:model.live="simulation.{{ $indicator->id }}" title="Simulasi ketercapaian">
                                @foreach ($options as $option)
                                    <option value="{{ $option }}">{{ $option }}%</option>
                                @endforeach
                            </select>
                            @unless ($locked)
                                <div class="row-actions">
                                    <button type="button" class="row-btn" title="Ubah" wire:click="editIndicator({{ $indicator->id }})"><i class="fa-solid fa-pen"></i></button>
                                    <button type="button" class="row-btn danger" title="Hapus" wire:click="deleteIndicator({{ $indicator->id }})"
                                        wire:confirm="Hapus indikator ini?"><i class="fa-solid fa-trash"></i></button>
                                </div>
                            @endunless
                        </div>
                    @empty
                        <div style="padding:12px 16px;font-size:12.5px;color:var(--muted)">Belum ada indikator pada level ini.</div>
                    @endforelse
                </div>
            @endforeach
        </div>

        <div class="flex flex-col gap-5" style="position:sticky;top:90px">
            <!-- ── Simulasi ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-calculator a-text"></i>Simulasi Perhitungan</div>
                </div>
                <div class="card-body">
                    <div style="text-align:center;padding:6px 0 14px">
                        <div style="font-size:12px;color:var(--muted)">Level TKT hasil hitung</div>
                        <div style="font-size:44px;font-weight:700;letter-spacing:-1px;line-height:1.1" class="a-text">{{ $result['level'] }}</div>
                        <div style="font-size:11.5px;color:var(--muted)">Ambang ketercapaian per level: {{ $instrument->passing_threshold }}%</div>
                    </div>
                    <div class="flex flex-col gap-2">
                        @foreach ($result['percentages'] as $levelNumber => $percentage)
                            <div style="display:flex;align-items:center;gap:10px;font-size:12px">
                                <span style="width:46px;font-weight:600">TKT {{ $levelNumber }}</span>
                                <div class="prog-bar" style="flex:1;margin-top:0">
                                    <div class="prog-fill" style="width:{{ $percentage ?? 0 }}%;{{ $result['passed'][$levelNumber] ? '' : 'background:var(--muted)' }}"></div>
                                </div>
                                <span style="width:42px;text-align:right;color:var(--muted)">{{ $percentage === null ? '—' : $percentage.'%' }}</span>
                            </div>
                        @endforeach
                    </div>
                    <div style="display:flex;gap:6px;margin-top:14px;flex-wrap:wrap">
                        <button type="button" class="btn btn-secondary" style="padding:5px 10px;font-size:12px" wire:click="fillSimulation(0)">Semua 0%</button>
                        <button type="button" class="btn btn-secondary" style="padding:5px 10px;font-size:12px" wire:click="fillSimulation(100)">Semua 100%</button>
                    </div>
                    <div class="f-hint">
                        Level lolos bila rata-rata indikatornya ≥ ambang. Penentuan level akhir:
                        <strong>{{ $instrument->calculation_method->label() }}</strong> — {{ $instrument->calculation_method->description() }}
                        Hasil hitung bersifat awal; penetapan akhir oleh Validator TKT.
                    </div>
                </div>
            </div>

            <!-- ── Detail instrumen ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-sliders a-text"></i>Detail Instrumen</div>
                </div>
                <form wire:submit="saveDetails" class="card-body flex flex-col gap-3">
                    <fieldset @disabled($locked) class="flex flex-col gap-3">
                        <div>
                            <x-input-label for="instrument-name" value="Nama" />
                            <x-text-input wire:model="name" id="instrument-name" />
                            <x-input-error :messages="$errors->get('name')" />
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="col-span-2">
                                <x-input-label for="instrument-field" value="Bidang" />
                                <x-text-input wire:model="field" id="instrument-field" />
                            </div>
                            <div>
                                <x-input-label for="instrument-threshold" value="Ambang (%)" />
                                <x-text-input wire:model="passing_threshold" id="instrument-threshold" type="number" min="50" max="100" />
                            </div>
                        </div>
                        <x-input-error :messages="$errors->get('passing_threshold')" />
                        <div>
                            <x-input-label for="instrument-method" value="Metode Penentuan Level" />
                            <select wire:model="calculation_method" id="instrument-method" class="f-input">
                                @foreach (TktCalculationMethod::cases() as $methodCase)
                                    <option value="{{ $methodCase->value }}">{{ $methodCase->label() }}</option>
                                @endforeach
                            </select>
                            <div class="f-hint">{{ $instrument->calculation_method->description() }}</div>
                            <x-input-error :messages="$errors->get('calculation_method')" />
                        </div>
                        <div>
                            <x-input-label for="instrument-description" value="Keterangan" />
                            <textarea wire:model="description" id="instrument-description" rows="5" class="f-input" style="resize:vertical"></textarea>
                        </div>
                        @if ($instrument->source_file)
                            <div class="f-hint" style="margin-top:0"><i class="fa-solid fa-file-excel"></i> Sumber: {{ $instrument->source_file }}</div>
                        @endif
                        @unless ($locked)
                            <x-primary-button style="align-self:flex-end"><i class="fa-solid fa-floppy-disk"></i>Simpan</x-primary-button>
                        @endunless
                    </fieldset>
                </form>
            </div>
        </div>
    </div>

    <x-form-modal model="showIndicator" icon="fa-list-check" max-width="520px"
        :title="$editingIndicatorId ? 'Ubah Indikator' : 'Tambah Indikator'">
        <form wire:submit="saveIndicator" style="display:contents">
            <div class="modal-body">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="indicator-level" value="Level TKT" />
                        <select wire:model="level" id="indicator-level" class="f-input">
                            @foreach (TktInstrument::LEVELS as $levelNumber)
                                <option value="{{ $levelNumber }}">TKT {{ $levelNumber }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="indicator-weight" value="Bobot" />
                        <x-text-input wire:model="weight" id="indicator-weight" type="number" min="0.01" step="0.01" />
                        <x-input-error :messages="$errors->get('weight')" />
                    </div>
                </div>
                <div>
                    <x-input-label for="indicator-statement" value="Pernyataan Indikator" />
                    <textarea wire:model="statement" id="indicator-statement" rows="3" class="f-input" style="resize:vertical"></textarea>
                    <x-input-error :messages="$errors->get('statement')" />
                </div>
                <label class="switch">
                    <span>
                        <span style="display:block;font-size:13px;font-weight:600">Wajib Bukti</span>
                        <span style="display:block;font-size:11.5px;color:var(--muted)">Pengusul harus mengunggah bukti untuk indikator ini</span>
                    </span>
                    <input type="checkbox" wire:model="requires_evidence">
                    <span class="switch-track"></span>
                </label>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showIndicator', false)">Batal</button>
                <x-primary-button><i class="fa-solid fa-check"></i>Simpan</x-primary-button>
            </div>
        </form>
    </x-form-modal>
</div>
