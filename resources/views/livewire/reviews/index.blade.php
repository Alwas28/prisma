<?php

use App\Enums\GrantStage;
use App\Enums\ReviewAssignmentStatus;
use App\Models\ReviewAssignment;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Daftar Tugas Penilaian', 'subtitle' => 'Reviewer'])] #[Title('Daftar Tugas Penilaian')] class extends Component
{
    public function with(): array
    {
        $assignments = ReviewAssignment::query()
            ->with(['proposal.scheme', 'proposal.call.stages'])
            ->where('reviewer_id', Auth::id())
            ->latest()
            ->get();

        return [
            'groups' => [
                'Perlu Tindakan' => $assignments->whereIn('status', [ReviewAssignmentStatus::Assigned, ReviewAssignmentStatus::InProgress]),
                'Selesai Dinilai' => $assignments->where('status', ReviewAssignmentStatus::Submitted),
                'Konflik Kepentingan' => $assignments->where('status', ReviewAssignmentStatus::Conflict),
            ],
            'maxTotal' => ReviewAssignment::maxTotal(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @foreach ($groups as $title => $items)
        @continue($items->isEmpty() && ! $loop->first)
        <div class="card animate-fadeUp">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid {{ $loop->first ? 'fa-list-check' : ($loop->index === 1 ? 'fa-circle-check' : 'fa-triangle-exclamation') }} a-text"></i>{{ $title }}</div>
                <span class="badge badge-gray">{{ $items->count() }}</span>
            </div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr><th>Proposal</th><th>Skema</th><th>Batas Penilaian</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $assignment)
                            @php $stage = $assignment->proposal->call->stage(GrantStage::Review); @endphp
                            <tr wire:key="my-review-{{ $assignment->id }}">
                                <td class="td-main" style="min-width:240px">
                                    <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $assignment->proposal->code }}</code>
                                    <div>{{ $assignment->proposal->title }}</div>
                                </td>
                                <td><span class="badge {{ $assignment->proposal->scheme->activity_type->badge() }}">{{ $assignment->proposal->scheme->code }}</span></td>
                                <td style="font-size:12.5px;white-space:nowrap">{{ $stage?->end_date->translatedFormat('d M Y') ?? '—' }}</td>
                                <td>
                                    <span class="badge {{ $assignment->status->badge() }}">{{ $assignment->status->label() }}</span>
                                    @if ($assignment->status === ReviewAssignmentStatus::Submitted)
                                        <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Nilai {{ number_format((float) $assignment->total_score, 0, ',', '.') }} / {{ $maxTotal }}</div>
                                    @endif
                                </td>
                                <td style="text-align:right">
                                    <a href="{{ route('reviews.show', $assignment) }}" wire:navigate
                                        class="btn {{ $loop->parent->first ? 'btn-primary' : 'btn-secondary' }}" style="padding:6px 12px;font-size:12px">
                                        <i class="fa-solid {{ $loop->parent->first ? 'fa-pen-to-square' : 'fa-eye' }}"></i>{{ $loop->parent->first ? 'Nilai' : 'Lihat' }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center" style="padding:28px">Tidak ada tugas penilaian.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
