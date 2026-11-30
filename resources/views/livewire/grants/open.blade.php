<?php

use App\Enums\GrantStage;
use App\Models\GrantCall;
use App\Models\Proposal;
use App\Models\Role;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Hibah Dibuka', 'subtitle' => 'Hibah Saya'])] #[Title('Hibah Dibuka')] class extends Component
{
    public ?int $callId = null;

    public ?int $schemeId = null;

    public string $title = '';

    public bool $showCreate = false;

    public function startProposal(int $callId, int $schemeId): void
    {
        $call = GrantCall::with('schemes')->findOrFail($callId);
        $this->authorize('create', [Proposal::class, $call]);
        abort_unless($call->schemes->contains('id', $schemeId), 404);

        $this->callId = $callId;
        $this->schemeId = $schemeId;
        $this->title = '';
        $this->resetValidation();
        $this->showCreate = true;
    }

    public function createProposal(): void
    {
        $call = GrantCall::with('schemes')->findOrFail($this->callId);
        $this->authorize('create', [Proposal::class, $call]);

        $scheme = $call->schemes->firstWhere('id', $this->schemeId);
        abort_unless($scheme && $scheme->is_active, 404);

        $this->validate(['title' => ['required', 'string', 'min:10', 'max:500']], [], ['title' => 'judul']);

        if (Proposal::where('grant_call_id', $call->id)->where('leader_id', Auth::id())->exists()) {
            $this->addError('title', 'Anda sudah menjadi ketua pada satu proposal di pembukaan ini.');

            return;
        }

        $proposal = Proposal::create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => Auth::id(),
            'title' => $this->title,
            'duration_months' => $scheme->duration_months,
        ]);

        Audit::log('proposal.created', $proposal, "Membuat draft proposal \"{$proposal->title}\"");

        $this->redirectRoute('proposals.edit', $proposal, navigate: true);
    }

    public function with(): array
    {
        $today = now()->toDateString();

        return [
            'openCalls' => GrantCall::inStage(GrantStage::Submission)
                ->with(['period', 'stages', 'schemes' => fn ($query) => $query->where('is_active', true)])
                ->get(),
            'upcomingCalls' => GrantCall::where('is_published', true)
                ->whereHas('stages', fn ($query) => $query
                    ->where('stage', GrantStage::Submission->value)
                    ->whereDate('start_date', '>', $today))
                ->with(['period', 'stages'])
                ->get(),
            'myProposals' => Proposal::where('leader_id', Auth::id())->get()->keyBy('grant_call_id'),
            'canPropose' => Auth::user()->hasRole(Role::DOSEN),
            'selectedCall' => $this->callId ? GrantCall::with('schemes')->find($this->callId) : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @unless ($canPropose)
        <div class="alert alert-info animate-fadeUp">
            <i class="fa-solid fa-circle-info" style="margin-top:2px"></i>
            <span>Hanya pengguna dengan role Dosen yang dapat mengajukan proposal.</span>
        </div>
    @endunless

    @forelse ($openCalls as $call)
        @php
            $submission = $call->stage(GrantStage::Submission);
            $daysLeft = (int) now()->startOfDay()->diffInDays($submission->end_date);
            $existing = $myProposals->get($call->id);
        @endphp
        <div wire:key="open-call-{{ $call->id }}" class="card animate-fadeUp">
            <div class="card-header" style="align-items:flex-start">
                <div class="min-w-0">
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <span class="badge badge-green"><i class="fa-solid fa-door-open" style="font-size:9px"></i>Pengajuan Dibuka</span>
                        <span class="badge badge-gray">{{ $call->period->name }}</span>
                    </div>
                    <div style="font-size:17px;font-weight:700;margin-top:8px">{{ $call->name }}</div>
                    @if ($call->description)
                        <div style="font-size:12.5px;color:var(--sub);margin-top:2px">{{ $call->description }}</div>
                    @endif
                </div>
                <div class="deadline-box {{ $daysLeft <= 7 ? 'is-urgent' : '' }}">
                    <div style="font-size:10.5px;font-weight:600;letter-spacing:.5px;text-transform:uppercase">Batas pengajuan</div>
                    <div style="font-size:15px;font-weight:700">{{ $submission->end_date->translatedFormat('d M Y') }}</div>
                    <div style="font-size:11.5px">{{ $daysLeft === 0 ? 'Hari terakhir' : "{$daysLeft} hari lagi" }}</div>
                </div>
            </div>

            @if ($existing)
                <div class="alert alert-info" style="margin:16px 20px 0">
                    <i class="fa-solid fa-file-signature a-text" style="margin-top:2px"></i>
                    <span style="flex:1">
                        Anda sudah memiliki proposal pada pembukaan ini: <strong style="color:var(--text)">{{ $existing->title }}</strong>
                        <span class="badge {{ $existing->statusFor(auth()->user())->badge() }}" style="margin-left:4px">{{ $existing->statusFor(auth()->user())->label() }}</span>
                    </span>
                    <a href="{{ $existing->status->isEditable() ? route('proposals.edit', $existing) : route('proposals.show', $existing) }}" wire:navigate class="link" style="white-space:nowrap">
                        {{ $existing->status->isEditable() ? 'Lanjutkan' : 'Lihat' }} <i class="fa-solid fa-arrow-right" style="font-size:10px"></i>
                    </a>
                </div>
            @endif

            <div style="overflow-x:auto;margin-top:8px">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Skema</th>
                            <th>Jenis</th>
                            <th style="text-align:right">Pagu Maks.</th>
                            <th>Kuota</th>
                            <th>Anggota</th>
                            <th>TKT</th>
                            <th style="text-align:right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($call->schemes as $scheme)
                            <tr wire:key="open-call-{{ $call->id }}-scheme-{{ $scheme->id }}">
                                <td class="td-main">
                                    <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $scheme->code }}</code> {{ $scheme->name }}
                                    <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $scheme->duration_months }} bulan</div>
                                </td>
                                <td><span class="badge {{ $scheme->activity_type->badge() }}">{{ $scheme->activity_type->label() }}</span></td>
                                <td style="text-align:right;white-space:nowrap;font-weight:600;color:var(--text)">
                                    Rp {{ number_format($scheme->pivot->budget_limit, 0, ',', '.') }}
                                </td>
                                <td style="white-space:nowrap">{{ $scheme->pivot->quota ? $scheme->pivot->quota.' judul' : '—' }}</td>
                                <td style="white-space:nowrap">maks. {{ $scheme->max_members }}</td>
                                <td>
                                    @if ($scheme->requires_tkt)
                                        <span class="badge badge-accent">Wajib</span>
                                    @else
                                        <span class="badge badge-gray">Tidak</span>
                                    @endif
                                </td>
                                <td style="text-align:right">
                                    @if ($canPropose && ! $existing)
                                        <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px"
                                            wire:click="startProposal({{ $call->id }}, {{ $scheme->id }})">
                                            <i class="fa-solid fa-plus"></i>Ajukan
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card animate-fadeUp">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-door-closed"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada hibah yang menerima pengajuan</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">Pantau halaman ini atau pengumuman LPPM untuk jadwal pembukaan berikutnya.</p>
            </div>
        </div>
    @endforelse

    @if ($upcomingCalls->isNotEmpty())
        <div class="card animate-fadeUp d1">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-hourglass-start a-text"></i>Akan Dibuka</div>
            </div>
            <div style="padding:8px 0">
                @foreach ($upcomingCalls as $call)
                    @php $submission = $call->stage(GrantStage::Submission); @endphp
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 20px">
                        <div class="min-w-0">
                            <div style="font-size:13.5px;font-weight:600">{{ $call->name }}</div>
                            <div style="font-size:12px;color:var(--muted)">{{ $call->period->name }}</div>
                        </div>
                        <span class="badge badge-blue" style="white-space:nowrap">
                            Mulai {{ $submission->start_date->translatedFormat('d M Y') }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- ── Mulai proposal ── -->
    <x-form-modal model="showCreate" icon="fa-file-signature" title="Mulai Proposal Baru" max-width="520px"
        :subtitle="$selectedCall ? $selectedCall->name : null">
        <form wire:submit="createProposal" style="display:contents">
            <div class="modal-body">
                @if ($selectedCall && ($scheme = $selectedCall->schemes->firstWhere('id', $schemeId)))
                    <div class="alert alert-info">
                        <i class="fa-solid fa-layer-group a-text" style="margin-top:2px"></i>
                        <span>
                            Skema <strong style="color:var(--text)">{{ $scheme->code }} — {{ $scheme->name }}</strong>,
                            pagu maks. Rp {{ number_format($scheme->pivot->budget_limit, 0, ',', '.') }}.
                        </span>
                    </div>
                @endif
                <div>
                    <x-input-label for="new-title" value="Judul Proposal" />
                    <textarea wire:model="title" id="new-title" rows="3" class="f-input" style="resize:vertical"
                        placeholder="Tulis judul lengkap proposal..."></textarea>
                    <div class="f-hint">Proposal disimpan sebagai draft. Anda dapat melengkapinya hingga batas pengajuan.</div>
                    <x-input-error :messages="$errors->get('title')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showCreate', false)">Batal</button>
                <x-primary-button wire:loading.attr="disabled" wire:target="createProposal">
                    <i class="fa-solid fa-arrow-right"></i>Buat & Lengkapi
                </x-primary-button>
            </div>
        </form>
    </x-form-modal>
</div>
