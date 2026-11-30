<?php

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\ReviewRecommendation;
use App\Enums\TktAssessmentStage;
use App\Models\GrantCall;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Penilaian Reviewer', 'subtitle' => 'Seleksi'])] #[Title('Penilaian Reviewer')] class extends Component
{
    #[Url(as: 'pembukaan', except: '')]
    public string $call = '';

    #[Url(as: 'urut', except: 'nilai')]
    public string $sort = 'nilai';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');

        if ($this->call === '') {
            $this->call = (string) (GrantCall::inStage(GrantStage::Review)->value('id')
                ?? GrantCall::whereHas('proposals', fn ($query) => $query->where('status', ProposalStatus::Review))->latest()->value('id')
                ?? '');
        }
    }

    public function with(): array
    {
        $proposals = Proposal::query()
            ->with([
                'leader', 'scheme.criteria',
                'reviewAssignments.reviewer',
                'tktAssessments' => fn ($query) => $query->where('stage', TktAssessmentStage::Initial),
            ])
            ->where('status', ProposalStatus::Review)
            ->when($this->call, fn ($query) => $query->where('grant_call_id', $this->call))
            ->get()
            ->map(function (Proposal $proposal) {
                $submitted = $proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted);
                $proposal->setAttribute('average_score', $submitted->isEmpty() ? null : round($submitted->avg(fn ($assignment) => (float) $assignment->total_score), 1));

                return $proposal;
            });

        $proposals = match ($this->sort) {
            'judul' => $proposals->sortBy('title'),
            'reviewer' => $proposals->sortBy(fn ($proposal) => $proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted)->count()),
            default => $proposals->sortByDesc(fn ($proposal) => $proposal->average_score ?? -1),
        };

        $selectedCall = $this->call ? GrantCall::with('stages')->find($this->call) : null;

        return [
            'proposals' => $proposals->values(),
            'calls' => GrantCall::with('period')->latest()->get(),
            'reviewStage' => $selectedCall?->stage(GrantStage::Review),
            'maxTotal' => ReviewAssignment::maxTotal(),
            'summary' => [
                'proposals' => $proposals->count(),
                'without_reviewer' => $proposals->filter(fn ($proposal) => $proposal->reviewAssignments->whereNotIn('status', [ReviewAssignmentStatus::Conflict])->isEmpty())->count(),
                'pending' => $proposals->sum(fn ($proposal) => $proposal->reviewAssignments->whereIn('status', [ReviewAssignmentStatus::Assigned, ReviewAssignmentStatus::InProgress])->count()),
                'submitted' => $proposals->sum(fn ($proposal) => $proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted)->count()),
            ],
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="stat-grid animate-fadeUp">
        @foreach ([
            ['fa-file-lines', 'Proposal Tahap Penilaian', $summary['proposals'], 'var(--ac)', 'var(--ac-lt)'],
            ['fa-user-xmark', 'Belum Ada Reviewer', $summary['without_reviewer'], '#f87171', 'rgba(239,68,68,.14)'],
            ['fa-hourglass-half', 'Penilaian Berjalan', $summary['pending'], '#818cf8', 'rgba(99,102,241,.14)'],
            ['fa-circle-check', 'Penilaian Selesai', $summary['submitted'], '#34d399', 'rgba(16,185,129,.14)'],
        ] as [$icon, $label, $value, $color, $background])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div>
                    <div class="stat-num">{{ $value }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card animate-fadeUp d1">
        <div class="toolbar" style="justify-content:space-between">
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                <select class="f-input" wire:model.live="call" style="max-width:320px">
                    <option value="">Semua pembukaan</option>
                    @foreach ($calls as $callOption)
                        <option value="{{ $callOption->id }}">{{ $callOption->name }}</option>
                    @endforeach
                </select>
                <select class="f-input" wire:model.live="sort">
                    <option value="nilai">Urut: nilai tertinggi</option>
                    <option value="reviewer">Urut: penilaian paling sedikit</option>
                    <option value="judul">Urut: judul</option>
                </select>
                <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
            </div>
            @if ($reviewStage)
                <span class="badge {{ $reviewStage->status() === 'ongoing' ? 'badge-green' : 'badge-gray' }}">
                    Penilaian {{ $reviewStage->start_date->translatedFormat('d M') }} – {{ $reviewStage->end_date->translatedFormat('d M Y') }}
                </span>
            @endif
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Skema</th>
                        <th>TKT</th>
                        <th>Reviewer</th>
                        <th style="text-align:right">Rata-rata Nilai</th>
                        <th>Rekomendasi</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($proposals as $proposal)
                        @php
                            $tkt = $proposal->tktAssessments->first();
                            $recommendations = $proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted)->countBy(fn ($assignment) => $assignment->recommendation?->value);
                        @endphp
                        <tr wire:key="review-proposal-{{ $proposal->id }}">
                            <td class="td-main" style="min-width:240px">
                                <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                                <div>{{ $proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $proposal->leader->name }}</div>
                            </td>
                            <td>
                                <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }}</span>
                                @unless ($proposal->scheme->hasValidRubric())
                                    <div><span class="badge badge-amber" title="Total bobot rubrik belum 100%">Rubrik belum siap</span></div>
                                @endunless
                            </td>
                            <td style="white-space:nowrap;font-size:12.5px">
                                @if ($tkt)
                                    {{ $tkt->validated_level !== null ? 'TKT '.$tkt->validated_level.' ✓' : 'TKT '.($tkt->calculated_level ?? '—') }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;max-width:240px">
                                    @forelse ($proposal->reviewAssignments as $assignment)
                                        <span class="badge {{ $assignment->status->badge() }}" title="{{ $assignment->status->label() }}">{{ Str::limit($assignment->reviewer->name, 18) }}</span>
                                    @empty
                                        <span class="badge badge-red">Belum ditugaskan</span>
                                    @endforelse
                                </div>
                            </td>
                            <td style="text-align:right;white-space:nowrap">
                                @if ($proposal->average_score !== null)
                                    <strong style="color:var(--text);font-size:14px">{{ number_format($proposal->average_score, 1, ',', '.') }}</strong>
                                    <span style="font-size:11px;color:var(--muted)">/ {{ $maxTotal }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:4px">
                                    @foreach (ReviewRecommendation::cases() as $recommendation)
                                        @if ($count = $recommendations->get($recommendation->value))
                                            <span class="badge {{ $recommendation->badge() }}">{{ $count }}× {{ $recommendation->label() }}</span>
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                            <td style="text-align:right">
                                <a href="{{ route('admin.reviews.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                                    <i class="fa-solid fa-user-check"></i>Kelola
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-scale-balanced"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada proposal pada tahap penilaian</div>
                                    <p style="font-size:13px;margin-top:4px">Proposal masuk ke sini setelah dinyatakan memenuhi syarat pada verifikasi administrasi.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
