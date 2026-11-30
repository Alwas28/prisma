<?php

use App\Enums\GrantStage;
use App\Livewire\Forms\GrantCallForm;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\GrantScheme;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Pembukaan Hibah', 'subtitle' => 'Program Hibah'])] #[Title('Pembukaan Hibah')] class extends Component
{
    public GrantCallForm $form;

    #[Url(as: 'periode', except: '')]
    public string $period = '';

    public bool $showForm = false;

    public ?int $deletingId = null;

    public bool $showDelete = false;

    public function mount(): void
    {
        $this->authorize('manage-grant-program');

        if ($this->period === '') {
            $this->period = (string) (GrantPeriod::where('year', now()->year)->value('id')
                ?? GrantPeriod::orderByDesc('year')->value('id')
                ?? '');
        }

        $this->form->resetStages();
    }

    public function create(): void
    {
        $this->form->reset();
        $this->form->resetStages();
        $this->form->grant_period_id = $this->period;
        $this->form->selectActiveSchemes();

        if ($periodYear = GrantPeriod::whereKey($this->period)->value('year')) {
            $this->form->name = "Hibah Internal Penelitian & PkM {$periodYear}";
        }

        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $callId): void
    {
        $this->resetValidation();
        $this->form->setCall(GrantCall::with(['schemes', 'stages'])->findOrFail($callId));
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-grant-program');

        $isNew = $this->form->call === null;
        $call = $this->form->save();

        Audit::log($isNew ? 'program.call_created' : 'program.call_updated', $call, ($isNew ? 'Membuat' : 'Mengubah')." pembukaan hibah \"{$call->name}\"", [
            'jadwal' => $call->stages()->get()->mapWithKeys(fn ($stage) => [$stage->stage->value => $stage->start_date->toDateString().' s.d. '.$stage->end_date->toDateString()])->all(),
            'dipublikasikan' => $call->is_published,
        ]);
        $this->period = (string) $call->grant_period_id;
        $this->showForm = false;
        $this->dispatch('toast', type: 'success', message: $isNew
            ? "Pembukaan \"{$call->name}\" berhasil dibuat."
            : "Pembukaan \"{$call->name}\" berhasil diperbarui.");
    }

    public function togglePublished(int $callId): void
    {
        $this->authorize('manage-grant-program');

        $call = GrantCall::withCount('stages')->findOrFail($callId);

        if (! $call->is_published && $call->stages_count === 0) {
            $this->dispatch('toast', type: 'error', message: 'Lengkapi jadwal tahapan sebelum mempublikasikan.');

            return;
        }

        $call->update(['is_published' => ! $call->is_published]);

        Audit::log('program.call_publication', $call, ($call->is_published ? 'Mempublikasikan' : 'Menarik publikasi')." pembukaan hibah \"{$call->name}\"");

        if ($call->is_published && ! DatabaseNotification::where('data->key', "call-published:{$call->id}")->exists()) {
            Notifier::callPublished($call);
        }
        $this->dispatch('toast', type: 'success', message: $call->is_published
            ? "\"{$call->name}\" dipublikasikan dan terlihat oleh dosen."
            : "\"{$call->name}\" dikembalikan ke draft.");
    }

    public function confirmDelete(int $callId): void
    {
        $this->deletingId = $callId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        $this->authorize('manage-grant-program');

        $call = GrantCall::findOrFail($this->deletingId);
        Audit::log('program.call_deleted', null, "Menghapus pembukaan hibah \"{$call->name}\"", ['id' => $call->id]);
        $call->delete();

        $this->showDelete = false;
        $this->deletingId = null;
        $this->dispatch('toast', type: 'success', message: 'Pembukaan hibah berhasil dihapus.');
    }

    public function with(): array
    {
        $calls = GrantCall::query()
            ->with(['period', 'schemes', 'stages'])
            ->when($this->period, fn ($query) => $query->where('grant_period_id', $this->period))
            ->latest()
            ->get();

        return [
            'calls' => $calls,
            'periods' => GrantPeriod::orderByDesc('year')->get(),
            'stages' => GrantStage::cases(),
            'formSchemes' => GrantScheme::query()
                ->orderByDesc('is_active')
                ->orderBy('activity_type')
                ->orderBy('code')
                ->get(),
            'phases' => [
                'draft' => ['Draft', 'badge-gray', 'fa-pen'],
                'upcoming' => ['Akan Datang', 'badge-blue', 'fa-hourglass-start'],
                'ongoing' => ['Berlangsung', 'badge-green', 'fa-play'],
                'finished' => ['Selesai', 'badge-gray', 'fa-flag-checkered'],
            ],
            'deleting' => $this->deletingId ? GrantCall::find($this->deletingId) : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <!-- ── Toolbar ── -->
    <div class="card animate-fadeUp">
        <div class="toolbar" style="border-bottom:none;justify-content:space-between">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <div class="f-input-icon">
                    <i class="fa-solid fa-calendar-days"></i>
                    <select class="f-input" style="padding-left:38px;min-width:190px" wire:model.live="period">
                        <option value="">Semua periode</option>
                        @foreach ($periods as $periodOption)
                            <option value="{{ $periodOption->id }}">{{ $periodOption->name }}</option>
                        @endforeach
                    </select>
                </div>
                <span style="font-size:12.5px;color:var(--muted)">{{ $calls->count() }} pembukaan hibah</span>
                <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
            </div>
            <button type="button" class="btn btn-primary" wire:click="create" @disabled($periods->isEmpty())>
                <i class="fa-solid fa-plus"></i>Buka Hibah Baru
            </button>
        </div>
    </div>

    <!-- ── Daftar pembukaan ── -->
    @forelse ($calls as $call)
        @php
            [$phaseLabel, $phaseBadge, $phaseIcon] = $phases[$call->phase()];
            $ongoing = $call->ongoingStages();
        @endphp
        <div wire:key="call-{{ $call->id }}" class="card animate-fadeUp d1">
            <div class="card-header" style="align-items:flex-start">
                <div class="min-w-0">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                        <span class="badge {{ $phaseBadge }}"><i class="fa-solid {{ $phaseIcon }}" style="font-size:9px"></i>{{ $phaseLabel }}</span>
                        <span class="badge badge-gray"><i class="fa-solid fa-calendar" style="font-size:9px"></i>{{ $call->period->name }}</span>
                    </div>
                    <div style="font-size:16px;font-weight:700;margin-top:8px">{{ $call->name }}</div>
                    @if ($call->description)
                        <div style="font-size:12.5px;color:var(--sub);margin-top:2px">{{ $call->description }}</div>
                    @endif
                </div>
                <div class="row-actions" style="flex-shrink:0">
                    <button type="button" wire:click="togglePublished({{ $call->id }})"
                        class="btn {{ $call->is_published ? 'btn-secondary' : 'btn-primary' }}" style="padding:6px 12px;font-size:12px">
                        <i class="fa-solid {{ $call->is_published ? 'fa-eye-slash' : 'fa-paper-plane' }}"></i>
                        <span class="hidden sm:inline">{{ $call->is_published ? 'Jadikan Draft' : 'Publikasikan' }}</span>
                    </button>
                    <button type="button" class="row-btn" title="Ubah jadwal" wire:click="edit({{ $call->id }})">
                        <i class="fa-solid fa-pen"></i>
                    </button>
                    <button type="button" class="row-btn danger" title="Hapus" wire:click="confirmDelete({{ $call->id }})">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </div>
            </div>

            <div style="overflow-x:auto;border-bottom:1px solid var(--border)">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Skema Dibuka</th>
                            <th>Jenis</th>
                            <th style="text-align:right">Pagu Maks. / Proposal</th>
                            <th style="text-align:right">Kuota</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($call->schemes as $scheme)
                            <tr>
                                <td class="td-main">
                                    <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $scheme->code }}</code> {{ $scheme->name }}
                                </td>
                                <td><span class="badge {{ $scheme->activity_type->badge() }}">{{ $scheme->activity_type->label() }}</span></td>
                                <td style="text-align:right;white-space:nowrap;font-weight:600;color:var(--text)">
                                    Rp {{ number_format($scheme->pivot->budget_limit, 0, ',', '.') }}
                                </td>
                                <td style="text-align:right;white-space:nowrap">{{ $scheme->pivot->quota ? $scheme->pivot->quota.' judul' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($call->is_published && $ongoing->isNotEmpty())
                <div class="alert alert-info" style="margin:16px 20px 0">
                    <i class="fa-solid fa-circle-play a-text" style="margin-top:2px"></i>
                    <span>
                        Tahap berjalan:
                        @foreach ($ongoing as $stage)
                            <strong style="color:var(--text)">{{ $stage->stage->label() }}</strong>
                            (s.d. {{ $stage->end_date->translatedFormat('d M Y') }}, {{ (int) now()->startOfDay()->diffInDays($stage->end_date) }} hari lagi){{ $loop->last ? '' : ',' }}
                        @endforeach
                    </span>
                </div>
            @elseif (! $call->is_published)
                <div class="alert alert-info" style="margin:16px 20px 0">
                    <i class="fa-solid fa-eye-slash" style="margin-top:2px"></i>
                    <span>Masih draft — belum terlihat oleh dosen dan tidak ada tahapan yang dapat dijalankan.</span>
                </div>
            @endif

            <!-- Timeline tahapan -->
            <div class="stage-timeline">
                @foreach ($stages as $stageCase)
                    @php
                        $scheduled = $call->stage($stageCase);
                        $state = $scheduled ? $scheduled->status() : 'unset';
                    @endphp
                    <div class="stage-item is-{{ $state }}">
                        <div class="stage-dot">
                            <i class="fa-solid {{ $state === 'done' ? 'fa-check' : $stageCase->icon() }}"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="stage-label">{{ $loop->iteration }}. {{ $stageCase->label() }}</div>
                            @if ($scheduled)
                                <div class="stage-date">
                                    @if ($scheduled->start_date->equalTo($scheduled->end_date))
                                        {{ $scheduled->start_date->translatedFormat('d M Y') }}
                                    @else
                                        {{ $scheduled->start_date->translatedFormat('d M Y') }} – {{ $scheduled->end_date->translatedFormat('d M Y') }}
                                    @endif
                                </div>
                                @if ($state === 'ongoing')
                                    <span class="stage-tag">Berlangsung</span>
                                @endif
                            @else
                                <div class="stage-date">Tidak dijadwalkan</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-door-open"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada pembukaan hibah</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">
                    @if ($periods->isEmpty())
                        Buat <a href="{{ route('admin.periods') }}" wire:navigate class="link">periode</a> terlebih dahulu.
                    @else
                        Klik <strong>Buka Hibah Baru</strong> untuk menjadwalkan pengajuan, seleksi, pengumuman, hingga pelaksanaan.
                    @endif
                </p>
            </div>
        </div>
    @endforelse

    <!-- ── Form pembukaan & jadwal ── -->
    <x-form-modal model="showForm" icon="fa-door-open" max-width="820px"
        :title="$form->call ? 'Ubah Pembukaan Hibah' : 'Buka Hibah Baru'"
        subtitle="Setiap tahapan hanya dapat dijalankan di antara tanggal mulai dan tanggal selesainya.">
        <form wire:submit="save" style="display:contents">
            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="call-period" value="Periode" />
                        <select wire:model="form.grant_period_id" id="call-period" class="f-input">
                            <option value="">— Pilih —</option>
                            @foreach ($periods as $periodOption)
                                <option value="{{ $periodOption->id }}">{{ $periodOption->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('form.grant_period_id')" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="call-name" value="Nama Pembukaan" />
                        <x-text-input wire:model="form.name" id="call-name" placeholder="Hibah Internal Penelitian & PkM 2026" />
                        <x-input-error :messages="$errors->get('form.name')" />
                    </div>
                </div>

                <div>
                    <x-input-label for="call-description" value="Keterangan (opsional)" />
                    <textarea wire:model="form.description" id="call-description" rows="2" class="f-input" style="resize:vertical"
                        placeholder="Mis. Gelombang 1, khusus skema penelitian..."></textarea>
                    <x-input-error :messages="$errors->get('form.description')" />
                </div>

                <!-- Skema -->
                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
                        <x-input-label value="Skema yang Dibuka" style="margin-bottom:0" />
                        @if ($formSchemes->isNotEmpty())
                            <button type="button" class="link" style="font-size:12px;background:none;border:none;cursor:pointer" wire:click="$set('form.scheme_ids', [])">Kosongkan pilihan</button>
                        @endif
                    </div>
                    @if ($formSchemes->isEmpty())
                        <div class="alert alert-info">
                            <i class="fa-solid fa-circle-info" style="margin-top:2px"></i>
                            <span>
                                Belum ada skema hibah.
                                <a href="{{ route('admin.schemes') }}" wire:navigate class="link">Kelola skema</a>
                            </span>
                        </div>
                    @else
                        <div class="scheme-settings">
                            <div class="scheme-settings-head">
                                <span>Skema</span>
                                <span>Pagu Maks. / Proposal (Rp)</span>
                                <span>Kuota Judul</span>
                            </div>
                            @foreach ($formSchemes as $scheme)
                                <div wire:key="form-scheme-{{ $scheme->id }}"
                                    x-data="{ get checked() { return ($wire.form.scheme_ids || []).map(String).includes('{{ $scheme->id }}') } }"
                                    class="scheme-setting-row {{ $scheme->is_active ? '' : 'is-inactive' }}" :class="{ 'is-checked': checked }">
                                    <label class="scheme-setting-name">
                                        <input type="checkbox" class="f-check" value="{{ $scheme->id }}" wire:model="form.scheme_ids">
                                        <span class="min-w-0">
                                            <span style="display:block;font-size:13px;font-weight:600" class="truncate">
                                                <code class="a-text" style="font-size:11.5px">{{ $scheme->code }}</code> {{ $scheme->name }}
                                            </span>
                                            <span style="display:block;font-size:11.5px;color:var(--muted)">
                                                {{ $scheme->activity_type->label() }}{{ $scheme->is_active ? '' : ' · nonaktif' }}
                                            </span>
                                        </span>
                                    </label>
                                    <div>
                                        <input type="number" min="0" step="100000" class="f-input" placeholder="15000000"
                                            aria-label="Pagu maksimal {{ $scheme->code }}" x-bind:disabled="!checked"
                                            wire:model="form.scheme_settings.{{ $scheme->id }}.budget_limit">
                                        <x-input-error :messages="$errors->get('form.scheme_settings.'.$scheme->id.'.budget_limit')" />
                                    </div>
                                    <div>
                                        <input type="number" min="1" class="f-input" placeholder="Opsional"
                                            aria-label="Kuota judul {{ $scheme->code }}" x-bind:disabled="!checked"
                                            wire:model="form.scheme_settings.{{ $scheme->id }}.quota">
                                        <x-input-error :messages="$errors->get('form.scheme_settings.'.$scheme->id.'.quota')" />
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <x-input-error :messages="$errors->get('form.scheme_ids')" />
                    <x-input-error :messages="collect($errors->get('form.scheme_ids.*'))->flatten()->unique()->all()" />
                </div>

                <!-- Jadwal tahapan -->
                <div>
                    <x-input-label value="Jadwal Tahapan" />
                    <div class="f-hint" style="margin-top:0;margin-bottom:8px">
                        Tanggal bersifat inklusif. Tahapan bertanda <span style="color:#ef4444">*</span> wajib diisi; tahapan lain boleh dikosongkan.
                    </div>
                    <div class="schedule-table">
                        @foreach ($stages as $stageCase)
                            <div class="schedule-row" wire:key="stage-{{ $stageCase->value }}">
                                <div class="schedule-stage">
                                    <div class="a-bg-lt a-text schedule-icon"><i class="fa-solid {{ $stageCase->icon() }}"></i></div>
                                    <div class="min-w-0">
                                        <div style="font-size:13px;font-weight:600">
                                            {{ $stageCase->label() }}
                                            @if ($stageCase->isRequired())
                                                <span style="color:#ef4444">*</span>
                                            @endif
                                        </div>
                                        <div style="font-size:11.5px;color:var(--muted)">{{ $stageCase->description() }}</div>
                                    </div>
                                </div>
                                <div class="schedule-dates">
                                    <div>
                                        <label class="sr-only" for="stage-{{ $stageCase->value }}-start">Mulai {{ $stageCase->label() }}</label>
                                        <input type="date" id="stage-{{ $stageCase->value }}-start" class="f-input" wire:model="form.stages.{{ $stageCase->value }}.start">
                                    </div>
                                    <span style="color:var(--muted);font-size:12px">s.d.</span>
                                    <div>
                                        <label class="sr-only" for="stage-{{ $stageCase->value }}-end">Selesai {{ $stageCase->label() }}</label>
                                        <input type="date" id="stage-{{ $stageCase->value }}-end" class="f-input" wire:model="form.stages.{{ $stageCase->value }}.end">
                                    </div>
                                </div>
                                @if ($errors->has("form.stages.{$stageCase->value}.start") || $errors->has("form.stages.{$stageCase->value}.end"))
                                    <ul class="f-error" style="grid-column:1/-1;margin-top:0">
                                        @foreach ([...$errors->get("form.stages.{$stageCase->value}.start"), ...$errors->get("form.stages.{$stageCase->value}.end")] as $message)
                                            <li><i class="fa-solid fa-circle-exclamation" style="font-size:10px;margin-right:4px"></i>{{ $message }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                <label class="switch">
                    <span>
                        <span style="display:block;font-size:13px;font-weight:600">Publikasikan</span>
                        <span style="display:block;font-size:11.5px;color:var(--muted)">Terlihat oleh dosen dan tahapan berjalan sesuai jadwal</span>
                    </span>
                    <input type="checkbox" wire:model="form.is_published">
                    <span class="switch-track"></span>
                </label>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showForm', false)">Batal</button>
                <x-primary-button wire:loading.attr="disabled" wire:target="save">
                    <i class="fa-solid fa-check" wire:loading.remove wire:target="save"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="save"></i>
                    Simpan
                </x-primary-button>
            </div>
        </form>
    </x-form-modal>

    <!-- ── Konfirmasi hapus ── -->
    <x-form-modal model="showDelete" icon="fa-trash" title="Hapus Pembukaan Hibah" max-width="440px">
        <div class="modal-body">
            <p style="font-size:13.5px;color:var(--sub);line-height:1.6">
                Yakin ingin menghapus <strong style="color:var(--text)">{{ $deleting?->name }}</strong> beserta seluruh jadwal tahapannya?
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" wire:click="$set('showDelete', false)">Batal</button>
            <button type="button" class="btn btn-danger" wire:click="delete"><i class="fa-solid fa-trash"></i>Hapus</button>
        </div>
    </x-form-modal>
</div>
