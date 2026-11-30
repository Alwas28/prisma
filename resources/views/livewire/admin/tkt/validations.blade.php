<?php

use App\Enums\TktAssessmentStatus;
use App\Models\Role;
use App\Models\TktAssessment;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Validasi TKT', 'subtitle' => 'Seleksi'])] #[Title('Validasi TKT')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * Tugaskan validator; tim pengusul tidak boleh memvalidasi proposalnya sendiri.
     */
    public function assign(int $assessmentId, string $validatorId): void
    {
        $assessment = TktAssessment::with('proposal.members')->findOrFail($assessmentId);
        $this->authorize('assign', $assessment);

        if ($validatorId === '') {
            $assessment->update(['validator_id' => null]);

            return;
        }

        $validator = $this->validatorQuery()->findOrFail((int) $validatorId);
        $proposal = $assessment->proposal;

        if ($proposal->isLedBy($validator) || $proposal->hasMember($validator)) {
            $this->dispatch('toast', type: 'error', message: 'Validator tidak boleh berasal dari tim pengusul (konflik kepentingan).');

            return;
        }

        $assessment->update(['validator_id' => $validator->id]);
        Audit::log('tkt.validator_assigned', $proposal, "Menugaskan {$validator->name} sebagai validator {$assessment->stage->label()} {$proposal->code}");
        Notifier::tktValidatorAssigned($assessment->load('validator'));
        $this->dispatch('toast', type: 'success', message: "Validator {$validator->name} ditugaskan.");
    }

    protected function validatorQuery(): Builder
    {
        return User::where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', Role::VALIDATOR_TKT));
    }

    public function with(): array
    {
        return [
            'assessments' => TktAssessment::query()
                ->with(['proposal.leader', 'proposal.scheme', 'instrument', 'validator'])
                ->where('status', '!=', TktAssessmentStatus::Draft)
                ->when($this->status, fn ($query) => $query->where('status', $this->status))
                ->orderByRaw('validator_id is not null')
                ->latest('submitted_at')
                ->paginate(15),
            'validators' => $this->validatorQuery()->orderBy('name')->get(),
            'statuses' => array_filter(TktAssessmentStatus::cases(), fn ($status) => $status !== TktAssessmentStatus::Draft),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @if ($validators->isEmpty())
        <div class="alert alert-info animate-fadeUp">
            <i class="fa-solid fa-circle-info" style="margin-top:2px"></i>
            <span>Belum ada pengguna dengan role Validator TKT. Berikan role tersebut melalui manajemen pengguna.</span>
        </div>
    @endif

    <div class="card animate-fadeUp">
        <div class="toolbar">
            <select class="f-input" wire:model.live="status">
                <option value="">Semua status</option>
                @foreach ($statuses as $statusCase)
                    <option value="{{ $statusCase->value }}">{{ $statusCase->label() }}</option>
                @endforeach
            </select>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Instrumen</th>
                        <th>TKT Hitung</th>
                        <th>TKT Valid</th>
                        <th>Status</th>
                        <th>Validator</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($assessments as $assessment)
                        <tr wire:key="tkt-assessment-{{ $assessment->id }}">
                            <td class="td-main" style="min-width:240px">
                                <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $assessment->proposal->code }}</code>
                                <div>{{ $assessment->proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $assessment->proposal->leader->name }} · {{ $assessment->stage->label() }}</div>
                            </td>
                            <td style="font-size:12.5px">{{ $assessment->instrument->name }} v{{ $assessment->instrument->version }}</td>
                            <td><span class="badge badge-accent">TKT {{ $assessment->calculated_level ?? '—' }}</span></td>
                            <td>{{ $assessment->validated_level !== null ? 'TKT '.$assessment->validated_level : '—' }}</td>
                            <td><span class="badge {{ $assessment->status->badge() }}">{{ $assessment->status->label() }}</span></td>
                            <td>
                                @if ($assessment->status === TktAssessmentStatus::Validated)
                                    <span style="font-size:12.5px">{{ $assessment->validator?->name }}</span>
                                @else
                                    <select class="f-input" style="min-width:190px;padding:6px 10px;font-size:12.5px"
                                        wire:change="assign({{ $assessment->id }}, $event.target.value)">
                                        <option value="">— Belum ditugaskan —</option>
                                        @foreach ($validators as $validator)
                                            <option value="{{ $validator->id }}" @selected($assessment->validator_id === $validator->id)>{{ $validator->name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-gauge-high"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada pengukuran TKT yang diajukan</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $assessments->links('partials.pagination') }}
    </div>
</div>
