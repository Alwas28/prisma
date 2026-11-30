<?php

use App\Enums\GrantStage;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\ReviewRecommendation;
use App\Enums\TktAssessmentStage;
use App\Models\ReviewAssignment;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Lembar Penilaian', 'subtitle' => 'Reviewer'])] #[Title('Lembar Penilaian')] class extends Component
{
    public ReviewAssignment $assignment;

    public string $conflict = '';

    public string $conflictNote = '';

    /**
     * @var array<int|string, string>  [review_score_id => skor]
     */
    public array $scores = [];

    /**
     * @var array<int|string, string>  [review_score_id => komentar]
     */
    public array $comments = [];

    public string $generalComment = '';

    public string $recommendation = '';

    public string $recommendedAmount = '';

    public function mount(): void
    {
        $this->authorize('view', $this->assignment);
        $this->ensureScoreRows();
        $this->fillForm();
    }

    /**
     * Salin kriteria rubrik skema (nama + bobot) ke lembar penilaian saat pertama dibuka.
     */
    protected function ensureScoreRows(): void
    {
        $scheme = $this->assignment->proposal->scheme;

        if ($this->assignment->status !== ReviewAssignmentStatus::InProgress
            || $this->assignment->scores()->exists()
            || ! $scheme->hasValidRubric()) {
            return;
        }

        foreach ($scheme->criteria as $criterion) {
            $this->assignment->scores()->create([
                'review_criterion_id' => $criterion->id,
                'criterion_name' => $criterion->name,
                'weight' => $criterion->weight,
            ]);
        }
    }

    protected function fillForm(): void
    {
        foreach ($this->assignment->scores()->get() as $score) {
            $this->scores[$score->id] = (string) ($score->score ?? '');
            $this->comments[$score->id] = $score->comment ?? '';
        }

        $this->generalComment = $this->assignment->general_comment ?? '';
        $this->recommendation = $this->assignment->recommendation?->value ?? '';
        $this->recommendedAmount = $this->assignment->recommended_amount !== null ? (string) (int) $this->assignment->recommended_amount : '';
    }

    public function declare(): void
    {
        $this->authorize('declare', $this->assignment);

        $this->validate([
            'conflict' => ['required', Rule::in(['tidak', 'ada'])],
            'conflictNote' => ['required_if:conflict,ada', 'nullable', 'string', 'max:1000'],
        ], [
            'conflict.required' => 'Pilih pernyataan konflik kepentingan.',
            'conflictNote.required_if' => 'Jelaskan bentuk konflik kepentingan.',
        ]);

        $this->assignment->forceFill([
            'status' => $this->conflict === 'ada' ? ReviewAssignmentStatus::Conflict : ReviewAssignmentStatus::InProgress,
            'conflict_note' => $this->conflict === 'ada' ? $this->conflictNote : null,
            'declared_at' => now(),
        ])->save();

        Audit::log('review.declared', $this->assignment->proposal, ($this->conflict === 'ada' ? 'Reviewer menyatakan konflik kepentingan pada ' : 'Reviewer menyatakan bebas konflik pada ').$this->assignment->proposal->code,
            array_filter(['catatan' => $this->conflict === 'ada' ? $this->conflictNote : null]));

        if ($this->conflict === 'ada') {
            Notifier::conflictDeclared($this->assignment);
        }

        $this->ensureScoreRows();
        $this->fillForm();

        $this->dispatch('toast', type: 'success', message: $this->conflict === 'ada'
            ? 'Konflik kepentingan dicatat. Admin LPPM akan menugaskan reviewer lain.'
            : 'Terima kasih. Silakan mulai menilai proposal.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function scoreRules(bool $final): array
    {
        $presence = $final ? 'required' : 'nullable';
        $budgetLimit = $this->assignment->proposal->budgetLimit();

        $rules = [
            'generalComment' => [$presence, 'string', 'max:5000'],
            'recommendation' => [$presence, Rule::enum(ReviewRecommendation::class)],
            'recommendedAmount' => [
                $final && $this->recommendation !== ReviewRecommendation::DoNotFund->value ? 'required' : 'nullable',
                'numeric', 'min:0', ...($budgetLimit ? ['max:'.$budgetLimit] : []),
            ],
        ];

        foreach (array_keys($this->scores) as $scoreId) {
            $rules["scores.{$scoreId}"] = [$presence, Rule::in(array_keys(ReviewAssignment::SCORE_SCALE))];
            $rules["comments.{$scoreId}"] = [$final ? 'required' : 'nullable', 'string', 'max:2000'];
        }

        return $rules;
    }

    protected function persist(bool $final): void
    {
        $this->authorize('score', $this->assignment);

        $this->validate($this->scoreRules($final), [
            'scores.*.required' => 'Pilih skor.',
            'scores.*.in' => 'Skor tidak valid.',
            'comments.*.required' => 'Komentar wajib diisi.',
            'recommendedAmount.max' => 'Usulan dana tidak boleh melebihi pagu skema.',
        ], [
            'generalComment' => 'komentar umum',
            'recommendation' => 'rekomendasi',
            'recommendedAmount' => 'usulan dana',
        ]);

        DB::transaction(function () use ($final) {
            foreach ($this->assignment->scores()->get() as $score) {
                $score->update([
                    'score' => ($this->scores[$score->id] ?? '') === '' ? null : (int) $this->scores[$score->id],
                    'comment' => trim($this->comments[$score->id] ?? '') ?: null,
                ]);
            }

            $this->assignment->load('scores');

            $this->assignment->forceFill([
                'general_comment' => trim($this->generalComment) ?: null,
                'recommendation' => $this->recommendation ?: null,
                'recommended_amount' => $this->recommendation === ReviewRecommendation::DoNotFund->value || $this->recommendedAmount === ''
                    ? null
                    : $this->recommendedAmount,
                'total_score' => $this->assignment->calculateTotal(),
                ...($final ? ['status' => ReviewAssignmentStatus::Submitted, 'submitted_at' => now()] : []),
            ])->save();
        });
    }

    public function saveDraft(): void
    {
        $this->persist(final: false);
        $this->dispatch('toast', type: 'success', message: 'Draft penilaian tersimpan.');
    }

    public function submit(): void
    {
        $this->persist(final: true);

        Audit::log('review.submitted', $this->assignment->proposal, "Mengirim penilaian {$this->assignment->proposal->code}", [
            'nilai' => (float) $this->assignment->total_score,
            'rekomendasi' => $this->assignment->recommendation?->label(),
        ]);
        Notifier::reviewSubmitted($this->assignment);

        session()->flash('toast', ['type' => 'success', 'message' => 'Penilaian terkirim dan terkunci.']);
        $this->redirectRoute('reviews.index', navigate: true);
    }

    public function with(): array
    {
        $this->assignment->load([
            'proposal.scheme.criteria', 'proposal.call.stages', 'proposal.call.schemes', 'proposal.leader',
            'proposal.members.user', 'proposal.documents', 'proposal.budgetItems', 'scores',
            'proposal.tktAssessments' => fn ($query) => $query->where('stage', TktAssessmentStage::Initial),
        ]);

        $proposal = $this->assignment->proposal;
        $liveTotal = $this->assignment->scores->sum(fn ($score) => (int) ($this->scores[$score->id] ?? 0) * $score->weight);

        return [
            'proposal' => $proposal,
            'canScore' => Auth::user()->can('score', $this->assignment),
            'canDeclare' => Auth::user()->can('declare', $this->assignment),
            'reviewStage' => $proposal->call->stage(GrantStage::Review),
            'scale' => ReviewAssignment::SCORE_SCALE,
            'maxTotal' => ReviewAssignment::maxTotal(),
            'liveTotal' => $liveTotal,
            'recommendations' => ReviewRecommendation::cases(),
            'budgetLimit' => $proposal->budgetLimit(),
            'tkt' => $proposal->tktAssessments->first(),
            'hasAccess' => $this->assignment->grantsProposalAccess(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <!-- ── Identitas proposal (terbatas sebelum deklarasi) ── -->
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:flex-start">
            <div class="min-w-0" style="flex:1">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $proposal->code }}</code>
                    <span class="badge {{ $assignment->status->badge() }}">{{ $assignment->status->label() }}</span>
                    <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }} · {{ $proposal->scheme->name }}</span>
                </div>
                <div style="font-size:16px;font-weight:700;margin-top:6px">{{ $proposal->title }}</div>
                <div style="font-size:12.5px;color:var(--muted)">
                    Tim: {{ $proposal->leader->name }} (ketua){{ $proposal->members->isNotEmpty() ? ', '.$proposal->members->map(fn ($member) => $member->user->name)->implode(', ') : '' }}
                </div>
            </div>
            @if ($hasAccess)
                <div style="display:flex;gap:16px;align-items:center">
                    <div style="text-align:center">
                        <div style="font-size:11px;color:var(--muted)">Nilai sementara</div>
                        <div style="font-size:28px;font-weight:700" class="a-text">{{ $liveTotal }}</div>
                        <div style="font-size:11px;color:var(--muted)">maks. {{ $maxTotal }}</div>
                    </div>
                    <a href="{{ route('proposals.show', $proposal) }}" target="_blank" class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                        <i class="fa-solid fa-up-right-from-square"></i>Baca Proposal
                    </a>
                </div>
            @endif
        </div>
    </div>

    @if ($assignment->status === ReviewAssignmentStatus::Assigned)
        <!-- ── Deklarasi konflik ── -->
        <div class="card animate-fadeUp d1">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-scale-balanced a-text"></i>Deklarasi Konflik Kepentingan</div>
            </div>
            @if ($canDeclare)
                <form wire:submit="declare" class="card-body flex flex-col gap-3">
                    <p style="font-size:13px;color:var(--sub)">
                        Sebelum membaca isi proposal, nyatakan apakah Anda memiliki konflik kepentingan dengan tim pengusul
                        (hubungan keluarga, satu tim penelitian aktif, pembimbing–mahasiswa, atau kepentingan finansial).
                    </p>
                    <label class="scheme-option" style="align-items:flex-start">
                        <input type="radio" class="f-check" style="border-radius:50%;margin-top:2px" value="tidak" wire:model.live="conflict">
                        <span><span style="display:block;font-size:13px;font-weight:600">Saya tidak memiliki konflik kepentingan</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted)">Saya akan menilai secara objektif dan menjaga kerahasiaan proposal.</span></span>
                    </label>
                    <label class="scheme-option" style="align-items:flex-start">
                        <input type="radio" class="f-check" style="border-radius:50%;margin-top:2px" value="ada" wire:model.live="conflict">
                        <span><span style="display:block;font-size:13px;font-weight:600">Saya memiliki konflik kepentingan</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted)">Penugasan akan dialihkan ke reviewer lain.</span></span>
                    </label>
                    <x-input-error :messages="$errors->get('conflict')" />
                    @if ($conflict === 'ada')
                        <div>
                            <x-input-label for="conflict-note" value="Jelaskan konflik kepentingan" />
                            <textarea wire:model="conflictNote" id="conflict-note" rows="3" class="f-input" style="resize:vertical"></textarea>
                            <x-input-error :messages="$errors->get('conflictNote')" />
                        </div>
                    @endif
                    <x-primary-button style="align-self:flex-end"><i class="fa-solid fa-check"></i>Kirim Pernyataan</x-primary-button>
                </form>
            @else
                <div class="card-body"><div class="alert alert-info"><i class="fa-solid fa-lock" style="margin-top:2px"></i><span>Hanya reviewer yang ditugaskan yang dapat membuat pernyataan.</span></div></div>
            @endif
        </div>
    @elseif ($assignment->status === ReviewAssignmentStatus::Conflict)
        <div class="alert alert-info animate-fadeUp">
            <i class="fa-solid fa-triangle-exclamation" style="margin-top:2px;color:#dc2626"></i>
            <span>Anda menyatakan konflik kepentingan: {{ $assignment->conflict_note }}. Tidak ada tindakan lebih lanjut.</span>
        </div>
    @else
        @if ($assignment->reopen_reason && $assignment->status === ReviewAssignmentStatus::InProgress)
            <div class="alert animate-fadeUp" style="background:rgba(245,158,11,.08);border-color:rgba(245,158,11,.35);color:var(--sub)">
                <i class="fa-solid fa-lock-open" style="margin-top:2px;color:#d97706"></i>
                <span><strong style="color:var(--text)">Penilaian dibuka kembali oleh LPPM:</strong> {{ $assignment->reopen_reason }}</span>
            </div>
        @endif

        <!-- ── Ringkasan pendukung ── -->
        <div class="card card-body animate-fadeUp d1">
            <dl class="detail-grid">
                <div><dt>Total RAB</dt><dd>Rp {{ number_format($proposal->budgetTotal(), 0, ',', '.') }}</dd></div>
                <div><dt>Pagu Skema</dt><dd>{{ $budgetLimit ? 'Rp '.number_format($budgetLimit, 0, ',', '.') : '—' }}</dd></div>
                <div><dt>Durasi</dt><dd>{{ $proposal->duration_months }} bulan</dd></div>
                @if ($tkt)
                    <div><dt>TKT Awal → Target</dt><dd>{{ $tkt->validated_level ?? $tkt->calculated_level ?? '—' }}{{ $tkt->validated_level !== null ? ' (valid)' : '' }} → {{ $proposal->tkt_target ?? '—' }}</dd></div>
                @endif
                <div><dt>Dokumen</dt><dd>
                    @foreach ($proposal->documents as $document)
                        <a href="{{ route('proposals.documents.download', [$proposal, $document]) }}" class="link" style="display:block;font-size:12.5px">{{ $document->type->label() }}</a>
                    @endforeach
                </dd></div>
            </dl>
        </div>

        @if ($assignment->scores->isEmpty())
            <div class="alert alert-info animate-fadeUp"><i class="fa-solid fa-circle-info" style="margin-top:2px"></i><span>Rubrik penilaian skema ini belum siap. Hubungi Admin LPPM.</span></div>
        @else
            <!-- ── Form penilaian ── -->
            <form wire:submit="submit" wire:confirm="Kirim penilaian? Setelah dikirim, penilaian terkunci dan hanya dapat dibuka kembali oleh LPPM." class="card animate-fadeUp d2">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-pen-to-square a-text"></i>Penilaian Substansi</div>
                    <span style="font-size:11.5px;color:var(--muted)">{{ collect($scale)->map(fn ($label, $value) => "{$value} {$label}")->implode(' · ') }}</span>
                </div>

                @if (! $canScore && $assignment->status === ReviewAssignmentStatus::InProgress)
                    <div class="card-body" style="padding-bottom:0">
                        <div class="alert alert-info"><i class="fa-solid fa-lock" style="margin-top:2px"></i>
                            <span>Penilaian hanya dapat diisi selama tahap penilaian
                                @if ($reviewStage) ({{ $reviewStage->start_date->translatedFormat('d M Y') }} – {{ $reviewStage->end_date->translatedFormat('d M Y') }}) @endif.</span>
                        </div>
                    </div>
                @endif

                <fieldset @disabled(! $canScore)>
                    @foreach ($assignment->scores as $score)
                        <div class="indicator-row" style="align-items:flex-start;flex-wrap:wrap" wire:key="score-{{ $score->id }}">
                            <span class="indicator-number">{{ $score->weight }}%</span>
                            <div class="min-w-0" style="flex:1;min-width:240px">
                                <div style="font-size:13.5px;font-weight:600">{{ $score->criterion_name }}</div>
                                @if ($score->criterion?->description)
                                    <div style="font-size:11.5px;color:var(--muted)">{{ $score->criterion->description }}</div>
                                @endif
                                <textarea wire:model="comments.{{ $score->id }}" rows="2" class="f-input" style="resize:vertical;margin-top:6px"
                                    placeholder="Komentar dan justifikasi skor"></textarea>
                                <x-input-error :messages="$errors->get('comments.'.$score->id)" />
                            </div>
                            <div style="width:150px">
                                <select wire:model.live="scores.{{ $score->id }}" class="f-input" aria-label="Skor {{ $score->criterion_name }}">
                                    <option value="">— Skor —</option>
                                    @foreach ($scale as $value => $label)
                                        <option value="{{ $value }}">{{ $value }} · {{ $label }}</option>
                                    @endforeach
                                </select>
                                <div style="font-size:11.5px;color:var(--muted);margin-top:4px;text-align:right">
                                    Nilai: <strong style="color:var(--text)">{{ (int) ($scores[$score->id] ?? 0) * $score->weight }}</strong>
                                </div>
                                <x-input-error :messages="$errors->get('scores.'.$score->id)" />
                            </div>
                        </div>
                    @endforeach

                    <div class="card-body flex flex-col gap-4" style="border-top:1px solid var(--border)">
                        <div>
                            <x-input-label value="Rekomendasi" />
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                @foreach ($recommendations as $recommendationCase)
                                    <label class="scheme-option">
                                        <input type="radio" class="f-check" style="border-radius:50%" value="{{ $recommendationCase->value }}" wire:model.live="recommendation">
                                        <span style="font-size:13px;font-weight:600">{{ $recommendationCase->label() }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('recommendation')" />
                        </div>
                        @if ($recommendation !== ReviewRecommendation::DoNotFund->value)
                            <div style="max-width:320px">
                                <x-input-label for="recommended-amount" value="Usulan Dana (Rp)" />
                                <x-text-input wire:model="recommendedAmount" id="recommended-amount" type="number" min="0" step="100000" />
                                <div class="f-hint">Maks. pagu skema{{ $budgetLimit ? ' Rp '.number_format($budgetLimit, 0, ',', '.') : '' }}. RAB diajukan: Rp {{ number_format($proposal->budgetTotal(), 0, ',', '.') }}.</div>
                                <x-input-error :messages="$errors->get('recommendedAmount')" />
                            </div>
                        @endif
                        <div>
                            <x-input-label for="general-comment" value="Komentar Umum untuk Pengusul" />
                            <textarea wire:model="generalComment" id="general-comment" rows="4" class="f-input" style="resize:vertical"></textarea>
                            <x-input-error :messages="$errors->get('generalComment')" />
                        </div>
                    </div>
                </fieldset>

                @if ($canScore)
                    <div class="modal-foot" style="position:sticky;bottom:0;background:var(--surface);border-radius:0 0 16px 16px">
                        <button type="button" class="btn btn-secondary" wire:click="saveDraft" wire:loading.attr="disabled"><i class="fa-solid fa-floppy-disk"></i>Simpan Draft</button>
                        <x-primary-button wire:loading.attr="disabled" wire:target="submit">
                            <i class="fa-solid fa-paper-plane"></i>Kirim Penilaian
                        </x-primary-button>
                    </div>
                @endif
            </form>
        @endif
    @endif
</div>
