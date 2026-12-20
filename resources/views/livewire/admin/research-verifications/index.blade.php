<?php

use App\Enums\ResearchRecordType;
use App\Models\Faculty;
use App\Models\ResearchRecord;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Antrean verifikasi rekam riset dosen oleh admin LPPM: verifikasi satu per satu atau sekaligus,
 * tolak dengan alasan (dosen mendapat notifikasi), dan cabut verifikasi bila perlu.
 */
new #[Layout('layouts.app', ['header' => 'Verifikasi Rekam Riset', 'subtitle' => 'Profil Riset Dosen'])] #[Title('Verifikasi Rekam Riset')] class extends Component
{
    use WithPagination;

    #[Url(except: 'menunggu')]
    public string $status = 'menunggu';

    #[Url(as: 'jenis', except: '')]
    public string $group = '';

    #[Url(as: 'bukti', except: '')]
    public string $evidence = '';

    #[Url(as: 'fakultas', except: '')]
    public string $faculty = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * @var list<string>
     */
    public array $selected = [];

    public ?int $rejectingId = null;

    public string $rejectNote = '';

    public bool $showReject = false;

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
        $this->normalizeFilters();
    }

    public function updated(string $property): void
    {
        if ($property !== 'selected' && ! str_starts_with($property, 'selected.') && $property !== 'rejectNote') {
            $this->normalizeFilters();
            $this->selected = [];
            $this->resetPage();
        }
    }

    protected function normalizeFilters(): void
    {
        $this->status = in_array($this->status, ['menunggu', 'ditolak', 'terverifikasi'], true) ? $this->status : 'menunggu';
        $this->group = array_key_exists($this->group, ResearchRecordType::groups()) ? $this->group : '';
        $this->evidence = in_array($this->evidence, ['', 'ada', 'tanpa'], true) ? $this->evidence : '';
        if ($this->faculty !== '' && ! Faculty::whereKey((int) $this->faculty)->exists()) {
            $this->faculty = '';
        }
        $this->search = mb_substr(trim($this->search), 0, 100);
    }

    protected function baseQuery(): Builder
    {
        $types = collect(ResearchRecordType::cases())->filter(fn (ResearchRecordType $type) => $this->group === '' || $type->group() === $this->group)->map->value->all();
        $like = '%'.addcslashes($this->search, '%_\\').'%';

        return ResearchRecord::query()
            ->whereIn('type', $types)
            ->when($this->evidence === 'ada', fn (Builder $query) => $query->has('documents'))
            ->when($this->evidence === 'tanpa', fn (Builder $query) => $query->doesntHave('documents'))
            ->when($this->faculty !== '', fn (Builder $query) => $query->whereHas('user', fn (Builder $query) => $query->where('faculty_id', (int) $this->faculty)))
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('title', 'like', $like)
                ->orWhereHas('user', fn (Builder $query) => $query->where('name', 'like', $like))));
    }

    protected function statusQuery(Builder $query, string $status): Builder
    {
        return match ($status) {
            'ditolak' => $query->whereNull('verified_at')->whereNotNull('rejected_at'),
            'terverifikasi' => $query->whereNotNull('verified_at'),
            default => $query->whereNull('verified_at')->whereNull('rejected_at'),
        };
    }

    /**
     * @param  list<int>  $recordIds
     */
    protected function verifyRecords(array $recordIds): int
    {
        $records = ResearchRecord::query()->with('user')->whereKey($recordIds)->whereNull('verified_at')->get();

        foreach ($records as $record) {
            $record->forceFill(['verified_at' => now(), 'verified_by' => Auth::id(), 'rejected_at' => null])->save();
            Audit::log('research.record_verified', $record, "Memverifikasi rekam riset \"{$record->title}\" milik {$record->user->name}");
        }

        $records->groupBy('user_id')->each(fn ($group) => Notifier::researchRecordsVerified($group->first()->user, $group->count()));

        return $records->count();
    }

    public function verify(int $recordId): void
    {
        $this->authorize('manage-grant-program');

        $count = $this->verifyRecords([$recordId]);
        $this->selected = array_values(array_diff($this->selected, [(string) $recordId]));
        $this->dispatch('toast', type: $count ? 'success' : 'info', message: $count ? 'Rekam diverifikasi.' : 'Rekam sudah terverifikasi.');
    }

    public function verifySelected(): void
    {
        $this->authorize('manage-grant-program');

        $count = $this->verifyRecords(array_map('intval', $this->selected));
        $this->selected = [];
        $this->dispatch('toast', type: 'success', message: "{$count} rekam diverifikasi.");
    }

    public function openReject(int $recordId): void
    {
        $this->rejectingId = $recordId;
        $this->rejectNote = '';
        $this->resetValidation();
        $this->showReject = true;
    }

    public function reject(): void
    {
        $this->authorize('manage-grant-program');
        $this->validate(['rejectNote' => ['required', 'string', 'min:5', 'max:500']], [], ['rejectNote' => 'alasan penolakan']);

        $record = ResearchRecord::with('user')->findOrFail($this->rejectingId);
        $record->forceFill([
            'verified_at' => null,
            'verified_by' => null,
            'rejected_at' => now(),
            'verification_note' => trim($this->rejectNote),
        ])->save();

        Audit::log('research.record_rejected', $record, "Menolak rekam riset \"{$record->title}\" milik {$record->user->name}", ['alasan' => $record->verification_note]);
        Notifier::researchRecordRejected($record);

        $this->showReject = false;
        $this->selected = array_values(array_diff($this->selected, [(string) $record->id]));
        $this->dispatch('toast', type: 'success', message: 'Rekam ditolak; dosen menerima notifikasi.');
    }

    public function unverify(int $recordId): void
    {
        $this->authorize('manage-grant-program');

        $record = ResearchRecord::with('user')->whereNotNull('verified_at')->findOrFail($recordId);
        $record->forceFill(['verified_at' => null, 'verified_by' => null])->save();
        Audit::log('research.record_unverified', $record, "Mencabut verifikasi rekam riset \"{$record->title}\" milik {$record->user->name}");
        $this->dispatch('toast', type: 'success', message: 'Verifikasi dicabut; rekam kembali ke antrean.');
    }

    public function with(): array
    {
        $records = $this->statusQuery($this->baseQuery(), $this->status)
            ->with(['user.faculty', 'parent', 'verifier', 'documents'])
            ->withCount('documents')
            ->when($this->status === 'terverifikasi', fn (Builder $query) => $query->latest('verified_at'))
            ->when($this->status === 'ditolak', fn (Builder $query) => $query->latest('rejected_at'))
            ->when($this->status === 'menunggu', fn (Builder $query) => $query->orderByRaw('case when documents_count > 0 then 0 else 1 end')->oldest('updated_at'))
            ->paginate(20);

        return [
            'records' => $records,
            'counts' => collect(['menunggu', 'ditolak', 'terverifikasi'])->mapWithKeys(fn (string $status) => [$status => $this->statusQuery($this->baseQuery(), $status)->count()]),
            'groups' => ResearchRecordType::groups(),
            'faculties' => Faculty::orderBy('name')->get(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
            <div class="tab-group" style="margin-right:auto">
                @foreach (['menunggu' => 'Menunggu', 'ditolak' => 'Ditolak', 'terverifikasi' => 'Terverifikasi'] as $key => $label)
                    <button type="button" @class(['tab-btn', 'active' => $status === $key]) wire:click="$set('status', '{{ $key }}')">
                        {{ $label }} <span class="badge {{ $key === 'menunggu' && $counts[$key] > 0 ? 'badge-amber' : 'badge-gray' }}" style="font-size:10.5px;margin-left:4px">{{ $counts[$key] }}</span>
                    </button>
                @endforeach
            </div>
            <select class="f-input" wire:model.live="group" style="width:190px" aria-label="Jenis">
                <option value="">Semua jenis</option>
                @foreach ($groups as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="evidence" style="width:150px" aria-label="Bukti">
                <option value="">Dokumen: semua</option>
                <option value="ada">Ada dokumen</option>
                <option value="tanpa">Tanpa dokumen</option>
            </select>
            <select class="f-input" wire:model.live="faculty" style="width:200px" aria-label="Fakultas">
                <option value="">Semua fakultas</option>
                @foreach ($faculties as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </select>
            <input type="search" class="f-input" wire:model.live.debounce.400ms="search" placeholder="Judul atau nama dosen" style="width:200px">
        </div>
    </div>

    <div class="card animate-fadeUp d1" wire:loading.class="opacity-60">
        @if ($status === 'menunggu')
            <div class="card-header">
                <div style="font-size:12.5px;color:var(--sub)">Rekam yang memiliki dokumen pendukung tampil lebih dulu. Data SISTER dan hibah internal {{ config('app.name') }} sudah terverifikasi otomatis.</div>
                <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="verifySelected" @disabled($selected === []) wire:confirm="Verifikasi semua rekam yang dipilih?">
                    <i class="fa-solid fa-circle-check"></i>Verifikasi Terpilih (<span x-text="$wire.selected.length"></span>)
                </button>
            </div>
        @endif
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        @if ($status === 'menunggu')<th style="width:32px"></th>@endif
                        <th>Rekam Riset</th>
                        <th>Dosen</th>
                        <th>Sumber</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr wire:key="verification-{{ $record->id }}">
                            @if ($status === 'menunggu')
                                <td><input type="checkbox" class="f-check" value="{{ $record->id }}" wire:model="selected" aria-label="Pilih"></td>
                            @endif
                            <td class="td-main" style="min-width:300px">
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400"><i class="fa-solid {{ $record->type->icon() }}"></i> {{ $record->type->label() }} · {{ $record->yearLabel() ?? 'tanpa tahun' }}</div>
                                @if ($record->link())
                                    <a href="{{ $record->link() }}" target="_blank" rel="noopener" class="link" style="font-weight:600">{{ $record->title }}</a>
                                @else
                                    {{ $record->title }}
                                @endif
                                <div style="font-size:12px;color:var(--muted);font-weight:400">
                                    {{ collect([
                                        $record->venue,
                                        $record->iprKindLabel() ? $record->iprKindLabel().($record->ipr_number ? ' No. '.$record->ipr_number : '').($record->iprStatusLabel() ? ' ('.$record->iprStatusLabel().')' : '') : null,
                                        $record->role ? App\Models\ResearchRecord::ROLES[$record->role] : null,
                                        $record->funding_category?->label(),
                                        $record->scope?->label(),
                                        $record->funding_amount !== null ? 'Rp '.number_format((float) $record->funding_amount, 0, ',', '.') : null,
                                        $record->doi ? 'DOI '.$record->doi : null,
                                    ])->filter()->implode(' · ') }}
                                </div>
                                @include('partials.research.document-links', ['documents' => $record->documents])
                                @if ($record->documents->isEmpty())
                                    <div style="font-size:11.5px;color:var(--muted);font-weight:400;margin-top:3px"><i class="fa-solid fa-paperclip"></i> Tanpa dokumen pendukung</div>
                                @endif
                                @if ($record->isRejected() && $record->verification_note)
                                    <div style="font-size:12px;color:#d97706;font-weight:400;margin-top:3px"><i class="fa-solid fa-circle-xmark"></i> {{ $record->verification_note }}</div>
                                @endif
                                @if ($record->isVerified() && $record->verifier)
                                    <div style="font-size:11.5px;color:var(--muted);font-weight:400;margin-top:3px">Diverifikasi {{ $record->verifier->name }} · {{ $record->verified_at->translatedFormat('d M Y') }}</div>
                                @endif
                            </td>
                            <td style="min-width:160px">
                                <a href="{{ route('research.show', $record->user) }}" wire:navigate class="link" style="font-size:13px">{{ $record->user->name }}</a>
                                <div style="font-size:11.5px;color:var(--muted)">{{ $record->user->faculty?->name }}</div>
                            </td>
                            <td style="white-space:nowrap;font-size:12.5px">{{ $record->source->label() }}</td>
                            <td style="text-align:right">
                                <div class="row-actions" style="justify-content:flex-end">
                                    @if ($record->isVerified())
                                        <button type="button" class="row-btn" title="Cabut verifikasi" wire:click="unverify({{ $record->id }})" wire:confirm="Cabut verifikasi rekam ini?"><i class="fa-solid fa-rotate-left"></i></button>
                                    @else
                                        <button type="button" class="row-btn" title="Verifikasi" wire:click="verify({{ $record->id }})"><i class="fa-solid fa-circle-check" style="color:#10b981"></i></button>
                                    @endif
                                    @unless ($record->isRejected())
                                        <button type="button" class="row-btn" title="Tolak" wire:click="openReject({{ $record->id }})"><i class="fa-solid fa-circle-xmark" style="color:#f87171"></i></button>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-clipboard-check"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">{{ $status === 'menunggu' ? 'Tidak ada rekam yang menunggu verifikasi' : 'Tidak ada data' }}</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $records->links('partials.pagination') }}
    </div>

    <x-form-modal model="showReject" title="Tolak Rekam Riset" icon="fa-circle-xmark" maxWidth="480px">
        <form wire:submit="reject">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:8px">
                <label class="f-label" for="reject-note">Alasan penolakan</label>
                <textarea id="reject-note" rows="3" class="f-input @error('rejectNote') is-invalid @enderror" wire:model="rejectNote" maxlength="500" style="width:100%;resize:vertical" placeholder="mis. Sertifikat HKI tidak terbaca; unggah ulang bukti yang jelas."></textarea>
                @error('rejectNote') <div class="f-error">{{ $message }}</div> @enderror
                <div class="f-hint">Dosen menerima notifikasi berisi alasan ini dan dapat memperbaiki rekamnya.</div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-danger"><i class="fa-solid fa-circle-xmark"></i>Tolak</button>
            </div>
        </form>
    </x-form-modal>
</div>
