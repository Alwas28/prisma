<?php

use App\Livewire\Forms\AnnouncementForm;
use App\Models\Announcement;
use App\Models\Role;
use App\Support\Audit;
use App\Support\Notifier;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Kelola Pengumuman', 'subtitle' => 'Laporan & Informasi'])] #[Title('Kelola Pengumuman')] class extends Component
{
    use WithPagination;

    public AnnouncementForm $form;

    public bool $showForm = false;

    public ?int $deletingId = null;

    public bool $showDelete = false;

    public function mount(): void
    {
        $this->authorize('manage-announcements');
    }

    public function create(): void
    {
        $this->form->reset();
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $announcementId): void
    {
        $this->resetValidation();
        $this->form->reset();
        $this->form->setAnnouncement(Announcement::findOrFail($announcementId));
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-announcements');

        $isNew = $this->form->announcement === null;
        $notify = $this->form->notify;
        $withEmail = $this->form->notify_by_email;
        $announcement = $this->form->save();

        Audit::log($isNew ? 'program.announcement_created' : 'program.announcement_updated', $announcement,
            ($isNew ? 'Membuat' : 'Mengubah')." pengumuman \"{$announcement->title}\"", [
                'penerima' => $announcement->audienceLabel(),
                'terbit' => $announcement->published_at?->format('Y-m-d H:i'),
            ]);

        $sent = $notify ? Notifier::announcementPublished($announcement, $withEmail) : 0;

        $this->showForm = false;
        $this->form->reset();
        $this->dispatch('toast', type: 'success', message: match (true) {
            $announcement->published_at === null => 'Pengumuman disimpan sebagai draft.',
            ! $announcement->isPublished() => 'Pengumuman dijadwalkan terbit '.$announcement->published_at->translatedFormat('d M Y H:i').'.',
            $sent > 0 => "Pengumuman diterbitkan dan dikirim ke {$sent} pengguna.",
            default => 'Pengumuman diterbitkan.',
        });
    }

    public function togglePinned(int $announcementId): void
    {
        $this->authorize('manage-announcements');

        $announcement = Announcement::findOrFail($announcementId);
        $announcement->update(['is_pinned' => ! $announcement->is_pinned]);
        Audit::log('program.announcement_updated', $announcement, ($announcement->is_pinned ? 'Menyematkan' : 'Melepas sematan').' pengumuman "'.$announcement->title.'"');
    }

    public function unpublish(int $announcementId): void
    {
        $this->authorize('manage-announcements');

        $announcement = Announcement::findOrFail($announcementId);
        $announcement->update(['published_at' => null]);
        Audit::log('program.announcement_updated', $announcement, "Menarik pengumuman \"{$announcement->title}\" menjadi draft");
        $this->dispatch('toast', type: 'success', message: 'Pengumuman ditarik menjadi draft.');
    }

    public function confirmDelete(int $announcementId): void
    {
        $this->deletingId = $announcementId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        $this->authorize('manage-announcements');

        $announcement = Announcement::findOrFail($this->deletingId);
        $announcement->delete();
        Audit::log('program.announcement_deleted', null, "Menghapus pengumuman \"{$announcement->title}\"", ['id' => $announcement->id]);

        $this->showDelete = false;
        $this->deletingId = null;
        $this->dispatch('toast', type: 'success', message: 'Pengumuman dihapus.');
    }

    public function with(): array
    {
        return [
            'announcements' => Announcement::query()
                ->with('author')
                ->orderByRaw('published_at is null desc')
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->latest('id')
                ->paginate(15),
            'roles' => Role::definitions(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-bullhorn a-text"></i>Daftar Pengumuman</div>
            <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="create">
                <i class="fa-solid fa-plus"></i>Buat Pengumuman
            </button>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Pengumuman</th>
                        <th>Penerima</th>
                        <th>Status</th>
                        <th>Berakhir</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($announcements as $announcement)
                        <tr wire:key="announcement-{{ $announcement->id }}">
                            <td class="td-main" style="min-width:260px">
                                @if ($announcement->is_pinned)
                                    <i class="fa-solid fa-thumbtack a-text" style="font-size:11px;margin-right:4px" title="Disematkan"></i>
                                @endif
                                {{ $announcement->title }}
                                <div style="font-size:12px;color:var(--muted);font-weight:400">{{ Str::limit($announcement->body, 110) }}</div>
                                <div style="font-size:11px;color:var(--muted);font-weight:400;margin-top:2px">
                                    oleh {{ $announcement->author?->name ?? 'Sistem' }}
                                    @if ($announcement->notified_at)
                                        · <i class="fa-solid fa-bell" style="font-size:10px"></i> dinotifikasikan {{ $announcement->notified_at->translatedFormat('d M Y H:i') }}
                                    @endif
                                </div>
                            </td>
                            <td style="font-size:12.5px;max-width:220px">{{ $announcement->audienceLabel() }}</td>
                            <td style="white-space:nowrap">
                                @if ($announcement->published_at === null)
                                    <span class="badge badge-gray">Draft</span>
                                @elseif ($announcement->isExpired())
                                    <span class="badge badge-gray">Berakhir</span>
                                @elseif (! $announcement->isPublished())
                                    <span class="badge badge-blue">Terjadwal</span>
                                    <div style="font-size:11px;color:var(--muted)">{{ $announcement->published_at->translatedFormat('d M Y H:i') }}</div>
                                @else
                                    <span class="badge badge-green">Terbit</span>
                                    <div style="font-size:11px;color:var(--muted)">{{ $announcement->published_at->translatedFormat('d M Y H:i') }}</div>
                                @endif
                            </td>
                            <td style="font-size:12.5px;white-space:nowrap">{{ $announcement->expires_at?->translatedFormat('d M Y') ?? '—' }}</td>
                            <td style="text-align:right">
                                <div class="row-actions" style="justify-content:flex-end">
                                    <button type="button" class="row-btn" title="{{ $announcement->is_pinned ? 'Lepas sematan' : 'Sematkan' }}" wire:click="togglePinned({{ $announcement->id }})">
                                        <i class="fa-solid fa-thumbtack" style="{{ $announcement->is_pinned ? 'color:var(--ac)' : '' }}"></i>
                                    </button>
                                    @if ($announcement->isPublished())
                                        <button type="button" class="row-btn" title="Tarik menjadi draft" wire:click="unpublish({{ $announcement->id }})"
                                            wire:confirm="Tarik pengumuman ini sehingga tidak terlihat lagi?">
                                            <i class="fa-solid fa-eye-slash"></i>
                                        </button>
                                    @endif
                                    <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $announcement->id }})">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <button type="button" class="row-btn" title="Hapus" wire:click="confirmDelete({{ $announcement->id }})">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-bullhorn"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada pengumuman</div>
                                    <p style="font-size:13px;margin-top:4px">Buat pengumuman untuk info hibah, perubahan jadwal, atau sosialisasi.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $announcements->links('partials.pagination') }}
    </div>

    <x-form-modal model="showForm" :title="$form->announcement ? 'Ubah Pengumuman' : 'Buat Pengumuman'" icon="fa-bullhorn" maxWidth="680px">
        <form wire:submit="save">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div>
                    <label class="f-label" for="announcement-title">Judul</label>
                    <input id="announcement-title" type="text" class="f-input @error('form.title') is-invalid @enderror" wire:model="form.title" maxlength="200" style="width:100%">
                    @error('form.title') <div class="f-error">{{ $message }}</div> @enderror
                </div>

                <div>
                    <label class="f-label" for="announcement-body">Isi Pengumuman</label>
                    <textarea id="announcement-body" rows="7" class="f-input @error('form.body') is-invalid @enderror" wire:model="form.body" style="width:100%;resize:vertical"></textarea>
                    <div class="f-hint">Teks biasa; baris baru dipertahankan dan tautan (https://…) dapat diklik.</div>
                    @error('form.body') <div class="f-error">{{ $message }}</div> @enderror
                </div>

                <div>
                    <div class="f-label">Penerima</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:6px">
                        @foreach ($roles as $roleName => $definition)
                            <label style="display:flex;gap:8px;align-items:center;font-size:12.5px;cursor:pointer">
                                <input type="checkbox" class="f-check" value="{{ $roleName }}" wire:model="form.audience">
                                {{ $definition['label'] }}
                            </label>
                        @endforeach
                    </div>
                    <div class="f-hint">Kosongkan untuk mengirim ke semua pengguna.</div>
                    @error('form.audience.*') <div class="f-error">{{ $message }}</div> @enderror
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
                    <div>
                        <label class="f-label" for="announcement-mode">Penerbitan</label>
                        <select id="announcement-mode" class="f-input" wire:model.live="form.publish_mode" style="width:100%">
                            <option value="sekarang">Terbitkan sekarang</option>
                            <option value="jadwal">Jadwalkan</option>
                            <option value="draft">Simpan sebagai draft</option>
                        </select>
                    </div>
                    @if ($form->publish_mode === 'jadwal')
                        <div>
                            <label class="f-label" for="announcement-published">Waktu Terbit</label>
                            <input id="announcement-published" type="datetime-local" class="f-input @error('form.published_at') is-invalid @enderror" wire:model="form.published_at" style="width:100%">
                            @error('form.published_at') <div class="f-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    <div>
                        <label class="f-label" for="announcement-expires">Berakhir (opsional)</label>
                        <input id="announcement-expires" type="date" class="f-input @error('form.expires_at') is-invalid @enderror" wire:model="form.expires_at" style="width:100%">
                        @error('form.expires_at') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                </div>

                <label class="switch">
                    <span>
                        <span style="display:block;font-size:13px;font-weight:600">Sematkan di atas</span>
                        <span style="display:block;font-size:11.5px;color:var(--muted)">Selalu tampil paling atas di dashboard dan halaman Pengumuman</span>
                    </span>
                    <input type="checkbox" wire:model="form.is_pinned">
                    <span class="switch-track"></span>
                </label>

                @if ($form->publish_mode === 'sekarang' && ! $form->announcement?->notified_at)
                    <label class="switch">
                        <span>
                            <span style="display:block;font-size:13px;font-weight:600">Kirim notifikasi ke penerima</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted)">Muncul di lonceng notifikasi. Hanya dikirim sekali per pengumuman.</span>
                        </span>
                        <input type="checkbox" wire:model.live="form.notify">
                        <span class="switch-track"></span>
                    </label>
                    @if ($form->notify)
                        <label class="switch">
                            <span>
                                <span style="display:block;font-size:13px;font-weight:600">Sertakan email</span>
                                <span style="display:block;font-size:11.5px;color:var(--muted)">Untuk pengumuman penting; mengikuti pilihan email masing-masing pengguna</span>
                            </span>
                            <input type="checkbox" wire:model="form.notify_by_email">
                            <span class="switch-track"></span>
                        </label>
                    @endif
                @elseif ($form->publish_mode === 'jadwal')
                    <div class="f-hint"><i class="fa-solid fa-circle-info"></i> Pengumuman terjadwal tampil otomatis saat waktunya tiba, tanpa notifikasi.</div>
                @endif
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                    <i class="fa-solid fa-floppy-disk"></i>Simpan
                </button>
            </div>
        </form>
    </x-form-modal>

    <x-form-modal model="showDelete" title="Hapus Pengumuman" icon="fa-trash-can" maxWidth="440px">
        <div class="modal-body" style="font-size:13.5px;color:var(--sub)">Pengumuman akan dihapus permanen dan tidak lagi terlihat oleh pengguna.</div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
            <button type="button" class="btn btn-danger" wire:click="delete">
                <i class="fa-solid fa-trash-can"></i>Hapus
            </button>
        </div>
    </x-form-modal>
</div>
