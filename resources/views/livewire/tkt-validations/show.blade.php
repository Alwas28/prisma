<?php

use App\Enums\GrantStage;
use App\Enums\TktAssessmentStatus;
use App\Models\TktAssessment;
use App\Models\TktInstrument;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\TktCalculator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Lembar Validasi TKT', 'subtitle' => 'Validasi TKT'])] #[Title('Lembar Validasi TKT')] class extends Component
{
    public TktAssessment $assessment;

    public string $decision = 'validate';

    public string $validated_level = '';

    public string $notes = '';

    public function mount(): void
    {
        $this->authorize('view', $this->assessment);
        $this->validated_level = (string) ($this->assessment->validated_level ?? $this->assessment->calculated_level ?? 0);
    }

    public function submit(): void
    {
        $this->authorize('validate', $this->assessment);

        $this->validate([
            'decision' => ['required', Rule::in(['validate', 'revise'])],
            'validated_level' => ['required', 'integer', 'between:0,9'],
            'notes' => [
                Rule::requiredIf($this->decision === 'revise' || (int) $this->validated_level !== (int) $this->assessment->calculated_level),
                'nullable', 'string', 'max:3000',
            ],
        ], [
            'notes.required' => 'Catatan wajib diisi bila meminta revisi atau menetapkan level berbeda dari hasil hitung.',
        ]);

        if ($this->decision === 'revise') {
            $this->assessment->forceFill([
                'status' => TktAssessmentStatus::NeedsRevision,
                'validator_notes' => $this->notes,
            ])->save();

            session()->flash('toast', ['type' => 'success', 'message' => 'Permintaan revisi TKT dikirim ke pengusul.']);
        } else {
            $this->assessment->forceFill([
                'status' => TktAssessmentStatus::Validated,
                'validated_level' => (int) $this->validated_level,
                'validator_notes' => $this->notes ?: null,
                'validated_at' => now(),
            ])->save();

            session()->flash('toast', ['type' => 'success', 'message' => "TKT divalidasi pada level {$this->validated_level}."]);
        }

        Audit::log($this->decision === 'revise' ? 'tkt.revision_requested' : 'tkt.validated', $this->assessment->proposal,
            ($this->decision === 'revise' ? 'Meminta revisi ' : 'Memvalidasi ')."{$this->assessment->stage->label()} {$this->assessment->proposal->code}",
            array_filter([
                'level_hitung' => $this->assessment->calculated_level,
                'level_valid' => $this->decision === 'revise' ? null : (int) $this->validated_level,
                'catatan' => $this->notes ?: null,
            ], fn ($value) => $value !== null));
        Notifier::tktValidated($this->assessment, $this->decision === 'revise', $this->notes ?: null);

        $this->redirectRoute('tkt.validations', navigate: true);
    }

    public function with(): array
    {
        $this->assessment->load(['proposal.call.stages', 'proposal.scheme', 'proposal.leader', 'instrument.indicators', 'responses', 'evidences']);
        $achievements = $this->assessment->responses->pluck('achievement', 'tkt_indicator_id');

        return [
            'proposal' => $this->assessment->proposal,
            'instrument' => $this->assessment->instrument,
            'achievements' => $achievements,
            'result' => TktCalculator::calculate($this->assessment->instrument, $achievements->all()),
            'indicatorsByLevel' => $this->assessment->instrument->indicators->groupBy('level'),
            'evidenceByIndicator' => $this->assessment->evidences->groupBy('tkt_indicator_id'),
            'canValidate' => Auth::user()->can('validate', $this->assessment),
            'reviewStage' => $this->assessment->proposal->call->stage(GrantStage::Review),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:center">
            <div class="min-w-0" style="flex:1">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $proposal->code }}</code>
                    <span class="badge {{ $assessment->status->badge() }}">{{ $assessment->status->label() }}</span>
                    <span class="badge badge-gray">{{ $assessment->stage->label() }}</span>
                    <span class="badge badge-gray">{{ $instrument->name }} v{{ $instrument->version }}</span>
                </div>
                <div style="font-size:16px;font-weight:700;margin-top:6px">{{ $proposal->title }}</div>
                <div style="font-size:12.5px;color:var(--muted)">{{ $proposal->leader->name }} · {{ $proposal->scheme->code }} · target TKT {{ $proposal->tkt_target ?? '—' }}</div>
            </div>
            <div style="text-align:center">
                <div style="font-size:11px;color:var(--muted)">Hasil hitung · {{ $instrument->calculation_method->label() }}</div>
                <div style="font-size:36px;font-weight:700" class="a-text">{{ $result['level'] }}</div>
            </div>
        </div>
    </div>

    <div class="verify-layout animate-fadeUp d1">
        <div class="flex flex-col gap-4">
            @foreach (TktInstrument::LEVELS as $levelNumber)
                @php
                    $indicators = $indicatorsByLevel->get($levelNumber, collect());
                    $percentage = $result['percentages'][$levelNumber];
                @endphp
                @continue($indicators->isEmpty())
                <div class="card">
                    <div class="card-header" style="padding:12px 16px">
                        <div style="display:flex;align-items:center;gap:10px">
                            <span class="badge {{ $result['passed'][$levelNumber] ? 'badge-green' : 'badge-gray' }}" style="min-width:58px;justify-content:center">TKT {{ $levelNumber }}</span>
                            <span style="font-size:12px;color:var(--muted)">Ketercapaian {{ $percentage }}%</span>
                        </div>
                    </div>
                    @foreach ($indicators as $indicator)
                        <div class="indicator-row" style="align-items:flex-start">
                            <span class="indicator-number">{{ $levelNumber }}.{{ $loop->iteration }}</span>
                            <div class="min-w-0" style="flex:1">
                                <div style="font-size:13px">{{ $indicator->statement }}</div>
                                @foreach ($evidenceByIndicator->get($indicator->id, collect()) as $evidence)
                                    <a href="{{ route('tkt.evidences.download', [$assessment, $evidence]) }}" class="link" style="display:block;font-size:12px;font-weight:500;margin-top:3px">
                                        <i class="fa-solid fa-paperclip"></i> {{ $evidence->original_name }}
                                    </a>
                                @endforeach
                                @if ($indicator->requires_evidence && $evidenceByIndicator->get($indicator->id, collect())->isEmpty())
                                    <div style="font-size:11.5px;color:var(--muted);margin-top:3px">Tidak ada bukti</div>
                                @endif
                            </div>
                            <span class="badge {{ ($achievements[$indicator->id] ?? 0) >= $instrument->passing_threshold ? 'badge-green' : 'badge-gray' }}">
                                {{ $achievements[$indicator->id] ?? 0 }}%
                            </span>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="card" style="position:sticky;top:90px">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-stamp a-text"></i>Keputusan Validator</div>
            </div>
            @if ($canValidate)
                <form wire:submit="submit" class="card-body flex flex-col gap-4">
                    <div class="flex flex-col gap-2">
                        <label class="scheme-option" style="align-items:flex-start">
                            <input type="radio" class="f-check" style="border-radius:50%;margin-top:2px" value="validate" wire:model.live="decision">
                            <span>
                                <span style="display:block;font-size:13px;font-weight:600">Validasi</span>
                                <span style="display:block;font-size:11.5px;color:var(--muted)">Tetapkan level TKT tervalidasi</span>
                            </span>
                        </label>
                        <label class="scheme-option" style="align-items:flex-start">
                            <input type="radio" class="f-check" style="border-radius:50%;margin-top:2px" value="revise" wire:model.live="decision">
                            <span>
                                <span style="display:block;font-size:13px;font-weight:600">Minta Revisi</span>
                                <span style="display:block;font-size:11.5px;color:var(--muted)">Kembalikan ke pengusul untuk perbaikan jawaban/bukti</span>
                            </span>
                        </label>
                    </div>

                    @if ($decision === 'validate')
                        <div>
                            <x-input-label for="validated-level" value="Level TKT Tervalidasi" />
                            <select wire:model="validated_level" id="validated-level" class="f-input">
                                @foreach (range(0, 9) as $levelOption)
                                    <option value="{{ $levelOption }}">TKT {{ $levelOption }}{{ $levelOption === $result['level'] ? ' (hasil hitung)' : '' }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('validated_level')" />
                        </div>
                    @endif

                    <div>
                        <x-input-label for="validator-notes" value="Catatan" />
                        <textarea wire:model="notes" id="validator-notes" rows="4" class="f-input" style="resize:vertical"
                            placeholder="Wajib bila meminta revisi atau level berbeda dari hasil hitung"></textarea>
                        <x-input-error :messages="$errors->get('notes')" />
                    </div>

                    <x-primary-button wire:loading.attr="disabled" wire:target="submit"><i class="fa-solid fa-check"></i>Simpan Keputusan</x-primary-button>
                </form>
            @else
                <div class="card-body flex flex-col gap-3">
                    @if ($assessment->status === TktAssessmentStatus::Validated)
                        <div class="alert alert-success"><i class="fa-solid fa-circle-check" style="margin-top:2px"></i><span>Tervalidasi pada TKT {{ $assessment->validated_level }} ({{ $assessment->validated_at?->translatedFormat('d M Y') }}).</span></div>
                    @elseif ($assessment->status === TktAssessmentStatus::NeedsRevision)
                        <div class="alert alert-info"><i class="fa-solid fa-rotate-left" style="margin-top:2px"></i><span>Menunggu revisi dari pengusul.</span></div>
                    @elseif ($reviewStage)
                        <div class="alert alert-info"><i class="fa-solid fa-lock" style="margin-top:2px"></i>
                            <span>Validasi dapat dilakukan pada tahap penilaian {{ $reviewStage->start_date->translatedFormat('d M Y') }} – {{ $reviewStage->end_date->translatedFormat('d M Y') }}.</span>
                        </div>
                    @else
                        <div class="alert alert-info"><i class="fa-solid fa-lock" style="margin-top:2px"></i><span>Tahap penilaian belum dijadwalkan.</span></div>
                    @endif
                    @if ($assessment->validator_notes)
                        <div style="font-size:12.5px;color:var(--sub);white-space:pre-line">{{ $assessment->validator_notes }}</div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
