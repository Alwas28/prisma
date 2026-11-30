<?php

use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Models\GrantContract;
use App\Models\Proposal;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app', ['header' => 'Kelola Pelaksanaan', 'subtitle' => 'Pelaksanaan Hibah'])] #[Title('Kelola Pelaksanaan')] class extends Component
{
    use WithFileUploads;

    public Proposal $proposal;

    public string $contract_number = '';

    public string $signed_at = '';

    public string $amount = '';

    public string $first_tranche_percent = '70';

    public mixed $contractFile = null;

    public ?int $evaluatingId = null;

    public string $evaluationDecision = 'accept';

    public string $findings = '';

    public string $recommendation = '';

    public bool $showEvaluation = false;

    /**
     * @var array<int|string, string>  [output_id => catatan]
     */
    public array $outputNotes = [];

    public function mount(): void
    {
        $this->authorize('manage-grant-program');

        $contract = $this->proposal->contract;
        $this->contract_number = $contract?->contract_number ?? '';
        $this->signed_at = $contract?->signed_at->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->amount = (string) (int) ($contract?->amount ?? $this->proposal->approved_amount ?? 0);
        $this->first_tranche_percent = (string) ($contract?->first_tranche_percent ?? 70);
    }

    public function saveContract(): void
    {
        $this->authorize('recordContract', $this->proposal);
        $contract = $this->proposal->contract;

        $this->validate([
            'contract_number' => ['required', 'string', 'max:100', Rule::unique(GrantContract::class)->ignore($contract?->id)],
            'signed_at' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.(float) $this->proposal->approved_amount],
            'first_tranche_percent' => ['required', 'integer', 'between:1,100'],
            'contractFile' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'amount.max' => 'Nilai kontrak tidak boleh melebihi dana yang disetujui.',
        ], [
            'contract_number' => 'nomor kontrak',
            'signed_at' => 'tanggal kontrak',
            'amount' => 'nilai kontrak',
            'first_tranche_percent' => 'persentase tahap I',
            'contractFile' => 'dokumen kontrak',
        ]);

        DB::transaction(function () use ($contract) {
            $contract ??= $this->proposal->contract()->make(['recorded_by' => Auth::id()]);
            $contract->fill([
                'contract_number' => $this->contract_number,
                'signed_at' => $this->signed_at,
                'amount' => $this->amount,
                'first_tranche_percent' => (int) $this->first_tranche_percent,
            ]);

            if ($this->contractFile) {
                $old = $contract->file_path;
                $contract->file_path = $this->contractFile->storeAs("contracts/{$this->proposal->id}", Str::random(16).'.pdf', 'local');
                $contract->file_name = $this->contractFile->getClientOriginalName();
                if ($old) {
                    Storage::disk('local')->delete($old);
                }
            }

            $contract->save();

            if ($this->proposal->status === ProposalStatus::Approved) {
                $this->proposal->forceFill(['status' => ProposalStatus::Ongoing])->save();
            }
        });

        Audit::log('implementation.contract_saved', $this->proposal, "Mencatat kontrak {$this->contract_number} untuk {$this->proposal->code}", [
            'nilai' => (float) $this->amount,
            'tahap_1_persen' => (int) $this->first_tranche_percent,
        ]);
        Notifier::contractRecorded($this->proposal->load('contract'));

        $this->reset('contractFile');
        $this->dispatch('toast', type: 'success', message: 'Kontrak tersimpan. Hibah memasuki masa pelaksanaan.');
    }

    public function openEvaluation(int $reportId): void
    {
        $report = $this->proposal->reports()->findOrFail($reportId);
        $this->authorize('evaluateReport', [$this->proposal, $report]);

        $this->evaluatingId = $report->id;
        $this->evaluationDecision = 'accept';
        $this->findings = '';
        $this->recommendation = '';
        $this->resetValidation();
        $this->showEvaluation = true;
    }

    public function evaluate(): void
    {
        $report = $this->proposal->reports()->findOrFail($this->evaluatingId);
        $this->authorize('evaluateReport', [$this->proposal, $report]);

        $this->validate([
            'evaluationDecision' => ['required', 'in:accept,revise'],
            'findings' => ['required', 'string', 'max:5000'],
            'recommendation' => [$this->evaluationDecision === 'revise' ? 'required' : 'nullable', 'string', 'max:5000'],
        ], [], ['findings' => 'temuan/catatan evaluasi', 'recommendation' => 'rekomendasi tindak lanjut']);

        $report->forceFill([
            'status' => $this->evaluationDecision === 'accept' ? ReportStatus::Accepted : ReportStatus::NeedsRevision,
            'evaluator_id' => Auth::id(),
            'evaluation_findings' => $this->findings,
            'evaluation_recommendation' => trim($this->recommendation) ?: null,
            'evaluated_at' => now(),
        ])->save();

        Audit::log('implementation.report_evaluated', $this->proposal, "Evaluasi {$report->type->label()} {$this->proposal->code}: {$report->status->label()}", ['temuan' => $this->findings]);
        Notifier::reportEvaluated($report);

        $this->showEvaluation = false;
        $this->dispatch('toast', type: 'success', message: "{$report->type->label()} ".($this->evaluationDecision === 'accept' ? 'diterima.' : 'dikembalikan untuk perbaikan.'));
    }

    public function validateOutput(int $outputId, bool $valid): void
    {
        $this->authorize('validateOutputs', $this->proposal);
        $output = $this->proposal->outputs()->findOrFail($outputId);

        $note = trim($this->outputNotes[$outputId] ?? '');
        if (! $valid && $note === '') {
            $this->addError("outputNotes.{$outputId}", 'Catatan wajib diisi bila luaran dinyatakan tidak valid.');

            return;
        }

        $output->forceFill([
            'validation_status' => $valid ? OutputValidationStatus::Valid : OutputValidationStatus::Invalid,
            'validation_note' => $note ?: null,
            'validated_by' => Auth::id(),
            'validated_at' => now(),
        ])->save();

        Audit::log('implementation.output_validated', $this->proposal, "Validasi luaran \"{$output->title}\": {$output->validation_status->label()}", array_filter(['catatan' => $note]));
        Notifier::outputValidated($output);

        unset($this->outputNotes[$outputId]);
        $this->resetValidation("outputNotes.{$outputId}");
    }

    public function close(): void
    {
        $this->authorize('close', $this->proposal);

        $this->proposal->forceFill(['status' => ProposalStatus::Completed, 'completed_at' => now()])->save();
        Audit::log('implementation.closed', $this->proposal, "Menutup hibah {$this->proposal->code}");
        Notifier::grantClosed($this->proposal);
        $this->dispatch('toast', type: 'success', message: 'Hibah ditutup dan dinyatakan selesai.');
    }

    public function with(): array
    {
        $this->proposal->load(['leader', 'scheme', 'call.stages', 'call.schemes', 'contract', 'reports.evaluator', 'outputs', 'tktAssessments']);

        return [
            'contract' => $this->proposal->contract,
            'reports' => collect(ReportType::cases())->map(fn (ReportType $type) => [$type, $this->proposal->report($type)]),
            'finalTkt' => $this->proposal->finalTktAssessment(),
            'canRecordContract' => Auth::user()->can('recordContract', $this->proposal),
            'canValidateOutputs' => Auth::user()->can('validateOutputs', $this->proposal),
            'closureIssues' => $this->proposal->status === ProposalStatus::FinalReport ? $this->proposal->closureIssues() : null,
            'evaluating' => $this->evaluatingId ? $this->proposal->reports->firstWhere('id', $this->evaluatingId) : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:flex-start">
            <div class="min-w-0" style="flex:1">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $proposal->code }}</code>
                    <span class="badge {{ $proposal->status->badge() }}">{{ $proposal->status->label() }}</span>
                    <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }}</span>
                </div>
                <div style="font-size:16px;font-weight:700;margin-top:6px">{{ $proposal->title }}</div>
                <div style="font-size:12.5px;color:var(--muted)">{{ $proposal->leader->name }} · dana disetujui Rp {{ number_format((float) $proposal->approved_amount, 0, ',', '.') }}</div>
            </div>
            <div style="display:flex;gap:8px">
                <a href="{{ route('admin.implementation') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-arrow-left"></i>Kembali</a>
                <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-file-lines"></i>Proposal</a>
            </div>
        </div>
    </div>

    <!-- ── Kontrak ── -->
    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-file-contract a-text"></i>Kontrak</div>
            @if ($contract)
                <span class="badge badge-green">Tercatat {{ $contract->created_at->translatedFormat('d M Y') }}</span>
            @endif
        </div>
        @if ($canRecordContract)
            <form wire:submit="saveContract" class="card-body flex flex-col gap-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="contract-number" value="Nomor Kontrak" />
                        <x-text-input wire:model="contract_number" id="contract-number" />
                        <x-input-error :messages="$errors->get('contract_number')" />
                    </div>
                    <div>
                        <x-input-label for="contract-date" value="Tanggal Kontrak" />
                        <x-text-input wire:model="signed_at" id="contract-date" type="date" />
                        <x-input-error :messages="$errors->get('signed_at')" />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="contract-amount" value="Nilai Kontrak (Rp)" />
                        <x-text-input wire:model="amount" id="contract-amount" type="number" min="0" step="1000" />
                        <x-input-error :messages="$errors->get('amount')" />
                    </div>
                    <div>
                        <x-input-label for="contract-tranche" value="Pencairan Tahap I (%)" />
                        <x-text-input wire:model="first_tranche_percent" id="contract-tranche" type="number" min="1" max="100" />
                        <x-input-error :messages="$errors->get('first_tranche_percent')" />
                    </div>
                    <div>
                        <x-input-label for="contract-file" value="Dokumen Kontrak (PDF)" />
                        <input type="file" id="contract-file" accept="application/pdf" wire:model="contractFile" class="f-input" style="padding:6px">
                        <x-input-error :messages="$errors->get('contractFile')" />
                    </div>
                </div>
                @if ($contract?->file_path)
                    <a href="{{ route('implementation.files.contract', $proposal) }}" class="link" style="font-size:12.5px"><i class="fa-solid fa-file-pdf"></i> {{ $contract->file_name }}</a>
                @endif
                <x-primary-button style="align-self:flex-end" wire:loading.attr="disabled" wire:target="saveContract,contractFile">
                    <i class="fa-solid fa-floppy-disk"></i>{{ $contract ? 'Perbarui Kontrak' : 'Catat Kontrak & Mulai Pelaksanaan' }}
                </x-primary-button>
            </form>
        @elseif ($contract)
            <div class="card-body">
                <dl class="detail-grid">
                    <div><dt>Nomor</dt><dd>{{ $contract->contract_number }}</dd></div>
                    <div><dt>Tanggal</dt><dd>{{ $contract->signed_at->translatedFormat('d M Y') }}</dd></div>
                    <div><dt>Nilai</dt><dd>Rp {{ number_format((float) $contract->amount, 0, ',', '.') }}</dd></div>
                    <div><dt>Tahap I / II</dt><dd>{{ $contract->first_tranche_percent }}% / {{ 100 - $contract->first_tranche_percent }}%</dd></div>
                </dl>
            </div>
        @else
            <div class="card-body"><div class="alert alert-info"><i class="fa-solid fa-lock" style="margin-top:2px"></i><span>Kontrak dicatat pada tahap kontrak (atau pelaksanaan bila tahap kontrak tidak dijadwalkan).</span></div></div>
        @endif
    </div>

    @if ($contract)
        <div class="animate-fadeUp d1">
            <livewire:implementation.disbursements :proposal="$proposal" :key="'admin-disbursements-'.$proposal->id" />
        </div>
        <div class="animate-fadeUp d1">
            <livewire:implementation.monitoring :proposal="$proposal" :key="'admin-monitoring-'.$proposal->id" />
        </div>
    @endif

    <!-- ── Laporan ── -->
    @foreach ($reports as [$type, $report])
        <div class="card animate-fadeUp d1" wire:key="admin-report-{{ $type->value }}">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid {{ $type === ReportType::Final ? 'fa-file-circle-check' : 'fa-chart-line' }} a-text"></i>{{ $type->label() }}</div>
                <div style="display:flex;gap:6px;align-items:center">
                    <span class="badge {{ $report?->status->badge() ?? 'badge-gray' }}">{{ $report?->status->label() ?? 'Belum diisi' }}</span>
                    @if ($report)
                        @can('evaluateReport', [$proposal, $report])
                            <button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:12px" wire:click="openEvaluation({{ $report->id }})"><i class="fa-solid fa-clipboard-check"></i>Evaluasi</button>
                        @endcan
                    @endif
                </div>
            </div>
            @if ($report && $report->status !== ReportStatus::Draft)
                <div class="card-body flex flex-col gap-3" style="font-size:13px">
                    <dl class="detail-grid">
                        @if ($type === ReportType::Progress)
                            <div><dt>Kemajuan</dt><dd>{{ $report->progress_percent }}%</dd></div>
                        @endif
                        <div><dt>Realisasi Dana</dt><dd>Rp {{ number_format((float) $report->budget_used, 0, ',', '.') }}</dd></div>
                        <div><dt>Diajukan</dt><dd>{{ $report->submitted_at?->translatedFormat('d M Y H:i') }}</dd></div>
                        <div><dt>Berkas</dt><dd>
                            @if ($report->file_path)<a href="{{ route('implementation.files.report', [$proposal, $report, 'laporan']) }}" class="link" style="display:block">Laporan</a>@endif
                            @if ($report->financial_path)<a href="{{ route('implementation.files.report', [$proposal, $report, 'keuangan']) }}" class="link" style="display:block">Keuangan</a>@endif
                        </dd></div>
                    </dl>
                    <div><strong>{{ $type === ReportType::Final ? 'Hasil kegiatan' : 'Kegiatan' }}:</strong> <span style="white-space:pre-line;color:var(--sub)">{{ $report->activities }}</span></div>
                    @if ($report->obstacles)<div><strong>Kendala:</strong> <span style="color:var(--sub)">{{ $report->obstacles }}</span></div>@endif
                    @if ($report->next_plan)<div><strong>Rencana:</strong> <span style="color:var(--sub)">{{ $report->next_plan }}</span></div>@endif
                    @if ($report->evaluated_at)
                        <div class="alert alert-info"><i class="fa-solid fa-clipboard-check" style="margin-top:2px"></i>
                            <span>Evaluasi {{ $report->evaluated_at->translatedFormat('d M Y') }} oleh {{ $report->evaluator?->name }}: {{ $report->evaluation_findings }}
                                @if ($report->evaluation_recommendation) <br>Rekomendasi: {{ $report->evaluation_recommendation }} @endif</span>
                        </div>
                    @endif
                </div>
            @else
                <div class="card-body" style="font-size:13px;color:var(--muted)">Belum diajukan oleh pengusul.</div>
            @endif
        </div>
    @endforeach

    <!-- ── Luaran ── -->
    <div class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-box-archive a-text"></i>Validasi Luaran</div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead><tr><th>Luaran</th><th>Capaian</th><th>Bukti</th><th>Validasi</th></tr></thead>
                <tbody>
                    @forelse ($proposal->outputs as $output)
                        <tr wire:key="admin-output-{{ $output->id }}">
                            <td class="td-main" style="min-width:220px">
                                <span class="badge badge-blue">{{ $output->type->label() }}</span>
                                <div>{{ $output->title }}</div>
                                @if ($output->reference)<div style="font-size:11.5px;color:var(--muted);font-weight:400;word-break:break-all">{{ $output->reference }}</div>@endif
                            </td>
                            <td style="font-size:12.5px">{{ $output->achievement->label() }}</td>
                            <td>
                                @if ($output->evidence_path)
                                    <a href="{{ route('implementation.files.output', [$proposal, $output]) }}" class="link" style="font-size:12.5px"><i class="fa-solid fa-paperclip"></i> Unduh</a>
                                @else — @endif
                            </td>
                            <td style="min-width:240px">
                                <span class="badge {{ $output->validation_status->badge() }}">{{ $output->validation_status->label() }}</span>
                                @if ($output->validation_note)<div style="font-size:11.5px;color:var(--muted)">{{ $output->validation_note }}</div>@endif
                                @if ($canValidateOutputs && $output->validation_status === OutputValidationStatus::Pending)
                                    <div style="display:flex;gap:6px;margin-top:6px;align-items:center">
                                        <input type="text" class="f-input" style="padding:5px 8px;font-size:12px" placeholder="Catatan" wire:model="outputNotes.{{ $output->id }}">
                                        <button type="button" class="row-btn" title="Valid" style="color:#059669" wire:click="validateOutput({{ $output->id }}, true)"><i class="fa-solid fa-check"></i></button>
                                        <button type="button" class="row-btn danger" title="Tidak valid" wire:click="validateOutput({{ $output->id }}, false)"><i class="fa-solid fa-xmark"></i></button>
                                    </div>
                                    <x-input-error :messages="$errors->get('outputNotes.'.$output->id)" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center" style="padding:24px">Belum ada luaran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── TKT akhir & penutupan ── -->
    <div class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-flag-checkered a-text"></i>Penutupan Hibah</div>
            @if ($proposal->scheme->requires_tkt)
                <span class="badge {{ $finalTkt?->status->badge() ?? 'badge-gray' }}">
                    TKT akhir: {{ $finalTkt ? $finalTkt->status->label().' (TKT '.($finalTkt->validated_level ?? $finalTkt->calculated_level ?? '—').')' : 'belum diisi' }}
                </span>
            @endif
        </div>
        <div class="card-body flex flex-col gap-3">
            @if ($proposal->status === ProposalStatus::Completed)
                <div class="alert alert-success"><i class="fa-solid fa-circle-check" style="margin-top:2px"></i><span>Hibah selesai pada {{ $proposal->completed_at?->translatedFormat('d M Y') }}.</span></div>
            @elseif ($closureIssues === null)
                <div style="font-size:13px;color:var(--muted)">Penutupan dapat dilakukan setelah laporan akhir diajukan.</div>
            @else
                @foreach ($closureIssues as $issue)
                    <div class="check-row has-issue"><i class="fa-solid fa-circle-exclamation"></i><span style="font-size:13px">{{ $issue }}</span></div>
                @endforeach
                @if ($proposal->scheme->requires_tkt && $finalTkt && ! $finalTkt->validator_id)
                    <div class="f-hint">Tugaskan Validator TKT untuk TKT akhir melalui menu <a href="{{ route('admin.tkt.validations') }}" wire:navigate class="link">Validasi TKT</a>.</div>
                @endif
                <button type="button" class="btn btn-primary" style="align-self:flex-end" wire:click="close" @disabled($closureIssues !== [])
                    wire:confirm="Tutup hibah ini dan nyatakan selesai?">
                    <i class="fa-solid fa-flag-checkered"></i>Tutup Hibah
                </button>
            @endif
        </div>
    </div>

    <x-form-modal model="showEvaluation" icon="fa-clipboard-check" max-width="520px" title="Evaluasi Laporan"
        :subtitle="$evaluating?->type->label()">
        <form wire:submit="evaluate" style="display:contents">
            <div class="modal-body">
                <div class="grid grid-cols-2 gap-2">
                    <label class="scheme-option"><input type="radio" class="f-check" style="border-radius:50%" value="accept" wire:model.live="evaluationDecision"><span style="font-size:13px;font-weight:600">Terima</span></label>
                    <label class="scheme-option"><input type="radio" class="f-check" style="border-radius:50%" value="revise" wire:model.live="evaluationDecision"><span style="font-size:13px;font-weight:600">Perlu Perbaikan</span></label>
                </div>
                <div>
                    <x-input-label for="eval-findings" value="Temuan / Catatan Evaluasi" />
                    <textarea wire:model="findings" id="eval-findings" rows="3" class="f-input" style="resize:vertical"></textarea>
                    <x-input-error :messages="$errors->get('findings')" />
                </div>
                <div>
                    <x-input-label for="eval-recommendation" :value="$evaluationDecision === 'revise' ? 'Rekomendasi Tindak Lanjut' : 'Rekomendasi (opsional)'" />
                    <textarea wire:model="recommendation" id="eval-recommendation" rows="2" class="f-input" style="resize:vertical"></textarea>
                    <x-input-error :messages="$errors->get('recommendation')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showEvaluation', false)">Batal</button>
                <x-primary-button><i class="fa-solid fa-check"></i>Simpan Evaluasi</x-primary-button>
            </div>
        </form>
    </x-form-modal>
</div>
