<?php

use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\GrantReport;
use App\Models\Proposal;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public Proposal $proposal;

    /**
     * 'kemajuan' atau 'akhir'.
     */
    #[Locked]
    public string $type = 'kemajuan';

    public string $progress_percent = '';

    public string $activities = '';

    public string $budget_used = '';

    public string $obstacles = '';

    public string $next_plan = '';

    public mixed $reportFile = null;

    public mixed $financialFile = null;

    public function mount(): void
    {
        abort_unless(ReportType::tryFrom($this->type), 404);

        $report = $this->report();
        $this->progress_percent = (string) ($report?->progress_percent ?? '');
        $this->activities = $report?->activities ?? '';
        $this->budget_used = $report?->budget_used !== null ? (string) (int) $report->budget_used : '';
        $this->obstacles = $report?->obstacles ?? '';
        $this->next_plan = $report?->next_plan ?? '';
    }

    protected function reportType(): ReportType
    {
        return ReportType::from($this->type);
    }

    protected function isFinal(): bool
    {
        return $this->reportType() === ReportType::Final;
    }

    protected function report(): ?GrantReport
    {
        return $this->proposal->reports()->where('type', $this->type)->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(bool $final): array
    {
        $required = $final ? 'required' : 'nullable';
        $report = $this->report();
        $maxBudget = (float) ($this->proposal->contract?->amount ?? $this->proposal->approved_amount ?? 0);

        return [
            'progress_percent' => $this->isFinal() ? ['nullable'] : [$required, 'integer', 'between:0,100'],
            'activities' => [$required, 'string', 'max:10000'],
            'budget_used' => [$required, 'numeric', 'min:0', ...($maxBudget > 0 ? ['max:'.$maxBudget] : [])],
            'obstacles' => ['nullable', 'string', 'max:5000'],
            'next_plan' => $this->isFinal() ? ['nullable'] : [$required, 'string', 'max:5000'],
            'reportFile' => [$final && ! $report?->file_path ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:10240'],
            'financialFile' => [$final && $this->isFinal() && ! $report?->financial_path ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    protected function persist(bool $final): GrantReport
    {
        $this->authorize('submitReport', [$this->proposal, $this->reportType()]);

        $this->validate($this->rules($final), [
            'budget_used.max' => 'Realisasi dana tidak boleh melebihi dana kontrak.',
            'reportFile.required' => 'Unggah berkas laporan (PDF).',
            'financialFile.required' => 'Unggah laporan pertanggungjawaban keuangan (PDF).',
        ], [
            'progress_percent' => 'persentase kemajuan',
            'activities' => $this->isFinal() ? 'hasil kegiatan' : 'kegiatan yang telah dilaksanakan',
            'budget_used' => 'realisasi dana',
            'obstacles' => 'kendala',
            'next_plan' => 'rencana tindak lanjut',
            'reportFile' => 'berkas laporan',
            'financialFile' => 'laporan keuangan',
        ]);

        return DB::transaction(function () use ($final) {
            $report = $this->proposal->reports()->firstOrNew(['type' => $this->type]);
            $report->fill([
                'progress_percent' => $this->isFinal() ? 100 : ($this->progress_percent === '' ? null : (int) $this->progress_percent),
                'activities' => trim($this->activities) ?: null,
                'budget_used' => $this->budget_used === '' ? null : $this->budget_used,
                'obstacles' => trim($this->obstacles) ?: null,
                'next_plan' => $this->isFinal() ? null : (trim($this->next_plan) ?: null),
            ]);

            foreach (['reportFile' => ['file_path', 'file_name'], 'financialFile' => ['financial_path', 'financial_name']] as $property => [$pathColumn, $nameColumn]) {
                if ($this->{$property}) {
                    $old = $report->{$pathColumn};
                    $report->{$pathColumn} = $this->{$property}->storeAs(
                        "reports/{$this->proposal->id}", "{$this->type}-{$pathColumn}-".Str::random(10).'.pdf', 'local'
                    );
                    $report->{$nameColumn} = $this->{$property}->getClientOriginalName();
                    if ($old) {
                        Storage::disk('local')->delete($old);
                    }
                }
            }

            if ($final) {
                $report->status = ReportStatus::Submitted;
                $report->forceFill(['submitted_at' => now()]);
            }

            $report->save();
            $this->reset('reportFile', 'financialFile');

            return $report;
        });
    }

    public function saveDraft(): void
    {
        $this->persist(final: false);
        $this->dispatch('implementation-updated');
        $this->dispatch('toast', type: 'success', message: 'Draft laporan tersimpan.');
    }

    public function submit(): void
    {
        if ($this->isFinal()) {
            $issues = $this->finalPrerequisites();
            if ($issues !== []) {
                $this->addError('submit', implode(' ', $issues));

                return;
            }
        }

        DB::transaction(function () {
            $this->persist(final: true);

            if ($this->isFinal()) {
                $this->proposal->forceFill(['status' => ProposalStatus::FinalReport])->save();
                $this->proposal->tktAssessments()
                    ->where('stage', TktAssessmentStage::Final)
                    ->where('status', '!=', TktAssessmentStatus::Validated)
                    ->update(['status' => TktAssessmentStatus::Submitted, 'submitted_at' => now()]);
            }
        });

        $this->dispatch('implementation-updated');
        Audit::log('implementation.report_submitted', $this->proposal, "Mengajukan {$this->reportType()->label()} {$this->proposal->code}");
        Notifier::reportSubmitted($this->proposal->reports()->where('type', $this->reportType())->firstOrFail());
        $this->dispatch('toast', type: 'success', message: "{$this->reportType()->label()} berhasil diajukan.");
    }

    /**
     * Syarat laporan akhir: laporan kemajuan sudah diajukan, ada luaran, dan TKT akhir lengkap.
     *
     * @return list<string>
     */
    protected function finalPrerequisites(): array
    {
        $this->proposal->load(['reports', 'outputs', 'tktAssessments.instrument.indicators', 'tktAssessments.responses', 'tktAssessments.evidences', 'scheme']);
        $issues = [];

        $progress = $this->proposal->report(ReportType::Progress);
        if (! $progress || ! in_array($progress->status, [ReportStatus::Submitted, ReportStatus::Accepted], true)) {
            $issues[] = 'Laporan kemajuan belum diajukan.';
        }
        if ($this->proposal->outputs->isEmpty()) {
            $issues[] = 'Catat minimal satu luaran.';
        }
        if ($this->proposal->scheme->requires_tkt) {
            $finalTkt = $this->proposal->finalTktAssessment();
            if (! $finalTkt) {
                $issues[] = 'Pengukuran TKT akhir belum diisi.';
            } elseif ($finalTkt->status !== TktAssessmentStatus::Validated && ($tktIssues = $finalTkt->completionIssues(null)) !== []) {
                $issues[] = 'TKT akhir: '.$tktIssues[0];
            }
        }

        return $issues;
    }

    public function with(): array
    {
        $report = $this->report();

        return [
            'report' => $report,
            'reportType' => $this->reportType(),
            'isFinal' => $this->isFinal(),
            'canEdit' => Auth::user()->can('submitReport', [$this->proposal, $this->reportType()]),
            'windowOpen' => $this->proposal->isReportWindowOpen($this->reportType()),
            'stage' => $this->proposal->call->stage($this->reportType()->stages()[0])
                ?? $this->proposal->call->stage($this->reportType()->stages()[1]),
        ];
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid {{ $isFinal ? 'fa-file-circle-check' : 'fa-chart-line' }} a-text"></i>{{ $reportType->label() }}</div>
        <div style="display:flex;gap:6px;align-items:center">
            @if ($stage)
                <span class="badge badge-gray">{{ $stage->start_date->translatedFormat('d M') }} – {{ $stage->end_date->translatedFormat('d M Y') }}</span>
            @endif
            <span class="badge {{ $report?->status->badge() ?? 'badge-gray' }}">{{ $report?->status->label() ?? 'Belum diisi' }}</span>
        </div>
    </div>

    @if ($report?->evaluated_at)
        <div class="card-body" style="padding-bottom:0">
            <div class="alert" style="{{ $report->status === ReportStatus::Accepted ? 'background:rgba(16,185,129,.08);border-color:rgba(16,185,129,.3)' : 'background:rgba(245,158,11,.08);border-color:rgba(245,158,11,.35)' }};color:var(--sub)">
                <i class="fa-solid fa-clipboard-check" style="margin-top:2px"></i>
                <span>
                    <strong style="color:var(--text)">Hasil evaluasi ({{ $report->evaluated_at->translatedFormat('d M Y') }}):</strong>
                    <span style="display:block;white-space:pre-line">{{ $report->evaluation_findings }}</span>
                    @if ($report->evaluation_recommendation)
                        <span style="display:block;margin-top:4px"><strong style="color:var(--text)">Rekomendasi:</strong> {{ $report->evaluation_recommendation }}</span>
                    @endif
                </span>
            </div>
        </div>
    @endif

    @if (! $canEdit && (! $report || $report->status === ReportStatus::Draft))
        <div class="card-body">
            <div class="alert alert-info"><i class="fa-solid fa-lock" style="margin-top:2px"></i>
                <span>{{ $windowOpen ? 'Laporan ini belum dapat diisi pada status hibah saat ini.' : 'Laporan hanya dapat diisi pada jadwalnya.' }}</span>
            </div>
        </div>
    @endif

    @if ($canEdit || ($report && $report->status !== ReportStatus::Draft))
        <form wire:submit="submit" wire:confirm="Ajukan {{ strtolower($reportType->label()) }}? Laporan akan dievaluasi LPPM." class="card-body flex flex-col gap-4">
            <fieldset @disabled(! $canEdit) class="flex flex-col gap-4">
                @unless ($isFinal)
                    <div style="max-width:220px">
                        <x-input-label for="progress-{{ $type }}" value="Kemajuan Kegiatan (%)" />
                        <x-text-input wire:model="progress_percent" id="progress-{{ $type }}" type="number" min="0" max="100" />
                        <x-input-error :messages="$errors->get('progress_percent')" />
                    </div>
                @endunless
                <div>
                    <x-input-label :for="'activities-'.$type" :value="$isFinal ? 'Hasil Kegiatan & Capaian' : 'Kegiatan yang Telah Dilaksanakan'" />
                    <textarea wire:model="activities" id="activities-{{ $type }}" rows="5" class="f-input" style="resize:vertical"></textarea>
                    <x-input-error :messages="$errors->get('activities')" />
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="budget-used-{{ $type }}" value="Realisasi Dana (Rp)" />
                        <x-text-input wire:model="budget_used" id="budget-used-{{ $type }}" type="number" min="0" step="1000" />
                        <div class="f-hint">Dana kontrak Rp {{ number_format((float) ($proposal->contract?->amount ?? $proposal->approved_amount), 0, ',', '.') }}</div>
                        <x-input-error :messages="$errors->get('budget_used')" />
                    </div>
                    <div>
                        <x-input-label for="obstacles-{{ $type }}" value="Kendala (opsional)" />
                        <textarea wire:model="obstacles" id="obstacles-{{ $type }}" rows="2" class="f-input" style="resize:vertical"></textarea>
                    </div>
                </div>
                @unless ($isFinal)
                    <div>
                        <x-input-label for="next-plan-{{ $type }}" value="Rencana Tindak Lanjut" />
                        <textarea wire:model="next_plan" id="next-plan-{{ $type }}" rows="3" class="f-input" style="resize:vertical"></textarea>
                        <x-input-error :messages="$errors->get('next_plan')" />
                    </div>
                @endunless

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label :value="$reportType->label().' (PDF, maks. 10 MB)'" />
                        @if ($report?->file_path)
                            <a href="{{ route('implementation.files.report', [$proposal, $report, 'laporan']) }}" class="link" style="display:block;font-size:12.5px;margin-bottom:4px">
                                <i class="fa-solid fa-file-pdf"></i> {{ $report->file_name }}
                            </a>
                        @endif
                        @if ($canEdit)
                            <input type="file" accept="application/pdf" wire:model="reportFile" class="f-input" style="padding:6px">
                            <div wire:loading wire:target="reportFile" class="a-text" style="font-size:12px"><i class="fa-solid fa-spinner fa-spin"></i> Mengunggah...</div>
                        @endif
                        <x-input-error :messages="$errors->get('reportFile')" />
                    </div>
                    @if ($isFinal)
                        <div>
                            <x-input-label value="Laporan Pertanggungjawaban Keuangan (PDF)" />
                            @if ($report?->financial_path)
                                <a href="{{ route('implementation.files.report', [$proposal, $report, 'keuangan']) }}" class="link" style="display:block;font-size:12.5px;margin-bottom:4px">
                                    <i class="fa-solid fa-file-pdf"></i> {{ $report->financial_name }}
                                </a>
                            @endif
                            @if ($canEdit)
                                <input type="file" accept="application/pdf" wire:model="financialFile" class="f-input" style="padding:6px">
                            @endif
                            <x-input-error :messages="$errors->get('financialFile')" />
                        </div>
                    @endif
                </div>
            </fieldset>

            <x-input-error :messages="$errors->get('submit')" />

            @if ($canEdit)
                <div style="display:flex;gap:8px;justify-content:flex-end">
                    <button type="button" class="btn btn-secondary" wire:click="saveDraft" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i>Simpan Draft</button>
                    <x-primary-button wire:loading.attr="disabled" wire:target="submit,reportFile,financialFile">
                        <i class="fa-solid fa-paper-plane"></i>Ajukan
                    </x-primary-button>
                </div>
            @endif
        </form>
    @endif
</div>
