<?php

use App\Livewire\Forms\HelpArticleForm;
use App\Models\HelpArticle;
use App\Models\Role;
use App\Support\Audit;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Kelola artikel Panduan Penggunaan (Markdown): tulis, pratinjau, tentukan sasaran role, terbitkan, atau hapus.
 */
new #[Layout('layouts.app', ['header' => 'Kelola Panduan', 'subtitle' => 'Panduan Penggunaan'])] #[Title('Kelola Panduan')] class extends Component
{
    use WithPagination;

    public HelpArticleForm $form;

    public bool $showForm = false;

    public bool $preview = false;

    public ?int $deletingId = null;

    public bool $showDelete = false;

    #[Url(as: 'kategori', except: '')]
    public string $category = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'ubah', except: '', history: false)]
    public string $editId = '';

    public function mount(): void
    {
        $this->authorize('manage-help');

        if ($this->editId !== '' && ($article = HelpArticle::find((int) $this->editId))) {
            $this->edit($article->id);
        }
        $this->editId = '';
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['category', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->form->reset();
        $this->form->category = $this->category !== '' ? $this->category : 'memulai';
        $this->resetValidation();
        $this->preview = false;
        $this->showForm = true;
    }

    public function edit(int $articleId): void
    {
        $this->form->reset();
        $this->form->setArticle(HelpArticle::findOrFail($articleId));
        $this->resetValidation();
        $this->preview = false;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-help');

        $isNew = $this->form->article === null;
        $article = $this->form->save();

        Audit::log($isNew ? 'system.help_created' : 'system.help_updated', $article, ($isNew ? 'Membuat' : 'Mengubah')." panduan \"{$article->title}\"", [
            'terbit' => $article->is_published,
            'sasaran' => $article->audienceLabel(),
        ]);

        $this->showForm = false;
        $this->form->reset();
        $this->dispatch('toast', type: 'success', message: $isNew ? 'Panduan dibuat.' : 'Panduan diperbarui.');
    }

    public function togglePublished(int $articleId): void
    {
        $this->authorize('manage-help');

        $article = HelpArticle::findOrFail($articleId);
        $article->forceFill(['is_published' => ! $article->is_published, 'updated_by' => auth()->id()])->save();
        Audit::log('system.help_updated', $article, ($article->is_published ? 'Menerbitkan' : 'Menarik menjadi draf').' panduan "'.$article->title.'"');
    }

    public function confirmDelete(int $articleId): void
    {
        $this->deletingId = $articleId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        $this->authorize('manage-help');

        $article = HelpArticle::findOrFail($this->deletingId);
        $article->delete();
        Audit::log('system.help_deleted', null, "Menghapus panduan \"{$article->title}\"", ['id' => $article->id]);

        $this->showDelete = false;
        $this->deletingId = null;
        $this->dispatch('toast', type: 'success', message: 'Panduan dihapus.');
    }

    public function with(): array
    {
        $like = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return [
            'articles' => HelpArticle::query()
                ->with('editor')
                ->when(array_key_exists($this->category, HelpArticle::CATEGORIES), fn ($query) => $query->where('category', $this->category))
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('body', 'like', $like)))
                ->orderByRaw('case category '.collect(array_keys(HelpArticle::CATEGORIES))->map(fn ($key, $index) => "when '{$key}' then {$index}")->implode(' ').' else 99 end')
                ->orderBy('sort_order')
                ->orderBy('title')
                ->paginate(20),
            'roles' => Role::definitions(),
            'previewHtml' => $this->showForm && $this->preview
                ? new HtmlString(Str::markdown($this->form->body, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]))
                : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-header" style="flex-wrap:wrap;gap:10px">
            <div class="card-title"><i class="fa-solid fa-book-open a-text"></i>Artikel Panduan</div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                <select class="f-input" wire:model.live="category" style="width:200px;padding:7px 10px;font-size:12.5px" aria-label="Kategori">
                    <option value="">Semua kategori</option>
                    @foreach (App\Models\HelpArticle::CATEGORIES as $key => [$label])
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
                <input type="search" class="f-input" wire:model.live.debounce.400ms="search" placeholder="Cari judul/isi…" style="width:190px;padding:7px 12px;font-size:12.5px">
                <a href="{{ route('help.index') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-eye"></i>Lihat Panduan</a>
                <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="create"><i class="fa-solid fa-plus"></i>Tulis Panduan</button>
            </div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Judul</th>
                        <th>Kategori</th>
                        <th>Sasaran</th>
                        <th>Status</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($articles as $article)
                        <tr wire:key="help-{{ $article->id }}">
                            <td class="td-main" style="min-width:260px">
                                <a href="{{ route('help.show', $article) }}" wire:navigate class="link" style="font-weight:600">{{ $article->title }}</a>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">Urutan {{ $article->sort_order }} · diperbarui {{ $article->updated_at->translatedFormat('d M Y') }}{{ $article->editor ? ' oleh '.$article->editor->name : '' }}</div>
                            </td>
                            <td style="white-space:nowrap;font-size:12.5px"><i class="fa-solid {{ $article->categoryIcon() }}" style="color:var(--muted)"></i> {{ $article->categoryLabel() }}</td>
                            <td style="font-size:12.5px;max-width:220px">{{ $article->audienceLabel() }}</td>
                            <td><span class="badge {{ $article->is_published ? 'badge-green' : 'badge-gray' }}">{{ $article->is_published ? 'Terbit' : 'Draf' }}</span></td>
                            <td style="text-align:right">
                                <div class="row-actions" style="justify-content:flex-end">
                                    <button type="button" class="row-btn" title="{{ $article->is_published ? 'Jadikan draf' : 'Terbitkan' }}" wire:click="togglePublished({{ $article->id }})"><i class="fa-solid {{ $article->is_published ? 'fa-eye-slash' : 'fa-eye' }}"></i></button>
                                    <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $article->id }})"><i class="fa-solid fa-pen"></i></button>
                                    <button type="button" class="row-btn" title="Hapus" wire:click="confirmDelete({{ $article->id }})"><i class="fa-solid fa-trash-can"></i></button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty-state"><div class="empty-icon"><i class="fa-solid fa-book-open"></i></div><div style="margin-top:10px">Belum ada artikel panduan.</div></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $articles->links('partials.pagination') }}
    </div>

    <x-form-modal model="showForm" :title="$form->article ? 'Ubah Panduan' : 'Tulis Panduan'" icon="fa-book-open" maxWidth="880px">
        <form wire:submit="save">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
                    <div style="grid-column:span 2;min-width:0">
                        <label class="f-label" for="help-title">Judul</label>
                        <input id="help-title" type="text" class="f-input @error('form.title') is-invalid @enderror" wire:model="form.title" maxlength="200" style="width:100%">
                        @error('form.title') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="help-category">Kategori</label>
                        <select id="help-category" class="f-input" wire:model="form.category" style="width:100%">
                            @foreach (App\Models\HelpArticle::CATEGORIES as $key => [$label])
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="f-label" for="help-order">Urutan</label>
                        <input id="help-order" type="number" min="0" max="999" class="f-input @error('form.sort_order') is-invalid @enderror" wire:model="form.sort_order" style="width:100%">
                        @error('form.sort_order') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div>
                    <label class="f-label" for="help-summary">Ringkasan (opsional)</label>
                    <input id="help-summary" type="text" class="f-input @error('form.summary') is-invalid @enderror" wire:model="form.summary" maxlength="300" style="width:100%" placeholder="Satu kalimat yang tampil di daftar & hasil pencarian">
                    @error('form.summary') <div class="f-error">{{ $message }}</div> @enderror
                </div>

                <div>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                        <label class="f-label" for="help-body" style="margin:0">Isi Panduan</label>
                        <div class="tab-group">
                            <button type="button" @class(['tab-btn', 'active' => ! $preview]) wire:click="$set('preview', false)"><i class="fa-solid fa-pen"></i> Tulis</button>
                            <button type="button" @class(['tab-btn', 'active' => $preview]) wire:click="$set('preview', true)"><i class="fa-solid fa-eye"></i> Pratinjau</button>
                        </div>
                    </div>
                    @if ($preview)
                        <div class="help-prose" style="border:1px solid var(--border);border-radius:12px;padding:16px;min-height:260px;max-height:460px;overflow:auto">{{ $previewHtml }}</div>
                    @else
                        <textarea id="help-body" rows="16" class="f-input @error('form.body') is-invalid @enderror" wire:model="form.body" style="width:100%;resize:vertical;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:12.5px;line-height:1.6"></textarea>
                    @endif
                    <div class="f-hint">
                        Format Markdown: <code>## Judul bagian</code>, <code>**tebal**</code>, <code>1.</code> daftar bernomor, <code>-</code> daftar poin,
                        <code>[teks](https://tautan)</code>, <code>&gt; catatan</code>, dan tabel <code>| a | b |</code>. HTML mentah tidak diizinkan.
                    </div>
                    @error('form.body') <div class="f-error">{{ $message }}</div> @enderror
                </div>

                <div>
                    <div class="f-label">Sasaran</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:6px">
                        @foreach ($roles as $roleName => $definition)
                            <label style="display:flex;gap:8px;align-items:center;font-size:12.5px;cursor:pointer">
                                <input type="checkbox" class="f-check" value="{{ $roleName }}" wire:model="form.audience"> {{ $definition['label'] }}
                            </label>
                        @endforeach
                    </div>
                    <div class="f-hint">Kosongkan agar panduan terlihat oleh semua pengguna. Pengelola panduan selalu dapat melihat semua artikel.</div>
                    @error('form.audience.*') <div class="f-error">{{ $message }}</div> @enderror
                </div>

                <label class="switch">
                    <span>
                        <span style="display:block;font-size:13px;font-weight:600">Terbitkan</span>
                        <span style="display:block;font-size:11.5px;color:var(--muted)">Draf hanya terlihat oleh pengelola panduan.</span>
                    </span>
                    <input type="checkbox" wire:model="form.is_published">
                    <span class="switch-track"></span>
                </label>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save"><i class="fa-solid fa-floppy-disk"></i>Simpan</button>
            </div>
        </form>
    </x-form-modal>

    <x-form-modal model="showDelete" title="Hapus Panduan" icon="fa-trash-can" maxWidth="440px">
        <div class="modal-body" style="font-size:13.5px;color:var(--sub)">Artikel panduan akan dihapus permanen.</div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
            <button type="button" class="btn btn-danger" wire:click="delete"><i class="fa-solid fa-trash-can"></i>Hapus</button>
        </div>
    </x-form-modal>
</div>
