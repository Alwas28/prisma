<?php

use App\Enums\TktAssessmentStatus;
use App\Models\TktAssessment;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Validasi TKT', 'subtitle' => 'Tugas Validator'])] #[Title('Validasi TKT')] class extends Component
{
    public function with(): array
    {
        $assessments = TktAssessment::query()
            ->with(['proposal.call.stages', 'proposal.scheme', 'instrument'])
            ->where('validator_id', Auth::id())
            ->where('status', '!=', TktAssessmentStatus::Draft)
            ->latest('submitted_at')
            ->get();

        return [
            'pending' => $assessments->where('status', TktAssessmentStatus::Submitted),
            'others' => $assessments->where('status', '!=', TktAssessmentStatus::Submitted),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @foreach (['Menunggu Validasi' => $pending, 'Riwayat' => $others] as $title => $items)
        <div class="card animate-fadeUp">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid {{ $loop->first ? 'fa-list-check' : 'fa-clock-rotate-left' }} a-text"></i>{{ $title }}</div>
                <span class="badge badge-gray">{{ $items->count() }}</span>
            </div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Proposal</th>
                            <th>Tahap</th>
                            <th>TKT Hitung</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $assessment)
                            <tr wire:key="my-tkt-{{ $assessment->id }}">
                                <td class="td-main" style="min-width:240px">
                                    <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $assessment->proposal->code }}</code>
                                    <div>{{ $assessment->proposal->title }}</div>
                                    <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $assessment->instrument->name }} v{{ $assessment->instrument->version }}</div>
                                </td>
                                <td style="font-size:12.5px">{{ $assessment->stage->label() }}</td>
                                <td><span class="badge badge-accent">TKT {{ $assessment->calculated_level ?? '—' }}</span></td>
                                <td><span class="badge {{ $assessment->status->badge() }}">{{ $assessment->status->label() }}</span></td>
                                <td style="text-align:right">
                                    <a href="{{ route('tkt.validations.show', $assessment) }}" wire:navigate
                                        class="btn {{ $loop->parent->first ? 'btn-primary' : 'btn-secondary' }}" style="padding:6px 12px;font-size:12px">
                                        <i class="fa-solid {{ $loop->parent->first ? 'fa-clipboard-check' : 'fa-eye' }}"></i>{{ $loop->parent->first ? 'Validasi' : 'Lihat' }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center" style="padding:28px">Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
