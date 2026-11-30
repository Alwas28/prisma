<?php

use App\Enums\TktAssessmentStage;
use App\Models\Proposal;
use App\Models\TktAssessment;
use App\Models\TktInstrument;
use App\Support\TktCalculator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public Proposal $proposal;

    /**
     * Tahap pengukuran: 'awal' (bersama proposal) atau 'akhir' (bersama laporan akhir).
     */
    #[Locked]
    public string $stage = 'awal';

    public ?TktAssessment $assessment = null;

    /**
     * Ketercapaian per indikator: [indicator_id => persen].
     *
     * @var array<int|string, string>
     */
    public array $answers = [];

    public string $target = '';

    /**
     * @var array<int|string, mixed>
     */
    public array $evidenceUploads = [];

    public bool $showChangeInstrument = false;

    public function mount(): void
    {
        abort_unless(TktAssessmentStage::tryFrom($this->stage), 404);

        $this->assessment = $this->proposal->tktAssessments()->where('stage', $this->stageCase())->first();
        $this->target = (string) ($this->proposal->tkt_target ?? '');
        $this->loadAnswers();
    }

    protected function stageCase(): TktAssessmentStage
    {
        return TktAssessmentStage::from($this->stage);
    }

    protected function isInitial(): bool
    {
        return $this->stageCase() === TktAssessmentStage::Initial;
    }

    /**
     * Boleh memulai/mengganti instrumen pada tahap ini.
     */
    protected function canStart(): bool
    {
        return $this->isInitial()
            ? Auth::user()->can('update', $this->proposal)
            : Auth::user()->can('measureFinalTkt', $this->proposal);
    }

    protected function loadAnswers(): void
    {
        if (! $this->assessment) {
            return;
        }

        $saved = $this->assessment->responses()->pluck('achievement', 'tkt_indicator_id');
        $this->answers = $this->assessment->instrument->indicators
            ->mapWithKeys(fn ($indicator) => [$indicator->id => (string) ($saved[$indicator->id] ?? 0)])
            ->all();
    }

    public function start(int $instrumentId): void
    {
        abort_unless($this->canStart(), 403);

        $instrument = TktInstrument::where('is_active', true)->findOrFail($instrumentId);

        $this->assessment = DB::transaction(function () use ($instrument) {
            $this->deleteAssessment();

            $assessment = $this->proposal->tktAssessments()->create([
                'stage' => $this->stageCase(),
                'tkt_instrument_id' => $instrument->id,
            ]);

            // TKT akhir dimulai dari jawaban TKT awal bila instrumennya sama.
            $initial = $this->proposal->tktAssessments()->where('stage', TktAssessmentStage::Initial)->first();
            if (! $this->isInitial() && $initial?->tkt_instrument_id === $instrument->id) {
                foreach ($initial->responses as $response) {
                    $assessment->responses()->create($response->only(['tkt_indicator_id', 'achievement']));
                }
                $assessment->recalculate();
            }

            return $assessment;
        });

        $this->showChangeInstrument = false;
        $this->loadAnswers();
        $this->dispatch('proposal-saved');
    }

    /**
     * Hapus asesmen lama beserta berkas buktinya (saat mengganti instrumen).
     */
    protected function deleteAssessment(): void
    {
        $existing = $this->proposal->tktAssessments()->where('stage', $this->stageCase())->first();

        if ($existing) {
            Storage::disk('local')->delete($existing->evidences()->pluck('path')->all());
            $existing->delete();
        }
    }

    public function save(): void
    {
        $this->authorize('update', $this->assessment);

        $indicatorIds = $this->assessment->instrument->indicators->pluck('id');
        $rules = $this->isInitial() ? ['target' => ['required', 'integer', 'between:1,9']] : [];
        foreach ($indicatorIds as $id) {
            $rules["answers.{$id}"] = ['required', Rule::in(TktCalculator::ACHIEVEMENT_OPTIONS)];
        }
        $this->validate($rules, [], ['target' => 'target TKT']);

        $level = DB::transaction(function () use ($indicatorIds) {
            foreach ($indicatorIds as $id) {
                $this->assessment->responses()->updateOrCreate(
                    ['tkt_indicator_id' => $id],
                    ['achievement' => (int) $this->answers[$id]],
                );
            }

            return $this->assessment->recalculate();
        });

        if ($this->isInitial()) {
            if ((int) $this->target < $level) {
                $this->addError('target', "Target TKT tidak boleh lebih rendah dari hasil pengukuran (TKT {$level}).");
            }

            $this->proposal->update([
                'tkt_initial' => $level,
                'tkt_target' => (int) $this->target >= $level ? (int) $this->target : null,
            ]);
        }

        $this->dispatch('proposal-saved');
        $this->dispatch('tkt-saved');
        $this->dispatch('toast', type: 'success', message: "Pengukuran TKT tersimpan. Hasil hitung: TKT {$level}.");
    }

    public function updatedEvidenceUploads(mixed $file, string $indicatorId): void
    {
        $this->authorize('update', $this->assessment);

        $indicator = $this->assessment->instrument->indicators->firstWhere('id', (int) $indicatorId);
        abort_unless($indicator, 404);

        $this->validate(
            ["evidenceUploads.{$indicatorId}" => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']],
            [],
            ["evidenceUploads.{$indicatorId}" => 'bukti'],
        );

        $extension = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $path = $file->storeAs("tkt/{$this->assessment->id}", "{$indicator->id}-".Str::random(12).".{$extension}", 'local');

        $this->assessment->evidences()->create([
            'tkt_indicator_id' => $indicator->id,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        unset($this->evidenceUploads[$indicatorId]);
        $this->dispatch('proposal-saved');
        $this->dispatch('tkt-saved');
    }

    public function removeEvidence(int $evidenceId): void
    {
        $this->authorize('update', $this->assessment);

        $evidence = $this->assessment->evidences()->findOrFail($evidenceId);
        Storage::disk('local')->delete($evidence->path);
        $evidence->delete();

        $this->dispatch('proposal-saved');
        $this->dispatch('tkt-saved');
    }

    public function with(): array
    {
        $this->assessment?->load(['instrument.indicators', 'evidences', 'validator']);
        $instrument = $this->assessment?->instrument;

        $preview = $instrument
            ? TktCalculator::calculate($instrument, collect($this->answers)->map(fn ($value) => (int) $value)->all())
            : null;

        return [
            'instruments' => TktInstrument::where('is_active', true)->withCount('indicators')->orderBy('name')->get(),
            'instrument' => $instrument,
            'indicatorsByLevel' => $instrument?->indicators->groupBy('level') ?? collect(),
            'evidenceByIndicator' => $this->assessment?->evidences->groupBy('tkt_indicator_id') ?? collect(),
            'missingEvidence' => $this->assessment?->indicatorsMissingEvidence()->pluck('id') ?? collect(),
            'preview' => $preview,
            'canEdit' => $this->assessment
                ? Auth::user()->can('update', $this->assessment)
                : $this->canStart(),
            'canChangeInstrument' => $this->canStart(),
            'isInitial' => $this->isInitial(),
            'stageLabel' => $this->stageCase()->label(),
            'options' => TktCalculator::ACHIEVEMENT_OPTIONS,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @if (! $assessment)
        <!-- ── Pilih instrumen ── -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-gauge-high a-text"></i>Pengukuran {{ $stageLabel }}</div>
            </div>
            <div class="card-body flex flex-col gap-3">
                <p style="font-size:13px;color:var(--sub)">
                    Pilih instrumen sesuai bidang teknologi proposal (instrumen resmi pengukuran TKT per bidang). Anda akan mengisi ketercapaian setiap indikator dan mengunggah bukti;
                    sistem menghitung level {{ $stageLabel }} secara otomatis, lalu Validator TKT memvalidasinya.
                    @unless ($isInitial)
                        Bila memilih instrumen yang sama dengan TKT awal, jawaban TKT awal dipakai sebagai titik awal.
                    @endunless
                </p>
                @forelse ($instruments as $option)
                    <div class="scheme-option" style="justify-content:space-between">
                        <span class="min-w-0">
                            <span style="display:block;font-size:13.5px;font-weight:600">{{ $option->name }} <span class="badge badge-gray">v{{ $option->version }}</span></span>
                            <span style="display:block;font-size:12px;color:var(--muted)">{{ $option->field ?? 'Umum' }} · {{ $option->indicators_count }} indikator · ambang {{ $option->passing_threshold }}% · {{ $option->calculation_method->label() }}</span>
                        </span>
                        @if ($canEdit)
                            <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px" wire:click="start({{ $option->id }})">
                                <i class="fa-solid fa-play"></i>Gunakan
                            </button>
                        @endif
                    </div>
                @empty
                    <div class="alert alert-info"><i class="fa-solid fa-circle-info" style="margin-top:2px"></i><span>Belum ada instrumen TKT aktif. Hubungi Admin LPPM.</span></div>
                @endforelse
            </div>
        </div>
    @else
        <!-- ── Ringkasan hasil ── -->
        <div class="card card-body">
            <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between">
                <div class="min-w-0">
                    <div style="font-size:12px;color:var(--muted)">Instrumen</div>
                    <div style="font-size:14px;font-weight:700">{{ $instrument->name }} <span class="badge badge-gray">v{{ $instrument->version }}</span></div>
                    <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">
                        <span class="badge {{ $assessment->status->badge() }}">{{ $assessment->status->label() }}</span>
                        @if ($assessment->validated_level !== null)
                            <span class="badge badge-green">Tervalidasi: TKT {{ $assessment->validated_level }}</span>
                        @endif
                    </div>
                </div>
                <div style="display:flex;gap:18px;text-align:center">
                    <div>
                        <div style="font-size:11px;color:var(--muted)">Hasil hitung (tersimpan)</div>
                        <div style="font-size:30px;font-weight:700" class="a-text">{{ $assessment->calculated_level ?? '—' }}</div>
                    </div>
                    <div>
                        <div style="font-size:11px;color:var(--muted)">Pratinjau isian</div>
                        <div style="font-size:30px;font-weight:700;color:var(--sub)">{{ $preview['level'] }}</div>
                    </div>
                </div>
            </div>
            <div class="f-hint" style="margin-top:10px">
                <i class="fa-solid fa-calculator"></i> Metode: <strong>{{ $instrument->calculation_method->label() }}</strong> —
                {{ $instrument->calculation_method->description() }} Ambang lolos per level {{ $instrument->passing_threshold }}%.
            </div>
            @if ($assessment->validator_notes)
                <div class="alert" style="margin-top:12px;background:rgba(245,158,11,.08);border-color:rgba(245,158,11,.35);color:var(--sub)">
                    <i class="fa-solid fa-comment-dots" style="margin-top:2px;color:#d97706"></i>
                    <span><strong style="color:var(--text)">Catatan validator:</strong> <span style="white-space:pre-line">{{ $assessment->validator_notes }}</span></span>
                </div>
            @endif
            @if ($canChangeInstrument && $instruments->count() > 1)
                <button type="button" class="link" style="font-size:12px;background:none;border:none;cursor:pointer;margin-top:10px;align-self:flex-start"
                    wire:click="$set('showChangeInstrument', true)">Ganti instrumen</button>
            @endif
        </div>

        <!-- ── Indikator per level ── -->
        <form wire:submit="save" class="flex flex-col gap-4">
            @foreach (TktInstrument::LEVELS as $levelNumber)
                @php
                    $indicators = $indicatorsByLevel->get($levelNumber, collect());
                    $percentage = $preview['percentages'][$levelNumber] ?? null;
                    $achieved = $preview['passed'][$levelNumber];
                @endphp
                @continue($indicators->isEmpty())
                <div class="card" wire:key="tkt-level-{{ $levelNumber }}">
                    <div class="card-header" style="padding:12px 16px">
                        <div style="display:flex;align-items:center;gap:10px">
                            <span class="badge {{ $achieved ? 'badge-green' : 'badge-gray' }}" style="min-width:58px;justify-content:center">TKT {{ $levelNumber }}</span>
                            <span style="font-size:12px;color:var(--muted)">Ketercapaian {{ $percentage ?? 0 }}% (ambang {{ $instrument->passing_threshold }}%)</span>
                        </div>
                        @if ($achieved)
                            <i class="fa-solid fa-circle-check" style="color:#10b981"></i>
                        @endif
                    </div>
                    @foreach ($indicators as $indicator)
                        @php $evidences = $evidenceByIndicator->get($indicator->id, collect()); @endphp
                        <div class="indicator-row" style="flex-wrap:wrap" wire:key="tkt-indicator-{{ $indicator->id }}">
                            <span class="indicator-number">{{ $levelNumber }}.{{ $loop->iteration }}</span>
                            <div class="min-w-0" style="flex:1;min-width:220px">
                                <div style="font-size:13px">{{ $indicator->statement }}</div>
                                @if ($indicator->requires_evidence)
                                    <div style="font-size:11px;margin-top:2px;color:{{ $missingEvidence->contains($indicator->id) ? '#d97706' : 'var(--muted)' }}">
                                        <i class="fa-solid fa-paperclip"></i> Wajib bukti bila level ini diklaim tercapai
                                    </div>
                                @endif
                                @foreach ($evidences as $evidence)
                                    <div style="display:flex;align-items:center;gap:6px;margin-top:4px;font-size:12px">
                                        <a href="{{ route('tkt.evidences.download', [$assessment, $evidence]) }}" class="link truncate" style="font-weight:500">
                                            <i class="fa-solid fa-file"></i> {{ $evidence->original_name }}
                                        </a>
                                        @if ($canEdit)
                                            <button type="button" class="row-btn danger" style="width:22px;height:22px;font-size:10px" title="Hapus bukti"
                                                wire:click="removeEvidence({{ $evidence->id }})"><i class="fa-solid fa-xmark"></i></button>
                                        @endif
                                    </div>
                                @endforeach
                                <x-input-error :messages="$errors->get('evidenceUploads.'.$indicator->id)" />
                            </div>
                            <div style="display:flex;align-items:center;gap:6px">
                                @if ($canEdit)
                                    <label class="row-btn" title="Unggah bukti (PDF/JPG/PNG, maks. 5 MB)" style="cursor:pointer">
                                        <i class="fa-solid fa-upload" wire:loading.remove wire:target="evidenceUploads.{{ $indicator->id }}"></i>
                                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="evidenceUploads.{{ $indicator->id }}"></i>
                                        <input type="file" class="sr-only" accept=".pdf,.jpg,.jpeg,.png" wire:model="evidenceUploads.{{ $indicator->id }}">
                                    </label>
                                @endif
                                <select class="f-input" style="width:92px;padding:6px 8px;font-size:12.5px" wire:model.live="answers.{{ $indicator->id }}" @disabled(! $canEdit)
                                    aria-label="Ketercapaian indikator {{ $levelNumber }}.{{ $loop->iteration }}">
                                    @foreach ($options as $option)
                                        <option value="{{ $option }}">{{ $option }}%</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach

            <div class="card card-body" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;justify-content:space-between;position:sticky;bottom:12px;box-shadow:0 8px 24px rgba(15,23,42,.12)">
                @if ($isInitial)
                    <div>
                        <x-input-label for="tkt-target" value="Target TKT di akhir kegiatan" />
                        <select wire:model="target" id="tkt-target" class="f-input" style="width:140px" @disabled(! $canEdit)>
                            <option value="">— Pilih —</option>
                            @foreach (TktInstrument::LEVELS as $levelNumber)
                                <option value="{{ $levelNumber }}">TKT {{ $levelNumber }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('target')" />
                    </div>
                @else
                    <div style="font-size:12.5px;color:var(--sub)">Target TKT pada proposal: <strong style="color:var(--text)">TKT {{ $proposal->tkt_target ?? '—' }}</strong></div>
                @endif
                @if ($canEdit)
                    <x-primary-button wire:loading.attr="disabled" wire:target="save">
                        <i class="fa-solid fa-floppy-disk"></i>Simpan & Hitung TKT
                    </x-primary-button>
                @endif
            </div>
        </form>

        <x-form-modal model="showChangeInstrument" icon="fa-gauge-high" title="Ganti Instrumen TKT" max-width="520px"
            subtitle="Jawaban dan bukti pada instrumen saat ini akan dihapus.">
            <div class="modal-body">
                @foreach ($instruments as $option)
                    <div class="scheme-option" style="justify-content:space-between">
                        <span>
                            <span style="display:block;font-size:13px;font-weight:600">{{ $option->name }} v{{ $option->version }}</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted)">{{ $option->field ?? 'Umum' }}</span>
                        </span>
                        @if ($option->id === $instrument->id)
                            <span class="badge badge-accent">Dipakai</span>
                        @else
                            <button type="button" class="btn btn-secondary" style="padding:5px 10px;font-size:12px" wire:click="start({{ $option->id }})"
                                wire:confirm="Ganti instrumen? Jawaban dan bukti saat ini akan dihapus.">Pilih</button>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-form-modal>
    @endif
</div>
