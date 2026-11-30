<?php

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Models\Proposal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Pelaksanaan Hibah', 'subtitle' => 'Hibah Berjalan'])] #[Title('Pelaksanaan Hibah')] class extends Component
{
    public Proposal $proposal;

    public function mount(): void
    {
        $this->authorize('view', $this->proposal);

        $funded = [ProposalStatus::Approved, ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed];
        abort_unless(in_array($this->proposal->statusFor(Auth::user()), $funded, true), 404);
    }

    #[On('implementation-updated')]
    public function refreshProposal(): void
    {
        $this->proposal->refresh();
    }

    public function with(): array
    {
        $this->proposal->load(['call.stages', 'call.schemes', 'scheme', 'contract', 'reports', 'tktAssessments', 'leader']);

        return [
            'contract' => $this->proposal->contract,
            'finalTkt' => $this->proposal->finalTktAssessment(),
            'initialTkt' => $this->proposal->initialTktAssessment(),
            'stages' => collect([GrantStage::Contract, GrantStage::Implementation, GrantStage::Monitoring, GrantStage::FinalReport, GrantStage::OutputValidation])
                ->map(fn (GrantStage $stage) => [$stage, $this->proposal->call->stage($stage)])
                ->filter(fn (array $pair) => $pair[1] !== null),
            'started' => $this->proposal->isInImplementation() || $this->proposal->status === ProposalStatus::Completed,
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
                    <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }} · {{ $proposal->scheme->name }}</span>
                </div>
                <div style="font-size:17px;font-weight:700;margin-top:6px">{{ $proposal->title }}</div>
                <div style="font-size:12.5px;color:var(--muted)">{{ $proposal->call->name }} · Ketua {{ $proposal->leader->name }}</div>
            </div>
            <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-file-lines"></i>Proposal</a>
        </div>
        <div class="card-body" style="border-top:1px solid var(--border)">
            <dl class="detail-grid">
                <div><dt>Dana Disetujui</dt><dd>Rp {{ number_format((float) $proposal->approved_amount, 0, ',', '.') }}</dd></div>
                @if ($contract)
                    <div><dt>Nomor Kontrak</dt><dd>{{ $contract->contract_number }}</dd></div>
                    <div><dt>Tanggal Kontrak</dt><dd>{{ $contract->signed_at->translatedFormat('d M Y') }}</dd></div>
                    <div><dt>Pencairan</dt><dd>
                        Tahap I {{ $contract->first_tranche_percent }}% (Rp {{ number_format($contract->firstTrancheAmount(), 0, ',', '.') }})<br>
                        Tahap II {{ 100 - $contract->first_tranche_percent }}% (Rp {{ number_format($contract->secondTrancheAmount(), 0, ',', '.') }})
                    </dd></div>
                    @if ($contract->file_path)
                        <div><dt>Dokumen</dt><dd><a href="{{ route('implementation.files.contract', $proposal) }}" class="link"><i class="fa-solid fa-file-contract"></i> Unduh kontrak</a></dd></div>
                    @endif
                @else
                    <div><dt>Kontrak</dt><dd>Menunggu pencatatan oleh LPPM</dd></div>
                @endif
                @if ($proposal->completed_at)
                    <div><dt>Selesai</dt><dd>{{ $proposal->completed_at->translatedFormat('d M Y') }}</dd></div>
                @endif
            </dl>
            @if ($stages->isNotEmpty())
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:14px">
                    @foreach ($stages as [$stageCase, $scheduled])
                        <span class="badge {{ $scheduled->status() === 'ongoing' ? 'badge-green' : 'badge-gray' }}">
                            {{ $stageCase->label() }}: {{ $scheduled->start_date->translatedFormat('d M') }} – {{ $scheduled->end_date->translatedFormat('d M Y') }}
                        </span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    @if (! $started)
        <div class="alert alert-info animate-fadeUp">
            <i class="fa-solid fa-hourglass-half" style="margin-top:2px"></i>
            <span>Selamat, proposal Anda ditetapkan didanai. Laporan dan luaran dapat diisi setelah kontrak dicatat oleh LPPM.</span>
        </div>
    @else
        <div class="animate-fadeUp d1">
            <livewire:implementation.disbursements :proposal="$proposal" :key="'disbursements-'.$proposal->id" />
        </div>

        <div class="animate-fadeUp d1">
            <livewire:implementation.monitoring :proposal="$proposal" :key="'monitoring-'.$proposal->id" />
        </div>

        <div class="animate-fadeUp d1">
            <livewire:implementation.report :proposal="$proposal" type="kemajuan" :key="'report-progress-'.$proposal->id" />
        </div>

        <div class="animate-fadeUp d1">
            <livewire:implementation.outputs :proposal="$proposal" :key="'outputs-'.$proposal->id" />
        </div>

        @if ($proposal->scheme->requires_tkt)
            <div class="card card-body animate-fadeUp d2" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center">
                <div style="display:flex;gap:12px;align-items:center">
                    <div class="stat-icon a-bg-lt a-text"><i class="fa-solid fa-gauge-high"></i></div>
                    <div>
                        <div style="font-size:14px;font-weight:700">Pengukuran TKT Akhir</div>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px">
                            <span class="badge badge-gray">Awal: TKT {{ $initialTkt?->validated_level ?? $initialTkt?->calculated_level ?? '—' }}</span>
                            <span class="badge badge-gray">Target: TKT {{ $proposal->tkt_target ?? '—' }}</span>
                            @if ($finalTkt)
                                <span class="badge {{ $finalTkt->status->badge() }}">{{ $finalTkt->status->label() }}</span>
                                <span class="badge badge-accent">Akhir: TKT {{ $finalTkt->validated_level ?? $finalTkt->calculated_level ?? '—' }}{{ $finalTkt->validated_level !== null ? ' (valid)' : '' }}</span>
                            @else
                                <span class="badge badge-amber">Belum diisi</span>
                            @endif
                        </div>
                    </div>
                </div>
                <a href="{{ route('proposals.tkt', ['proposal' => $proposal, 'tahap' => 'akhir']) }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                    <i class="fa-solid fa-gauge-high"></i>{{ $finalTkt ? 'Buka TKT Akhir' : 'Isi TKT Akhir' }}
                </a>
            </div>
        @endif

        <div class="animate-fadeUp d2">
            <livewire:implementation.report :proposal="$proposal" type="akhir" :key="'report-final-'.$proposal->id" />
        </div>
    @endif
</div>
