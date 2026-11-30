<?php

use App\Enums\MemberStatus;
use App\Enums\ProposalStatus;
use App\Enums\TktAssessmentStatus;
use App\Models\Proposal;
use App\Models\TktAssessment;
use App\Support\GrantReports;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Ringkasan pengukuran TKT milik dosen (sebagai ketua atau anggota): TKT awal, target,
 * TKT akhir, status validasi, dan catatan validator.
 */
new #[Layout('layouts.app', ['header' => 'Pengukuran TKT', 'subtitle' => 'Hibah Saya'])] #[Title('Pengukuran TKT')] class extends Component
{
    public function with(): array
    {
        $user = Auth::user();

        $proposals = Proposal::query()
            ->with(['call.period', 'call.stages', 'scheme', 'leader', 'members', 'tktAssessments.instrument', 'tktAssessments.validator'])
            ->whereHas('scheme', fn (Builder $query) => $query->where('requires_tkt', true))
            ->where(fn (Builder $query) => $query
                ->where('leader_id', $user->id)
                ->orWhereHas('members', fn (Builder $query) => $query->where('user_id', $user->id)->where('status', MemberStatus::Accepted)))
            ->latest()
            ->get();

        $assessments = $proposals->flatMap->tktAssessments;

        return [
            'proposals' => $proposals,
            'user' => $user,
            'counts' => [
                'revision' => $assessments->where('status', TktAssessmentStatus::NeedsRevision)->count(),
                'waiting' => $assessments->where('status', TktAssessmentStatus::Submitted)->count(),
                'validated' => $assessments->where('status', TktAssessmentStatus::Validated)->count(),
            ],
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="stat-grid animate-fadeUp">
        @foreach ([
            ['Proposal ber-TKT', $proposals->count(), 'fa-gauge-high', 'var(--ac)', 'var(--ac-lt)'],
            ['Perlu Revisi', $counts['revision'], 'fa-pen-to-square', '#d97706', 'rgba(245,158,11,.16)'],
            ['Menunggu Validasi', $counts['waiting'], 'fa-hourglass-half', '#2563eb', 'rgba(59,130,246,.14)'],
            ['Tervalidasi', $counts['validated'], 'fa-stamp', '#059669', 'rgba(16,185,129,.14)'],
        ] as [$label, $value, $icon, $color, $background])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div>
                    <div class="stat-num">{{ $value }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>

    @if ($counts['revision'] > 0)
        <div class="alert alert-info animate-fadeUp" style="border-color:#f59e0b">
            <i class="fa-solid fa-triangle-exclamation" style="margin-top:2px;color:#d97706"></i>
            <span>Ada <strong style="color:var(--text)">{{ $counts['revision'] }} pengukuran TKT</strong> yang diminta direvisi oleh validator. Perbaiki lalu ajukan ulang.</span>
        </div>
    @endif

    @forelse ($proposals as $proposal)
        @php
            $isLeader = $proposal->isLedBy($user);
            $visibleStatus = $proposal->statusFor($user);
            $stages = [
                'awal' => ['TKT Awal', $proposal->initialTktAssessment()],
                'akhir' => ['TKT Akhir', $proposal->finalTktAssessment()],
            ];
        @endphp
        <div class="card animate-fadeUp d1" wire:key="my-tkt-{{ $proposal->id }}">
            <div class="card-header">
                <div class="min-w-0">
                    <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                        @if ($proposal->code)
                            <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                        @endif
                        <span class="badge badge-gray">{{ $proposal->scheme->code }}</span>
                        <span class="badge {{ $visibleStatus->badge() }}">{{ $visibleStatus->label() }}</span>
                        @unless ($isLeader)
                            <span class="badge badge-accent">Anggota</span>
                        @endunless
                    </div>
                    <div style="font-size:14.5px;font-weight:700;margin-top:4px">{{ $proposal->title }}</div>
                    <div style="font-size:11.5px;color:var(--muted)">{{ $proposal->call->name }}</div>
                </div>
                @if ($isLeader && $proposal->status->isEditable())
                    <a href="{{ route('proposals.edit', ['proposal' => $proposal, 'step' => 'tkt']) }}" wire:navigate class="btn btn-primary" style="padding:7px 14px;font-size:12.5px">
                        <i class="fa-solid fa-pen"></i>Isi TKT Awal
                    </a>
                @endif
            </div>
            <div class="card-body" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
                @foreach ($stages as $stageKey => [$stageLabel, $assessment])
                    @php $level = GrantReports::tktLevel($assessment); @endphp
                    <div style="border:1px solid var(--border);border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:8px">
                        <div style="display:flex;justify-content:space-between;gap:8px;align-items:center">
                            <span style="font-size:12.5px;font-weight:700">{{ $stageLabel }}</span>
                            @if ($assessment)
                                <span class="badge {{ $assessment->status->badge() }}">{{ $assessment->status->label() }}</span>
                            @else
                                <span class="badge badge-gray">Belum diisi</span>
                            @endif
                        </div>

                        @if ($assessment)
                            <div style="display:flex;gap:18px;align-items:flex-end">
                                <div>
                                    <div style="font-size:26px;font-weight:800;line-height:1">{{ $level ?? '—' }}</div>
                                    <div style="font-size:11px;color:var(--muted)">{{ $assessment->validated_level !== null ? 'Level tervalidasi' : 'Hasil hitung sistem' }}</div>
                                </div>
                                @if ($stageKey === 'awal')
                                    <div>
                                        <div style="font-size:18px;font-weight:700;line-height:1;color:var(--sub)">{{ $proposal->tkt_target ?? '—' }}</div>
                                        <div style="font-size:11px;color:var(--muted)">Target</div>
                                    </div>
                                @elseif ($proposal->tkt_target && $level !== null)
                                    <div>
                                        <span class="badge {{ $level >= $proposal->tkt_target ? 'badge-green' : 'badge-amber' }}">
                                            {{ $level >= $proposal->tkt_target ? 'Target tercapai' : 'Di bawah target '.$proposal->tkt_target }}
                                        </span>
                                    </div>
                                @endif
                            </div>
                            <div style="font-size:11.5px;color:var(--muted)">
                                {{ $assessment->instrument->name }} v{{ $assessment->instrument->version }}
                                @if ($assessment->validated_level !== null && $assessment->validated_level !== $assessment->calculated_level)
                                    · hasil hitung TKT {{ $assessment->calculated_level }}
                                @endif
                                @if ($assessment->validator)
                                    · validator {{ $assessment->validator->name }}
                                @endif
                            </div>
                            @if ($assessment->validator_notes)
                                <div style="font-size:12.5px;padding:8px 10px;border-radius:8px;background:var(--surface2);white-space:pre-line">
                                    <strong>Catatan validator:</strong> {{ $assessment->validator_notes }}
                                </div>
                            @endif
                            <div>
                                <a href="{{ route('proposals.tkt', ['proposal' => $proposal, 'tahap' => $stageKey]) }}" wire:navigate
                                    class="btn {{ $isLeader && $assessment->status === TktAssessmentStatus::NeedsRevision ? 'btn-primary' : 'btn-secondary' }}" style="padding:6px 12px;font-size:12px">
                                    @if ($isLeader && $assessment->status === TktAssessmentStatus::NeedsRevision)
                                        <i class="fa-solid fa-pen-to-square"></i>Revisi TKT
                                    @else
                                        <i class="fa-solid fa-eye"></i>Lihat Rincian
                                    @endif
                                </a>
                            </div>
                        @elseif ($stageKey === 'akhir')
                            <div style="font-size:12.5px;color:var(--sub)">
                                @if (in_array($proposal->status, [ProposalStatus::Ongoing, ProposalStatus::FinalReport], true) && $isLeader)
                                    TKT akhir diukur bersama laporan akhir.
                                    <div style="margin-top:8px">
                                        <a href="{{ route('proposals.tkt', ['proposal' => $proposal, 'tahap' => 'akhir']) }}" wire:navigate class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                                            <i class="fa-solid fa-gauge-high"></i>Ukur TKT Akhir
                                        </a>
                                    </div>
                                @else
                                    Diukur di akhir pelaksanaan hibah.
                                @endif
                            </div>
                        @else
                            <div style="font-size:12.5px;color:var(--sub)">TKT awal diisi pada langkah TKT saat menyusun proposal.</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-gauge-high"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada pengukuran TKT</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">Pengukuran TKT muncul di sini untuk proposal dengan skema yang mewajibkan TKT.</p>
                <a href="{{ route('grants.open') }}" wire:navigate class="btn btn-primary" style="margin-top:14px;display:inline-flex">
                    <i class="fa-solid fa-door-open"></i>Lihat Hibah Dibuka
                </a>
            </div>
        </div>
    @endforelse
</div>
