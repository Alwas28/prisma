<?php

use App\Enums\BudgetCategory;
use App\Enums\MemberStatus;
use App\Enums\ProposalSection;
use App\Enums\ProposalStatus;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\TktAssessmentStatus;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\Role;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Detail Proposal', 'subtitle' => 'Proposal'])] #[Title('Detail Proposal')] class extends Component
{
    public Proposal $proposal;

    public function mount(): void
    {
        $this->authorize('view', $this->proposal);
    }

    /**
     * Anggota menerima atau menolak undangan selama proposal masih draft.
     */
    public function respond(bool $accept): void
    {
        $membership = $this->proposal->members()
            ->where('user_id', Auth::id())
            ->where('status', MemberStatus::Pending)
            ->firstOrFail();

        abort_unless($this->proposal->status->isEditable(), 403);

        $membership->update([
            'status' => $accept ? MemberStatus::Accepted : MemberStatus::Declined,
            'responded_at' => now(),
        ]);

        Audit::log('proposal.member_responded', $this->proposal, ($accept ? 'Menerima' : 'Menolak').' undangan anggota tim');
        Notifier::memberResponded($this->proposal, Auth::user(), $accept);

        $this->dispatch('toast', type: 'success', message: $accept
            ? 'Anda bergabung sebagai anggota tim.'
            : 'Undangan ditolak.');
    }

    public function with(): array
    {
        $this->proposal->load([
            'call.period', 'call.schemes', 'call.stages', 'scheme', 'leader',
            'members.user', 'sections', 'budgetItems', 'documents', 'verifications', 'tktAssessments',
            'reviewAssignments',
        ]);

        $viewer = Auth::user();
        $isTeam = $this->proposal->isLedBy($viewer) || $this->proposal->hasMember($viewer);
        $privileged = $viewer->isAdmin() || $viewer->hasRole(Role::PIMPINAN, Role::AUDITOR);
        $resultsVisible = $this->proposal->call->hasPublishedResults() && ($isTeam || $privileged)
            && in_array($this->proposal->status, [
                ProposalStatus::Approved, ProposalStatus::Rejected, ProposalStatus::Ongoing,
                ProposalStatus::FinalReport, ProposalStatus::Completed,
            ], true);

        return [
            'visibleStatus' => $this->proposal->statusFor($viewer),
            'resultsVisible' => $resultsVisible,
            'submittedReviews' => $this->proposal->reviewAssignments
                ->where('status', ReviewAssignmentStatus::Submitted)
                ->values(),
            'canOpenImplementation' => $resultsVisible && $this->proposal->status !== ProposalStatus::Rejected,
            'contents' => $this->proposal->sectionContents(),
            'tktAssessment' => $this->proposal->initialTktAssessment(),
            'myMembership' => $this->proposal->members->firstWhere('user_id', Auth::id()),
            'budgetGroups' => $this->proposal->budgetItems->groupBy(fn ($item) => $item->category->value),
            'budgetLimit' => $this->proposal->budgetLimit(),
            'budgetVersions' => $this->proposal->budgetVersions()->get(),
            'documentVersions' => $this->proposal->documentVersions()->get(),
            'activities' => Gate::allows('view-audit-log')
                ? AuditLog::query()
                    ->with('user')
                    ->where('auditable_type', $this->proposal->getMorphClass())
                    ->where('auditable_id', $this->proposal->id)
                    ->latest('id')
                    ->limit(30)
                    ->get()
                : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @if ($myMembership && $myMembership->status === MemberStatus::Pending && $proposal->status->isEditable())
        <div class="card animate-fadeUp" style="border-color:var(--ac);box-shadow:0 0 0 3px var(--ac-lt)">
            <div class="card-body" style="display:flex;flex-wrap:wrap;align-items:center;gap:14px;justify-content:space-between">
                <div style="display:flex;gap:12px;align-items:flex-start">
                    <div class="a-bg-lt a-text" style="width:40px;height:40px;border-radius:12px;display:grid;place-items:center;flex-shrink:0">
                        <i class="fa-solid fa-envelope-open-text"></i>
                    </div>
                    <div>
                        <div style="font-size:14px;font-weight:700">Undangan menjadi anggota tim</div>
                        <div style="font-size:12.5px;color:var(--sub)">
                            {{ $proposal->leader->name }} mengundang Anda dengan tugas: <strong style="color:var(--text)">{{ $myMembership->contribution }}</strong>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px">
                    <button type="button" class="btn btn-danger" wire:click="respond(false)" wire:confirm="Tolak undangan ini?">
                        <i class="fa-solid fa-xmark"></i>Tolak
                    </button>
                    <button type="button" class="btn btn-primary" wire:click="respond(true)">
                        <i class="fa-solid fa-check"></i>Bersedia Bergabung
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($proposal->status === ProposalStatus::Submitted && $proposal->isLedBy(auth()->user()))
        <div class="alert alert-success animate-fadeUp">
            <i class="fa-solid fa-circle-check" style="margin-top:2px"></i>
            <span>Proposal telah diajukan pada {{ $proposal->submitted_at->translatedFormat('d M Y H:i') }} dengan nomor <strong>{{ $proposal->code }}</strong>. Selanjutnya LPPM akan melakukan verifikasi administrasi.</span>
        </div>
    @endif

    @if ($proposal->verifications->isNotEmpty())
        @php $latestVerification = $proposal->verifications->first(); @endphp
        <div class="card animate-fadeUp">
            <div class="card-body" style="display:flex;gap:12px;align-items:flex-start">
                <div class="stat-icon {{ $latestVerification->result->badge() }}" style="width:40px;height:40px">
                    <i class="fa-solid {{ $latestVerification->result->icon() }}"></i>
                </div>
                <div class="min-w-0" style="flex:1">
                    <div style="font-size:14px;font-weight:700">Hasil Verifikasi Administrasi: {{ $latestVerification->result->label() }}</div>
                    <div style="font-size:12px;color:var(--muted)">{{ $latestVerification->created_at->translatedFormat('d M Y H:i') }}</div>
                    @if ($latestVerification->notes)
                        <div style="font-size:13px;color:var(--sub);margin-top:6px;white-space:pre-line">{{ $latestVerification->notes }}</div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if ($resultsVisible)
        <div class="card animate-fadeUp" style="border-color:{{ $proposal->status === ProposalStatus::Rejected ? 'rgba(239,68,68,.35)' : 'rgba(16,185,129,.4)' }}">
            <div class="card-header">
                <div class="card-title">
                    <i class="fa-solid {{ $proposal->status === ProposalStatus::Rejected ? 'fa-circle-xmark' : 'fa-award' }}" style="color:{{ $proposal->status === ProposalStatus::Rejected ? '#dc2626' : '#059669' }}"></i>
                    Hasil Seleksi: {{ $proposal->status === ProposalStatus::Rejected ? 'Tidak Didanai' : 'Didanai' }}
                </div>
                @if ($canOpenImplementation)
                    <a href="{{ route('proposals.implementation', $proposal) }}" wire:navigate class="btn btn-primary" style="padding:6px 12px;font-size:12px">
                        <i class="fa-solid fa-person-digging"></i>Pelaksanaan & Laporan
                    </a>
                @endif
            </div>
            <div class="card-body flex flex-col gap-3">
                <dl class="detail-grid">
                    @if ($proposal->approved_amount !== null)
                        <div><dt>Dana Disetujui</dt><dd>Rp {{ number_format((float) $proposal->approved_amount, 0, ',', '.') }}</dd></div>
                    @endif
                    <div><dt>Diumumkan</dt><dd>{{ $proposal->call->results_published_at->translatedFormat('d M Y') }}</dd></div>
                    @if ($proposal->averageReviewScore() !== null)
                        <div><dt>Rata-rata Nilai</dt><dd>{{ number_format($proposal->averageReviewScore(), 1, ',', '.') }} / {{ ReviewAssignment::maxTotal() }}</dd></div>
                    @endif
                </dl>
                @if ($proposal->decision_note)
                    <div style="font-size:13px"><strong>Catatan penetapan:</strong> <span style="color:var(--sub)">{{ $proposal->decision_note }}</span></div>
                @endif
                @foreach ($submittedReviews as $review)
                    <div class="check-row" style="align-items:flex-start">
                        <i class="fa-solid fa-user-secret" style="color:var(--muted)"></i>
                        <div class="min-w-0" style="flex:1">
                            <div style="font-size:13px;font-weight:600">
                                Reviewer {{ $loop->iteration }}
                                @if ($review->recommendation)
                                    <span class="badge {{ $review->recommendation->badge() }}" style="margin-left:4px">{{ $review->recommendation->label() }}</span>
                                @endif
                            </div>
                            @if ($review->general_comment)
                                <div style="font-size:12.5px;color:var(--sub);white-space:pre-line;margin-top:2px">{{ $review->general_comment }}</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- ── Identitas ── -->
    <div class="card animate-fadeUp">
        <div class="card-body">
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                @if ($proposal->code)
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $proposal->code }}</code>
                @endif
                <span class="badge {{ $visibleStatus->badge() }}"><i class="fa-solid {{ $visibleStatus->icon() }}" style="font-size:9px"></i>{{ $visibleStatus->label() }}</span>
                <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }} · {{ $proposal->scheme->name }}</span>
                <span class="badge badge-gray">{{ $proposal->call->name }}</span>
                @can('update', $proposal)
                    <a href="{{ route('proposals.edit', $proposal) }}" wire:navigate class="btn btn-primary" style="margin-left:auto;padding:6px 12px;font-size:12px">
                        <i class="fa-solid fa-pen"></i>Lanjutkan Mengisi
                    </a>
                @endcan
            </div>
            <h2 style="font-size:19px;font-weight:700;margin-top:10px;line-height:1.35">{{ $proposal->title }}</h2>
            @if ($proposal->summary)
                <p style="font-size:13.5px;color:var(--sub);margin-top:8px;line-height:1.7;white-space:pre-line">{{ $proposal->summary }}</p>
            @endif

            <dl class="detail-grid" style="margin-top:16px">
                <div><dt>Bidang Ilmu</dt><dd>{{ $proposal->field_of_study ?? '—' }}</dd></div>
                <div><dt>Kata Kunci</dt><dd>{{ $proposal->keywords ?? '—' }}</dd></div>
                <div><dt>Durasi</dt><dd>{{ $proposal->duration_months ? $proposal->duration_months.' bulan' : '—' }}</dd></div>
                <div><dt>Lokasi</dt><dd>{{ $proposal->location ?? '—' }}</dd></div>
                <div><dt>Mitra</dt><dd>{{ $proposal->partner ?? '—' }}</dd></div>
                @if ($proposal->scheme->requires_tkt)
                    <div><dt>TKT Awal → Target</dt><dd>{{ $proposal->tkt_initial ?? '—' }} → {{ $proposal->tkt_target ?? '—' }}</dd></div>
                @endif
            </dl>
        </div>
    </div>

    @if ($proposal->scheme->requires_tkt)
        <div class="card animate-fadeUp">
            <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between">
                <div style="display:flex;gap:12px;align-items:center">
                    <div class="stat-icon a-bg-lt a-text"><i class="fa-solid fa-gauge-high"></i></div>
                    <div>
                        <div style="font-size:14px;font-weight:700">Pengukuran TKT Awal</div>
                        @if ($tktAssessment)
                            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px">
                                <span class="badge {{ $tktAssessment->status->badge() }}">{{ $tktAssessment->status->label() }}</span>
                                <span class="badge badge-accent">Hitung: TKT {{ $tktAssessment->calculated_level ?? '—' }}</span>
                                @if ($tktAssessment->validated_level !== null)
                                    <span class="badge badge-green">Valid: TKT {{ $tktAssessment->validated_level }}</span>
                                @endif
                                <span class="badge badge-gray">Target: TKT {{ $proposal->tkt_target ?? '—' }}</span>
                            </div>
                        @else
                            <div style="font-size:12.5px;color:var(--muted)">Belum diisi.</div>
                        @endif
                    </div>
                </div>
                @if ($tktAssessment)
                    @php $canReviseTkt = $tktAssessment->status === TktAssessmentStatus::NeedsRevision && auth()->user()->can('update', $tktAssessment); @endphp
                    <a href="{{ route('proposals.tkt', $proposal) }}" wire:navigate class="btn {{ $canReviseTkt ? 'btn-primary' : 'btn-secondary' }}" style="padding:7px 14px;font-size:12.5px">
                        <i class="fa-solid {{ $canReviseTkt ? 'fa-pen' : 'fa-eye' }}"></i>{{ $canReviseTkt ? 'Revisi TKT' : 'Lihat Rincian' }}
                    </a>
                @endif
            </div>
        </div>
    @endif

    <div class="two-col animate-fadeUp d1">
        <!-- ── Substansi ── -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-align-left a-text"></i>Substansi</div>
            </div>
            <div class="card-body flex flex-col gap-5">
                @foreach (ProposalSection::cases() as $section)
                    <section>
                        <h3 style="font-size:13.5px;font-weight:700">{{ $section->label() }}</h3>
                        <p style="font-size:13px;color:var(--sub);margin-top:4px;line-height:1.7;white-space:pre-line">{{ $contents[$section->value] ?? '' ?: '—' }}</p>
                    </section>
                @endforeach
            </div>
        </div>

        <div class="flex flex-col gap-5">
            <!-- ── Tim ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-users a-text"></i>Tim Pengusul</div>
                </div>
                <div style="padding:8px 0">
                    <div class="member-row">
                        <x-user-avatar :user="$proposal->leader" class="a-grad member-avatar" />
                        <div class="min-w-0" style="flex:1">
                            <div style="font-size:13px;font-weight:600">{{ $proposal->leader->name }}</div>
                            <div style="font-size:11.5px;color:var(--muted)">NIDN {{ $proposal->leader->nidn ?? '—' }}</div>
                        </div>
                        <span class="badge badge-accent">Ketua</span>
                    </div>
                    @foreach ($proposal->members as $member)
                        <div class="member-row">
                            <x-user-avatar :user="$member->user" class="a-bg-lt a-text member-avatar" />
                            <div class="min-w-0" style="flex:1">
                                <div style="font-size:13px;font-weight:600">{{ $member->user->name }}</div>
                                <div style="font-size:11.5px;color:var(--muted)">{{ $member->contribution }}</div>
                            </div>
                            <span class="badge {{ $member->status->badge() }}">{{ $member->status->label() }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- ── Dokumen ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-paperclip a-text"></i>Dokumen</div>
                </div>
                <div style="padding:8px 0">
                    @forelse ($proposal->documents as $document)
                        <a href="{{ route('proposals.documents.download', [$proposal, $document]) }}" class="document-row" style="text-decoration:none;color:inherit">
                            <div class="document-icon is-uploaded"><i class="fa-solid fa-file-pdf"></i></div>
                            <div class="min-w-0" style="flex:1">
                                <div style="font-size:13px;font-weight:600">{{ $document->type->label() }}</div>
                                <div style="font-size:11.5px;color:var(--muted)" class="truncate">{{ $document->original_name }}</div>
                            </div>
                            <i class="fa-solid fa-download" style="color:var(--muted)"></i>
                        </a>
                    @empty
                        <div style="padding:16px 20px;font-size:13px;color:var(--muted)">Belum ada dokumen.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- ── RAB ── -->
    <div class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-coins a-text"></i>Rencana Anggaran Biaya</div>
            <span style="font-size:13px;font-weight:700">
                Rp {{ number_format($proposal->budgetTotal(), 0, ',', '.') }}
                @if ($budgetLimit)
                    <span style="font-weight:400;color:var(--muted)">/ pagu Rp {{ number_format($budgetLimit, 0, ',', '.') }}</span>
                @endif
            </span>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Uraian</th>
                        <th style="text-align:right">Volume</th>
                        <th style="text-align:right">Harga Satuan</th>
                        <th style="text-align:right">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($budgetGroups as $categoryValue => $items)
                        <tr style="background:var(--surface2)">
                            <td colspan="4" style="font-size:11.5px;font-weight:700;color:var(--text)">{{ BudgetCategory::from($categoryValue)->label() }}</td>
                        </tr>
                        @foreach ($items as $item)
                            <tr>
                                <td class="td-main">{{ $item->description }}</td>
                                <td style="text-align:right;white-space:nowrap">{{ rtrim(rtrim(number_format((float) $item->volume, 2, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                                <td style="text-align:right;white-space:nowrap">Rp {{ number_format((float) $item->unit_cost, 0, ',', '.') }}</td>
                                <td style="text-align:right;white-space:nowrap;font-weight:600;color:var(--text)">Rp {{ number_format($item->total(), 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="4" class="text-center" style="padding:24px">Belum ada komponen biaya.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($budgetVersions->isNotEmpty() || $documentVersions->isNotEmpty())
        <!-- ── Riwayat versi RAB & dokumen ── -->
        <div class="card animate-fadeUp d3">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-code-branch a-text"></i>Riwayat Versi</div>
            </div>
            @if ($budgetVersions->isNotEmpty())
                <div style="overflow-x:auto">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Versi RAB</th>
                                <th>Perubahan dari versi sebelumnya</th>
                                <th style="text-align:right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($budgetVersions as $index => $budgetVersion)
                                @php $changes = $budgetVersion->changesFrom($budgetVersions[$index + 1] ?? null); @endphp
                                <tr wire:key="budget-version-{{ $budgetVersion->id }}" x-data="{ open: false }">
                                    <td class="td-main" style="min-width:200px">
                                        v{{ $budgetVersion->version }} · {{ $budgetVersion->label }}
                                        <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $budgetVersion->created_at->translatedFormat('d M Y H:i') }}</div>
                                        <button type="button" class="link" style="font-size:11.5px" x-on:click="open = ! open">
                                            <span x-text="open ? 'Sembunyikan rincian' : 'Lihat rincian'">Lihat rincian</span>
                                        </button>
                                        <div x-show="open" x-cloak style="margin-top:6px;font-weight:400">
                                            @foreach ($budgetVersion->items as $item)
                                                <div style="display:flex;justify-content:space-between;gap:12px;font-size:12px;padding:3px 0;border-bottom:1px dashed var(--border)">
                                                    <span class="min-w-0">{{ $item['description'] }} <span style="color:var(--muted)">({{ rtrim(rtrim(number_format($item['volume'], 2, ',', '.'), '0'), ',') }} {{ $item['unit'] }})</span></span>
                                                    <span style="white-space:nowrap">Rp {{ number_format($item['total'], 0, ',', '.') }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td style="font-size:12.5px">
                                        @if ($index === $budgetVersions->count() - 1)
                                            <span style="color:var(--muted)">Versi pertama ({{ $changes['added'] }} komponen)</span>
                                        @else
                                            @foreach (['added' => 'ditambah', 'removed' => 'dihapus', 'changed' => 'diubah'] as $key => $label)
                                                @if ($changes[$key])
                                                    <span class="badge badge-gray" style="margin:0 4px 4px 0">{{ $changes[$key] }} {{ $label }}</span>
                                                @endif
                                            @endforeach
                                            @if ($changes['added'] + $changes['removed'] + $changes['changed'] === 0)
                                                <span style="color:var(--muted)">Tidak ada perubahan komponen</span>
                                            @endif
                                            @if (abs($changes['delta']) > 0.009)
                                                <div style="font-size:11.5px;color:{{ $changes['delta'] > 0 ? '#d97706' : '#059669' }}">
                                                    {{ $changes['delta'] > 0 ? '+' : '−' }}Rp {{ number_format(abs($changes['delta']), 0, ',', '.') }}
                                                </div>
                                            @endif
                                        @endif
                                    </td>
                                    <td style="text-align:right;white-space:nowrap;font-weight:600">Rp {{ number_format((float) $budgetVersion->total, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($documentVersions->isNotEmpty())
                <div class="card-body" style="display:flex;flex-direction:column;gap:8px;border-top:1px solid var(--border)">
                    <div style="font-size:12.5px;font-weight:700">Dokumen yang diganti</div>
                    @foreach ($documentVersions as $documentVersion)
                        <a href="{{ route('proposals.documents.version', [$proposal, $documentVersion]) }}" wire:key="document-version-{{ $documentVersion->id }}"
                            class="document-row" style="text-decoration:none;color:inherit">
                            <span class="document-icon"><i class="fa-solid fa-file-pdf"></i></span>
                            <span class="min-w-0" style="flex:1">
                                <span style="display:block;font-size:13px;font-weight:600">{{ $documentVersion->type->label() }}</span>
                                <span style="display:block;font-size:11.5px;color:var(--muted)">
                                    {{ $documentVersion->original_name }} · diunggah {{ $documentVersion->uploaded_at?->translatedFormat('d M Y') ?? '—' }} · diganti {{ $documentVersion->replaced_at->translatedFormat('d M Y H:i') }}
                                </span>
                            </span>
                            <i class="fa-solid fa-download" style="color:var(--muted)"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    @if ($activities !== null)
        <!-- ── Riwayat aktivitas (audit trail) ── -->
        <div class="card animate-fadeUp d3">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-clock-rotate-left a-text"></i>Riwayat Aktivitas</div>
                <a href="{{ route('audit.index', ['q' => $proposal->code ?? $proposal->title]) }}" wire:navigate class="link" style="font-size:12.5px">Buka Audit Log</a>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:10px">
                @forelse ($activities as $activity)
                    <div wire:key="activity-{{ $activity->id }}" style="display:flex;gap:12px;align-items:flex-start;font-size:13px">
                        <div style="width:118px;flex-shrink:0;font-size:11.5px;color:var(--muted)">{{ $activity->created_at->translatedFormat('d M Y H:i') }}</div>
                        <div class="min-w-0">
                            <div>{{ $activity->description }}</div>
                            <div style="font-size:11.5px;color:var(--muted)">{{ $activity->user?->name ?? 'Sistem' }} · {{ $activity->categoryLabel() }}</div>
                        </div>
                    </div>
                @empty
                    <div style="font-size:13px;color:var(--muted)">Belum ada aktivitas tercatat.</div>
                @endforelse
            </div>
        </div>
    @endif
</div>
