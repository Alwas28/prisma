<?php

use App\Enums\MemberStatus;
use App\Models\Proposal;
use App\Models\ProposalMember;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Proposal Saya', 'subtitle' => 'Hibah Saya'])] #[Title('Proposal Saya')] class extends Component
{
    public function with(): array
    {
        return [
            'ledProposals' => Proposal::where('leader_id', Auth::id())
                ->with(['call.period', 'call.stages', 'scheme', 'members'])
                ->latest()
                ->get(),
            'memberships' => ProposalMember::where('user_id', Auth::id())
                ->with(['proposal.call.period', 'proposal.call.stages', 'proposal.scheme', 'proposal.leader'])
                ->latest()
                ->get(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @php $pendingInvitations = $memberships->where("status", MemberStatus::Pending); @endphp
    @if ($pendingInvitations->isNotEmpty())
        <div class="alert alert-info animate-fadeUp" style="border-color:var(--ac)">
            <i class="fa-solid fa-envelope-open-text a-text" style="margin-top:2px"></i>
            <span>Anda memiliki <strong style="color:var(--text)">{{ $pendingInvitations->count() }} undangan</strong> menjadi anggota tim yang menunggu persetujuan.</span>
        </div>
    @endif

    <!-- ── Sebagai ketua ── -->
    <div class="card animate-fadeUp">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-user-tie a-text"></i>Sebagai Ketua</div>
            <a href="{{ route('grants.open') }}" wire:navigate class="btn btn-primary" style="padding:7px 14px;font-size:12.5px">
                <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Ajukan Proposal</span>
            </a>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Skema</th>
                        <th>Pembukaan</th>
                        <th>Status</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ledProposals as $proposal)
                        <tr wire:key="led-{{ $proposal->id }}">
                            <td class="td-main" style="min-width:260px">
                                @if ($proposal->code)
                                    <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                                @endif
                                <div>{{ $proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">
                                    {{ $proposal->members->count() }} anggota
                                    @if ($proposal->submitted_at)
                                        · diajukan {{ $proposal->submitted_at->translatedFormat('d M Y H:i') }}
                                    @endif
                                </div>
                            </td>
                            <td><span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }}</span></td>
                            <td style="font-size:12.5px">{{ $proposal->call->name }}</td>
                            @php $visibleStatus = $proposal->statusFor(auth()->user()); @endphp
                            <td><span class="badge {{ $visibleStatus->badge() }}"><i class="fa-solid {{ $visibleStatus->icon() }}" style="font-size:9px"></i>{{ $visibleStatus->label() }}</span></td>
                            <td style="text-align:right;white-space:nowrap">
                                @can('update', $proposal)
                                    <a href="{{ route('proposals.edit', $proposal) }}" wire:navigate class="btn btn-primary" style="padding:6px 12px;font-size:12px">
                                        <i class="fa-solid fa-pen"></i>Lanjutkan
                                    </a>
                                @else
                                    <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                                        <i class="fa-solid fa-eye"></i>Lihat
                                    </a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-folder-plus"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada proposal</div>
                                    <p style="font-size:13px;margin-top:4px">
                                        Lihat <a href="{{ route('grants.open') }}" wire:navigate class="link">hibah yang sedang dibuka</a> untuk mulai mengajukan.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── Sebagai anggota ── -->
    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-users a-text"></i>Sebagai Anggota</div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Ketua</th>
                        <th>Persetujuan Anda</th>
                        <th>Status Proposal</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($memberships as $membership)
                        @php $isPending = $membership->status === MemberStatus::Pending; @endphp
                        <tr wire:key="membership-{{ $membership->id }}">
                            <td class="td-main" style="min-width:240px">
                                <div>{{ $membership->proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">
                                    {{ $membership->proposal->scheme->code }} · {{ $membership->proposal->call->name }}
                                </div>
                            </td>
                            <td style="font-size:12.5px">{{ $membership->proposal->leader->name }}</td>
                            <td><span class="badge {{ $membership->status->badge() }}">{{ $membership->status->label() }}</span></td>
                            @php $visibleStatus = $membership->proposal->statusFor(auth()->user()); @endphp
                            <td><span class="badge {{ $visibleStatus->badge() }}">{{ $visibleStatus->label() }}</span></td>
                            <td style="text-align:right">
                                <a href="{{ route('proposals.show', $membership->proposal) }}" wire:navigate
                                    class="btn {{ $isPending ? 'btn-primary' : 'btn-secondary' }}" style="padding:6px 12px;font-size:12px">
                                    <i class="fa-solid {{ $isPending ? 'fa-envelope-open' : 'fa-eye' }}"></i>{{ $isPending ? 'Tinjau Undangan' : 'Lihat' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center" style="padding:28px">Anda belum tergabung sebagai anggota tim proposal lain.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
