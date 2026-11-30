<?php

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Enums\VerificationResult;
use App\Models\Proposal;
use App\Models\ProposalVerification;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\ProposalReadiness;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Lembar Verifikasi', 'subtitle' => 'Verifikasi Proposal'])] #[Title('Lembar Verifikasi')] class extends Component
{
    public Proposal $proposal;

    /**
     * @var array<string, bool>
     */
    public array $checklist = [];

    public string $result = '';

    public string $notes = '';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');

        $this->checklist = array_fill_keys(array_keys(ProposalVerification::CHECKLIST), false);
    }

    public function verify(): void
    {
        $this->authorize('verify', $this->proposal);

        $validated = $this->validate([
            'checklist' => ['array'],
            'checklist.*' => ['boolean'],
            'result' => ['required', Rule::enum(VerificationResult::class)],
            'notes' => [Rule::requiredIf($this->result !== VerificationResult::Eligible->value), 'nullable', 'string', 'max:3000'],
        ], [
            'result.required' => 'Pilih hasil verifikasi.',
            'notes.required' => 'Catatan wajib diisi bila proposal perlu perbaikan atau tidak memenuhi syarat.',
        ]);

        $result = VerificationResult::from($validated['result']);

        if ($result === VerificationResult::Eligible && in_array(false, $this->checklist, true)) {
            $this->addError('result', 'Semua butir pemeriksaan harus terpenuhi untuk hasil "Memenuhi Syarat".');

            return;
        }

        DB::transaction(function () use ($result, $validated) {
            $this->proposal->verifications()->create([
                'verifier_id' => Auth::id(),
                'result' => $result,
                'checklist' => $this->checklist,
                'notes' => $validated['notes'] ?: null,
            ]);

            $this->proposal->forceFill(['status' => $result->resultingStatus()])->save();
        });

        Audit::log('verification.decided', $this->proposal, "Verifikasi administrasi {$this->proposal->code}: {$result->label()}", array_filter(['catatan' => $validated['notes'] ?: null]));
        Notifier::verificationDecided($this->proposal, $result, $validated['notes'] ?: null);

        session()->flash('toast', ['type' => 'success', 'message' => "Proposal {$this->proposal->code}: {$result->label()}."]);
        $this->redirectRoute('admin.verifications', navigate: true);
    }

    public function with(): array
    {
        $this->proposal->load([
            'call.period', 'call.stages', 'call.schemes', 'scheme', 'leader',
            'members.user', 'sections', 'budgetItems', 'documents', 'verifications.verifier',
        ]);

        $issues = ProposalReadiness::issues($this->proposal);
        unset($issues['ajukan']);

        return [
            'automaticIssues' => $issues,
            'steps' => ProposalReadiness::steps($this->proposal),
            'checklistItems' => ProposalVerification::CHECKLIST,
            'results' => VerificationResult::cases(),
            'canVerify' => Auth::user()->can('verify', $this->proposal),
            'verificationStage' => $this->proposal->call->stage(GrantStage::AdministrativeCheck),
            'budgetLimit' => $this->proposal->budgetLimit(),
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
                <div style="font-size:17px;font-weight:700;margin-top:8px;line-height:1.35">{{ $proposal->title }}</div>
                <div style="font-size:12.5px;color:var(--muted);margin-top:4px">
                    {{ $proposal->leader->name }} (NIDN {{ $proposal->leader->nidn ?? '—' }}) · {{ $proposal->call->name }}
                    · diajukan {{ $proposal->submitted_at?->translatedFormat('d M Y H:i') }}
                </div>
            </div>
            <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                <i class="fa-solid fa-file-lines"></i>Detail Lengkap
            </a>
        </div>
    </div>

    <div class="verify-layout animate-fadeUp d1">
        <div class="flex flex-col gap-5">
            <!-- ── Pemeriksaan otomatis ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-robot a-text"></i>Pemeriksaan Otomatis Sistem</div>
                </div>
                <div class="card-body flex flex-col gap-2">
                    @foreach ($automaticIssues as $key => $stepIssues)
                        <div class="check-row {{ $stepIssues ? 'has-issue' : '' }}">
                            <i class="fa-solid {{ $stepIssues ? 'fa-circle-exclamation' : 'fa-circle-check' }}"></i>
                            <div class="min-w-0" style="flex:1">
                                <div style="font-size:13px;font-weight:600">{{ $steps[$key][0] }}</div>
                                @forelse ($stepIssues as $issue)
                                    <div style="font-size:12px;color:var(--sub)">{{ $issue }}</div>
                                @empty
                                    <div style="font-size:12px;color:var(--muted)">Sesuai</div>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                    <div class="f-hint">Pemeriksaan otomatis membantu, namun keputusan tetap ditetapkan oleh verifikator.</div>
                </div>
            </div>

            <!-- ── Ringkasan tim, RAB, dokumen ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-list a-text"></i>Ringkasan Administrasi</div>
                </div>
                <div class="card-body">
                    <dl class="detail-grid">
                        <div><dt>Anggota</dt><dd>{{ $proposal->members->count() }} / maks. {{ $proposal->scheme->max_members }}</dd></div>
                        <div><dt>Total RAB</dt><dd>Rp {{ number_format($proposal->budgetTotal(), 0, ',', '.') }}</dd></div>
                        <div><dt>Pagu Maks.</dt><dd>{{ $budgetLimit ? 'Rp '.number_format($budgetLimit, 0, ',', '.') : '—' }}</dd></div>
                        <div><dt>Durasi</dt><dd>{{ $proposal->duration_months }} bulan</dd></div>
                    </dl>
                </div>
                <div style="border-top:1px solid var(--border)">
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
                <div style="border-top:1px solid var(--border)">
                    @forelse ($proposal->documents as $document)
                        <a href="{{ route('proposals.documents.download', [$proposal, $document]) }}" class="document-row" style="text-decoration:none;color:inherit">
                            <div class="document-icon is-uploaded"><i class="fa-solid fa-file-pdf"></i></div>
                            <div class="min-w-0" style="flex:1">
                                <div style="font-size:13px;font-weight:600">{{ $document->type->label() }}</div>
                                <div style="font-size:11.5px;color:var(--muted)" class="truncate">{{ $document->original_name }} · {{ number_format($document->size / 1024, 0, ',', '.') }} KB</div>
                            </div>
                            <i class="fa-solid fa-download" style="color:var(--muted)"></i>
                        </a>
                    @empty
                        <div style="padding:16px 20px;font-size:13px;color:var(--muted)">Tidak ada dokumen.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-5">
            <!-- ── Form verifikasi ── -->
            <div class="card" style="position:sticky;top:90px">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-clipboard-check a-text"></i>Hasil Verifikasi</div>
                </div>

                @if (! $canVerify)
                    <div class="card-body">
                        <div class="alert alert-info">
                            <i class="fa-solid fa-lock" style="margin-top:2px"></i>
                            <span>
                                @if ($proposal->status !== ProposalStatus::Submitted)
                                    Proposal ini tidak sedang menunggu verifikasi.
                                @elseif (! $verificationStage)
                                    Tahap verifikasi administrasi belum dijadwalkan pada pembukaan ini.
                                @else
                                    Verifikasi hanya dapat dilakukan pada
                                    {{ $verificationStage->start_date->translatedFormat('d M Y') }} – {{ $verificationStage->end_date->translatedFormat('d M Y') }}.
                                @endif
                            </span>
                        </div>
                    </div>
                @else
                    <form wire:submit="verify" wire:confirm="Simpan hasil verifikasi? Keputusan akan langsung mengubah status proposal." class="card-body flex flex-col gap-4">
                        <div>
                            <x-input-label value="Butir Pemeriksaan" />
                            <div class="flex flex-col gap-2">
                                @foreach ($checklistItems as $key => $label)
                                    <label class="flex items-start gap-2 cursor-pointer" style="font-size:13px;color:var(--sub)">
                                        <input type="checkbox" class="f-check" style="margin-top:2px" wire:model="checklist.{{ $key }}">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <x-input-label value="Keputusan" />
                            <div class="flex flex-col gap-2">
                                @foreach ($results as $resultCase)
                                    <label class="scheme-option" style="align-items:flex-start">
                                        <input type="radio" name="result" class="f-check" style="border-radius:50%;margin-top:2px" value="{{ $resultCase->value }}" wire:model="result">
                                        <span>
                                            <span style="display:block;font-size:13px;font-weight:600">{{ $resultCase->label() }}</span>
                                            <span style="display:block;font-size:11.5px;color:var(--muted)">{{ $resultCase->description() }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('result')" />
                        </div>

                        <div>
                            <x-input-label for="verify-notes" value="Catatan untuk Pengusul" />
                            <textarea wire:model="notes" id="verify-notes" rows="4" class="f-input" style="resize:vertical"
                                placeholder="Wajib diisi bila perlu perbaikan atau tidak memenuhi syarat"></textarea>
                            <x-input-error :messages="$errors->get('notes')" />
                        </div>

                        <x-primary-button wire:loading.attr="disabled" wire:target="verify">
                            <i class="fa-solid fa-check"></i>Simpan Hasil Verifikasi
                        </x-primary-button>
                    </form>
                @endif
            </div>

            <!-- ── Riwayat ── -->
            @if ($proposal->verifications->isNotEmpty())
                <div class="card">
                    <div class="card-header">
                        <div class="card-title"><i class="fa-solid fa-clock-rotate-left a-text"></i>Riwayat Verifikasi</div>
                    </div>
                    <div style="padding:8px 0">
                        @foreach ($proposal->verifications as $verification)
                            <div style="padding:10px 20px;border-bottom:1px solid var(--border)">
                                <div style="display:flex;justify-content:space-between;gap:8px">
                                    <span class="badge {{ $verification->result->badge() }}">{{ $verification->result->label() }}</span>
                                    <span style="font-size:11.5px;color:var(--muted)">{{ $verification->created_at->translatedFormat('d M Y H:i') }}</span>
                                </div>
                                <div style="font-size:12px;color:var(--muted);margin-top:4px">oleh {{ $verification->verifier->name }}</div>
                                @if ($verification->notes)
                                    <div style="font-size:12.5px;color:var(--sub);margin-top:4px;white-space:pre-line">{{ $verification->notes }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
