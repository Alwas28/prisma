<?php

use App\Enums\FundingCategory;
use App\Enums\ResearchRecordType;
use App\Livewire\Forms\ResearchRecordForm;
use App\Models\ResearchRecord;
use App\Models\User;
use App\Support\Audit;
use App\Support\Research\CrossrefClient;
use App\Support\Research\ResearchSyncException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Daftar rekam riset seorang dosen. Pemilik dapat menambah (input manual), mengubah, dan menghapus
 * rekam yang belum diverifikasi; admin LPPM dapat memberi/mencabut tanda terverifikasi.
 */
new class extends Component
{
    use WithFileUploads, WithPagination;

    public User $owner;

    public string $group = '';

    public string $search = '';

    public ResearchRecordForm $form;

    public bool $showForm = false;

    public ?int $deletingId = null;

    public bool $showDelete = false;

    public function mount(User $owner): void
    {
        $this->authorize('view-research-profile', $owner);
        $this->owner = $owner;
    }

    #[On('research-updated')]
    public function refreshRecords(): void
    {
        $this->resetPage();
    }

    /**
     * Lingkup mengikuti sumber pendanaan yang dipilih (tetap dapat diubah dosen).
     */
    public function updated(string $property): void
    {
        if ($property === 'form.funding_category' && ($category = FundingCategory::tryFrom($this->form->funding_category))) {
            $this->form->scope = $category->defaultScope()->value;
        }
    }

    public function updatedGroup(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function isOwner(): bool
    {
        return Auth::id() === $this->owner->id && Auth::user()->is_active;
    }

    private function findRecord(int $recordId): ResearchRecord
    {
        return $this->owner->researchRecords()->findOrFail($recordId);
    }

    public function create(string $type = 'artikel'): void
    {
        abort_unless($this->isOwner(), 403);

        $this->form->reset();
        $this->form->type = ResearchRecordType::tryFrom($type)?->value ?? 'artikel';
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $recordId): void
    {
        $record = $this->findRecord($recordId);
        $this->authorize('update', $record);

        $this->form->reset();
        $this->form->setRecord($record);
        $this->resetValidation();
        $this->showForm = true;
    }

    /**
     * Isi otomatis kolom publikasi dari DOI (Crossref).
     */
    public function lookupDoi(CrossrefClient $crossref): void
    {
        abort_unless($this->isOwner(), 403);
        $this->form->validateOnly('doi');

        if (blank($this->form->doi)) {
            $this->addError('form.doi', 'Isi DOI terlebih dahulu.');

            return;
        }

        if (RateLimiter::tooManyAttempts('research-doi:'.Auth::id(), 20)) {
            $this->addError('form.doi', 'Terlalu banyak pencarian DOI. Coba lagi sebentar lagi.');

            return;
        }
        RateLimiter::hit('research-doi:'.Auth::id(), 60);

        try {
            $work = $crossref->lookup($this->form->doi);
        } catch (ResearchSyncException $exception) {
            $this->addError('form.doi', $exception->getMessage());

            return;
        }

        if (! $work) {
            $this->addError('form.doi', 'DOI tidak ditemukan di Crossref. Isi data secara manual.');

            return;
        }

        $this->form->fillFrom(array_filter($work, fn ($value) => filled($value)));
        $this->resetValidation();
        $this->dispatch('toast', type: 'success', message: 'Data publikasi terisi dari Crossref. Periksa kembali sebelum menyimpan.');
    }

    public function save(): void
    {
        abort_unless($this->isOwner(), 403);
        if ($this->form->record) {
            $this->authorize('update', $this->form->record);
        }

        $isNew = $this->form->record === null;
        $record = $this->form->save($this->owner);

        Audit::log($isNew ? 'research.record_created' : 'research.record_updated', $record,
            ($isNew ? 'Menambah' : 'Mengubah')." rekam riset ({$record->type->label()}) \"{$record->title}\"");

        $this->showForm = false;
        $this->form->reset();
        $this->dispatch('research-updated');
        $this->dispatch('toast', type: 'success', message: $isNew ? 'Rekam riset ditambahkan.' : 'Rekam riset diperbarui.');
    }

    public function addDocument(): void
    {
        abort_unless($this->isOwner(), 403);
        $this->form->addDocument();
    }

    public function removeDocument(int $index): void
    {
        $this->form->removeDocument($index);
    }

    /**
     * Tandai/batalkan penghapusan dokumen lama; benar-benar dihapus saat rekam disimpan.
     */
    public function toggleDocumentRemoval(int $documentId): void
    {
        abort_unless($this->form->record && $this->form->record->documents()->whereKey($documentId)->exists(), 404);

        $this->form->removed_documents = in_array($documentId, $this->form->removed_documents, true)
            ? array_values(array_diff($this->form->removed_documents, [$documentId]))
            : [...$this->form->removed_documents, $documentId];
    }

    public function confirmDelete(int $recordId): void
    {
        $this->authorize('delete', $this->findRecord($recordId));
        $this->deletingId = $recordId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        $record = $this->findRecord((int) $this->deletingId);
        $this->authorize('delete', $record);

        $record->delete();
        Audit::log('research.record_deleted', null, "Menghapus rekam riset \"{$record->title}\"", ['id' => $record->id, 'sumber' => $record->source->value]);

        $this->showDelete = false;
        $this->deletingId = null;
        $this->dispatch('research-updated');
        $this->dispatch('toast', type: 'success', message: 'Rekam riset dihapus.');
    }

    public function toggleVerified(int $recordId): void
    {
        $record = $this->findRecord($recordId);
        $this->authorize('verify', $record);

        $verified = ! $record->isVerified();
        $record->forceFill(['verified_at' => $verified ? now() : null, 'verified_by' => $verified ? Auth::id() : null, 'rejected_at' => null])->save();

        Audit::log($verified ? 'research.record_verified' : 'research.record_unverified', $record,
            ($verified ? 'Memverifikasi' : 'Mencabut verifikasi')." rekam riset \"{$record->title}\" milik {$this->owner->name}");

        $this->dispatch('research-updated');
        $this->dispatch('toast', type: 'success', message: $verified ? 'Rekam ditandai terverifikasi.' : 'Tanda verifikasi dicabut.');
    }

    public function with(): array
    {
        $types = collect(ResearchRecordType::cases())->filter(fn (ResearchRecordType $type) => $this->group === '' || $type->group() === $this->group);

        return [
            'records' => $this->owner->researchRecords()
                ->with(['verifier', 'parent', 'documents'])
                ->whereIn('type', $types->map->value->all())
                ->when(filled($this->search), fn ($query) => $query->where(fn ($query) => $query
                    ->where('title', 'like', '%'.trim($this->search).'%')
                    ->orWhere('venue', 'like', '%'.trim($this->search).'%')))
                ->orderByDesc('year')
                ->latest('id')
                ->paginate(15),
            'groups' => ResearchRecordType::groups(),
            'types' => ResearchRecordType::cases(),
            'isOwner' => $this->isOwner(),
            'canVerify' => Auth::user()->is_active && Auth::user()->isAdmin(),
            'existingDocuments' => $this->showForm && $this->form->record ? $this->form->record->documents()->get() : collect(),
            'parentOptions' => $this->isOwner() && $this->showForm
                ? $this->owner->researchRecords()
                    ->whereIn('type', [ResearchRecordType::Research, ResearchRecordType::CommunityService])
                    ->when($this->form->record, fn ($query) => $query->whereKeyNot($this->form->record->id))
                    ->orderByDesc('year')
                    ->get(['id', 'title', 'year', 'year_end'])
                : collect(),
        ];
    }
}; ?>

<div class="card animate-fadeUp d2">
    <div class="card-header" style="flex-wrap:wrap;gap:10px">
        <div class="card-title"><i class="fa-solid fa-list-check a-text"></i>Rekam Riset</div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <input type="search" class="f-input" wire:model.live.debounce.400ms="search" placeholder="Cari judul / jurnal…" style="width:200px;padding:7px 12px;font-size:12.5px">
            @if ($isOwner)
                <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="create">
                    <i class="fa-solid fa-plus"></i>Tambah Manual
                </button>
            @endif
        </div>
    </div>

    <div style="padding:10px 16px;border-bottom:1px solid var(--border)">
        <div class="tab-group">
            <button type="button" @class(['tab-btn', 'active' => $group === '']) wire:click="$set('group', '')">Semua</button>
            @foreach ($groups as $key => $label)
                <button type="button" @class(['tab-btn', 'active' => $group === $key]) wire:click="$set('group', '{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <div style="overflow-x:auto">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Judul</th>
                    <th>Jenis</th>
                    <th>Tahun</th>
                    <th>Peringkat</th>
                    <th>Sumber</th>
                    <th style="text-align:right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($records as $record)
                    <tr wire:key="record-{{ $record->id }}">
                        <td class="td-main" style="min-width:280px">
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
                                    $record->funding_source,
                                    $record->funding_amount !== null ? 'Rp '.number_format((float) $record->funding_amount, 0, ',', '.') : null,
                                    $record->doi ? 'DOI '.$record->doi : null,
                                ])->filter()->implode(' · ') }}
                            </div>
                            @if ($record->authors)
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ Str::limit($record->authors, 140) }}</div>
                            @endif
                            @if ($record->parent)
                                <div style="font-size:11.5px;color:var(--sub);font-weight:400;margin-top:2px"><i class="fa-solid fa-link" style="font-size:10px"></i> Luaran dari: {{ Str::limit($record->parent->title, 90) }}</div>
                            @endif
                            @if ($record->scope)
                                <span class="badge {{ $record->scope->badge() }}" style="margin-top:4px;font-size:10.5px">{{ $record->scope->label() }}</span>
                            @elseif ($record->type->group() === 'kegiatan')
                                <span class="badge badge-amber" style="margin-top:4px;font-size:10.5px" title="Pilih sumber pendanaan agar masuk rekap LKPS"><i class="fa-solid fa-circle-exclamation"></i>Sumber pendanaan perlu dilengkapi</span>
                            @endif
                            @include('partials.research.document-links', ['documents' => $record->documents])
                            @if ($record->isRejected())
                                <div class="alert alert-warning" style="margin-top:6px;padding:7px 10px;font-size:12px;font-weight:400">
                                    <i class="fa-solid fa-circle-xmark" style="margin-top:2px"></i>
                                    <span>Ditolak LPPM{{ $record->verification_note ? ': '.$record->verification_note : '' }}. Perbaiki data/bukti lalu simpan untuk diverifikasi ulang.</span>
                                </div>
                            @endif
                        </td>
                        <td style="white-space:nowrap;font-size:12.5px"><i class="fa-solid {{ $record->type->icon() }}" style="color:var(--muted);margin-right:4px"></i>{{ $record->type->label() }}</td>
                        <td style="white-space:nowrap">{{ $record->yearLabel() ?? '—' }}</td>
                        <td style="white-space:nowrap">
                            @if ($record->quartile)
                                <span class="badge badge-accent" title="Terindeks Scopus (Scimago)">{{ $record->quartile }}</span>
                            @endif
                            @if ($record->sinta_rank)
                                <span class="badge badge-blue">S{{ $record->sinta_rank }}</span>
                            @endif
                            @if ($record->citations)
                                <div style="font-size:11px;color:var(--muted)"><i class="fa-solid fa-quote-right" style="font-size:9px"></i> {{ $record->citations }} sitasi</div>
                            @endif
                            @if (! $record->quartile && ! $record->sinta_rank && ! $record->citations)
                                <span style="color:var(--muted)">—</span>
                            @endif
                        </td>
                        <td style="white-space:nowrap">
                            <div style="font-size:12px">{{ $record->source->label() }}</div>
                            @if ($record->isVerified())
                                <span class="badge badge-green" title="{{ $record->verifier ? 'Diverifikasi '.$record->verifier->name : 'Data resmi' }}"><i class="fa-solid fa-circle-check"></i>Terverifikasi</span>
                            @endif
                        </td>
                        <td style="text-align:right">
                            <div class="row-actions" style="justify-content:flex-end">
                                @if ($canVerify)
                                    <button type="button" class="row-btn" title="{{ $record->isVerified() ? 'Cabut verifikasi' : 'Tandai terverifikasi' }}" wire:click="toggleVerified({{ $record->id }})">
                                        <i class="fa-solid {{ $record->isVerified() ? 'fa-circle-xmark' : 'fa-circle-check' }}"></i>
                                    </button>
                                @endif
                                @can('update', $record)
                                    <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $record->id }})"><i class="fa-solid fa-pen"></i></button>
                                    <button type="button" class="row-btn" title="Hapus" wire:click="confirmDelete({{ $record->id }})"><i class="fa-solid fa-trash-can"></i></button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <div class="empty-icon"><i class="fa-solid fa-book-open"></i></div>
                                <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada rekam riset</div>
                                @if ($isOwner)
                                    <p style="font-size:13px;margin-top:4px">Sinkronkan dari ORCID/OpenAlex, impor berkas Google Scholar, atau tambahkan secara manual.</p>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $records->links('partials.pagination') }}

    @if ($isOwner)
        <x-form-modal model="showForm" :title="$form->record ? 'Ubah Rekam Riset' : 'Tambah Rekam Riset'" icon="fa-book-open" maxWidth="760px">
            <form wire:submit="save">
                <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                    @php($type = $form->typeEnum())
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
                        <div>
                            <label class="f-label" for="record-type">Jenis</label>
                            <select id="record-type" class="f-input" wire:model.live="form.type" style="width:100%">
                                @foreach ($types as $option)
                                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="f-label" for="record-year">{{ $type->group() === 'kegiatan' ? 'Tahun Mulai' : 'Tahun' }}</label>
                            <input id="record-year" type="number" min="1950" max="{{ now()->year + 1 }}" class="f-input @error('form.year') is-invalid @enderror" wire:model="form.year" style="width:100%">
                            @error('form.year') <div class="f-error">{{ $message }}</div> @enderror
                        </div>
                        @if ($type->group() === 'kegiatan')
                            <div>
                                <label class="f-label" for="record-year-end">Tahun Selesai</label>
                                <input id="record-year-end" type="number" min="1950" max="{{ now()->year + 5 }}" class="f-input @error('form.year_end') is-invalid @enderror" wire:model="form.year_end" placeholder="Kosongkan bila 1 tahun" style="width:100%">
                                @error('form.year_end') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                        @endif
                    </div>

                    @if ($type->isPublication())
                        <div>
                            <label class="f-label" for="record-doi">DOI (opsional)</label>
                            <div style="display:flex;gap:8px">
                                <input id="record-doi" type="text" class="f-input @error('form.doi') is-invalid @enderror" wire:model="form.doi" placeholder="10.xxxx/xxxxx" style="flex:1;min-width:0">
                                <button type="button" class="btn btn-secondary" style="padding:7px 12px;font-size:12.5px;white-space:nowrap" wire:click="lookupDoi" wire:loading.attr="disabled" wire:target="lookupDoi">
                                    <i class="fa-solid fa-wand-magic-sparkles" wire:loading.remove wire:target="lookupDoi"></i>
                                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="lookupDoi"></i>Isi dari DOI
                                </button>
                            </div>
                            @error('form.doi') <div class="f-error">{{ $message }}</div> @enderror
                        </div>
                    @endif

                    <div>
                        <label class="f-label" for="record-title">Judul</label>
                        <textarea id="record-title" rows="2" class="f-input @error('form.title') is-invalid @enderror" wire:model="form.title" style="width:100%;resize:vertical"></textarea>
                        @error('form.title') <div class="f-error">{{ $message }}</div> @enderror
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
                        <div>
                            <label class="f-label" for="record-venue">{{ Str::ucfirst($form->venueLabel()) }}</label>
                            <input id="record-venue" type="text" class="f-input @error('form.venue') is-invalid @enderror" wire:model="form.venue" style="width:100%">
                            @error('form.venue') <div class="f-error">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label class="f-label" for="record-authors">{{ $type === App\Enums\ResearchRecordType::IntellectualProperty ? 'Inventor / Pencipta' : ($type->group() === 'kegiatan' ? 'Anggota Tim' : 'Penulis') }}</label>
                            <input id="record-authors" type="text" class="f-input @error('form.authors') is-invalid @enderror" wire:model="form.authors" placeholder="Pisahkan dengan koma" style="width:100%">
                            @error('form.authors') <div class="f-error">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    @if ($type === App\Enums\ResearchRecordType::IntellectualProperty)
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
                            <div>
                                <label class="f-label" for="record-ipr-kind">Jenis HKI</label>
                                <select id="record-ipr-kind" class="f-input @error('form.ipr_kind') is-invalid @enderror" wire:model="form.ipr_kind" style="width:100%">
                                    <option value="">— Pilih —</option>
                                    @foreach (App\Models\ResearchRecord::IPR_KINDS as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('form.ipr_kind') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label class="f-label" for="record-ipr-number">Nomor Pencatatan / Permohonan</label>
                                <input id="record-ipr-number" type="text" class="f-input @error('form.ipr_number') is-invalid @enderror" wire:model="form.ipr_number" style="width:100%">
                                @error('form.ipr_number') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label class="f-label" for="record-ipr-status">Status</label>
                                <select id="record-ipr-status" class="f-input @error('form.ipr_status') is-invalid @enderror" wire:model="form.ipr_status" style="width:100%">
                                    <option value="">— Pilih —</option>
                                    @foreach (App\Models\ResearchRecord::IPR_STATUSES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('form.ipr_status') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label class="f-label" for="record-ipr-date">Tanggal Permohonan/Pencatatan</label>
                                <input id="record-ipr-date" type="date" max="{{ now()->toDateString() }}" class="f-input @error('form.ipr_date') is-invalid @enderror" wire:model="form.ipr_date" style="width:100%">
                                @error('form.ipr_date') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    @endif

                    @if (($type->isPublication() || $type === App\Enums\ResearchRecordType::IntellectualProperty) && $parentOptions->isNotEmpty())
                        <div>
                            <label class="f-label" for="record-parent">Luaran dari Penelitian/Pengabdian (opsional)</label>
                            <select id="record-parent" class="f-input @error('form.parent_id') is-invalid @enderror" wire:model="form.parent_id" style="width:100%">
                                <option value="">— Tidak dikaitkan —</option>
                                @foreach ($parentOptions as $option)
                                    <option value="{{ $option->id }}">{{ $option->yearLabel() }} · {{ Str::limit($option->title, 90) }}</option>
                                @endforeach
                            </select>
                            @error('form.parent_id') <div class="f-error">{{ $message }}</div> @enderror
                        </div>
                    @endif

                    @if ($type->group() === 'kegiatan')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
                            <div>
                                <label class="f-label" for="record-funding-category">Sumber Pendanaan</label>
                                <select id="record-funding-category" class="f-input @error('form.funding_category') is-invalid @enderror" wire:model.live="form.funding_category" style="width:100%">
                                    <option value="">— Pilih —</option>
                                    @foreach (App\Enums\FundingCategory::cases() as $category)
                                        <option value="{{ $category->value }}">{{ $category->label() }}</option>
                                    @endforeach
                                </select>
                                @error('form.funding_category') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label class="f-label" for="record-scope">Lingkup</label>
                                <select id="record-scope" class="f-input @error('form.scope') is-invalid @enderror" wire:model="form.scope" style="width:100%">
                                    <option value="">— Pilih —</option>
                                    @foreach (App\Enums\ResearchScope::cases() as $scope)
                                        <option value="{{ $scope->value }}">{{ $scope->label() }}</option>
                                    @endforeach
                                </select>
                                <div class="f-hint">Terisi otomatis dari sumber pendanaan; ubah bila perlu.</div>
                                @error('form.scope') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
                            <div>
                                <label class="f-label" for="record-role">Peran</label>
                                <select id="record-role" class="f-input @error('form.role') is-invalid @enderror" wire:model="form.role" style="width:100%">
                                    <option value="">— Pilih —</option>
                                    @foreach (App\Models\ResearchRecord::ROLES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('form.role') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label class="f-label" for="record-funding-source">Nama Pemberi Dana (opsional)</label>
                                <input id="record-funding-source" type="text" class="f-input @error('form.funding_source') is-invalid @enderror" wire:model="form.funding_source" placeholder="mis. DRTPM, Bappeda Kota Kendari" style="width:100%">
                                @error('form.funding_source') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <label class="f-label" for="record-funding-amount">Jumlah Dana (Rp)</label>
                                <input id="record-funding-amount" type="number" min="0" class="f-input @error('form.funding_amount') is-invalid @enderror" wire:model="form.funding_amount" style="width:100%">
                                @error('form.funding_amount') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    @endif

                    @if ($type->isPublication())
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
                            <div>
                                <label class="f-label" for="record-issn">ISSN</label>
                                <input id="record-issn" type="text" class="f-input @error('form.issn') is-invalid @enderror" wire:model="form.issn" placeholder="1234-5678" style="width:100%">
                                @error('form.issn') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                            @if (in_array($type, [App\Enums\ResearchRecordType::Book, App\Enums\ResearchRecordType::BookChapter, App\Enums\ResearchRecordType::Proceeding], true))
                                <div>
                                    <label class="f-label" for="record-isbn">ISBN</label>
                                    <input id="record-isbn" type="text" class="f-input @error('form.isbn') is-invalid @enderror" wire:model="form.isbn" style="width:100%">
                                    @error('form.isbn') <div class="f-error">{{ $message }}</div> @enderror
                                </div>
                            @endif
                            @if (in_array($type, [App\Enums\ResearchRecordType::Article, App\Enums\ResearchRecordType::Proceeding], true))
                                <div>
                                    <label class="f-label" for="record-quartile">Kuartil Scopus</label>
                                    <select id="record-quartile" class="f-input" wire:model="form.quartile" style="width:100%">
                                        <option value="">Tidak/Belum terindeks</option>
                                        @foreach (App\Models\ResearchRecord::QUARTILES as $quartile)
                                            <option value="{{ $quartile }}">{{ $quartile }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            @if ($type === App\Enums\ResearchRecordType::Article)
                                <div>
                                    <label class="f-label" for="record-sinta">Peringkat SINTA</label>
                                    <select id="record-sinta" class="f-input" wire:model="form.sinta_rank" style="width:100%">
                                        <option value="">Tidak/Belum terakreditasi</option>
                                        @foreach (range(1, 6) as $rank)
                                            <option value="{{ $rank }}">SINTA {{ $rank }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label class="f-label" for="record-citations">Sitasi</label>
                                <input id="record-citations" type="number" min="0" class="f-input @error('form.citations') is-invalid @enderror" wire:model="form.citations" style="width:100%">
                                @error('form.citations') <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <div class="f-hint" style="margin-top:-6px"><i class="fa-solid fa-circle-info"></i> Kuartil terisi otomatis dari daftar Scimago bila ISSN jurnal ditemukan.</div>
                    @endif

                    <div>
                        <label class="f-label" for="record-url">Tautan (opsional)</label>
                        <input id="record-url" type="url" class="f-input @error('form.url') is-invalid @enderror" wire:model="form.url" placeholder="https://…" style="width:100%">
                        @error('form.url') <div class="f-error">{{ $message }}</div> @enderror
                    </div>

                    <div style="border-top:1px solid var(--border);padding-top:14px">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                            <div>
                                <div style="font-size:13px;font-weight:600">Dokumen Pendukung <span style="font-weight:400;color:var(--muted)">(opsional)</span></div>
                                <div class="f-hint" style="margin-top:0">
                                    Mis. kontrak, SK, surat tugas, laporan, LoA, {{ $type === App\Enums\ResearchRecordType::IntellectualProperty ? 'sertifikat HKI' : 'sertifikat' }}.
                                    PDF/JPG/PNG/DOC/DOCX, maks. {{ App\Models\ResearchRecordDocument::MAX_KILOBYTES / 1024 }} MB per berkas, hingga {{ App\Models\ResearchRecordDocument::MAX_PER_RECORD }} dokumen. Dipakai LPPM untuk verifikasi dan tidak tampil di portal publik.
                                </div>
                            </div>
                            <button type="button" class="btn btn-secondary" style="padding:6px 12px;font-size:12px" wire:click="addDocument">
                                <i class="fa-solid fa-plus"></i>Tambah Dokumen
                            </button>
                        </div>

                        @if ($existingDocuments->isNotEmpty())
                            <div style="display:flex;flex-direction:column;gap:6px;margin-top:10px">
                                @foreach ($existingDocuments as $document)
                                    @php($removed = in_array($document->id, $form->removed_documents, true))
                                    <div wire:key="existing-document-{{ $document->id }}" style="display:flex;gap:10px;align-items:center;border:1px solid var(--border);border-radius:10px;padding:8px 10px;{{ $removed ? 'opacity:.5;text-decoration:line-through' : '' }}">
                                        <i class="fa-solid fa-file-lines a-text"></i>
                                        <div class="min-w-0" style="flex:1">
                                            <div style="font-size:12.5px;font-weight:600">{{ $document->label() }}</div>
                                            <div style="font-size:11.5px;color:var(--muted);overflow-wrap:anywhere">{{ $document->original_name }} · {{ $document->sizeLabel() }}</div>
                                        </div>
                                        <a href="{{ route('research.documents.download', $document) }}" class="row-btn" title="Unduh"><i class="fa-solid fa-download"></i></a>
                                        <button type="button" class="row-btn" title="{{ $removed ? 'Batalkan hapus' : 'Hapus' }}" wire:click="toggleDocumentRemoval({{ $document->id }})">
                                            <i class="fa-solid {{ $removed ? 'fa-rotate-left' : 'fa-trash-can' }}"></i>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @foreach ($form->documents as $index => $document)
                            <div wire:key="new-document-{{ $index }}" style="display:grid;grid-template-columns:minmax(150px,200px) minmax(0,1fr) auto;gap:8px;align-items:start;margin-top:10px;border:1px dashed var(--border);border-radius:10px;padding:10px">
                                <div>
                                    <select class="f-input @error('form.documents.'.$index.'.type') is-invalid @enderror" wire:model="form.documents.{{ $index }}.type" style="width:100%" aria-label="Jenis dokumen">
                                        @foreach (App\Enums\ResearchDocumentType::cases() as $documentType)
                                            <option value="{{ $documentType->value }}">{{ $documentType->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div style="display:flex;flex-direction:column;gap:6px;min-width:0">
                                    <input type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="f-input @error('form.documents.'.$index.'.file') is-invalid @enderror" wire:model="form.documents.{{ $index }}.file" style="width:100%" aria-label="Berkas dokumen">
                                    <input type="text" class="f-input" wire:model="form.documents.{{ $index }}.note" maxlength="150" placeholder="Keterangan (opsional), mis. SK Rektor No. 123/2024" style="width:100%" aria-label="Keterangan dokumen">
                                    @error('form.documents.'.$index.'.file') <div class="f-error">{{ $message }}</div> @enderror
                                    @error('form.documents.'.$index.'.type') <div class="f-error">{{ $message }}</div> @enderror
                                </div>
                                <button type="button" class="row-btn" title="Hapus baris" wire:click="removeDocument({{ $index }})"><i class="fa-solid fa-xmark"></i></button>
                            </div>
                        @endforeach
                        @error('form.documents') <div class="f-error" style="margin-top:6px">{{ $message }}</div> @enderror
                    </div>
                </div>
                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,form.documents">
                        <i class="fa-solid fa-floppy-disk"></i>Simpan
                    </button>
                </div>
            </form>
        </x-form-modal>

        <x-form-modal model="showDelete" title="Hapus Rekam Riset" icon="fa-trash-can" maxWidth="440px">
            <div class="modal-body" style="font-size:13.5px;color:var(--sub)">Rekam riset ini akan dihapus dari profil Anda.</div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="button" class="btn btn-danger" wire:click="delete"><i class="fa-solid fa-trash-can"></i>Hapus</button>
            </div>
        </x-form-modal>
    @endif
</div>
