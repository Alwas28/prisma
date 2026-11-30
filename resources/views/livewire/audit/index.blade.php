<?php

use App\Http\Controllers\ExportController;
use App\Models\AuditLog;
use App\Models\Proposal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Audit trail (blueprint bagian 13): jejak aktivitas penting yang tidak dapat diubah atau dihapus.
 */
new #[Layout('layouts.app', ['header' => 'Audit Log', 'subtitle' => 'Jejak Aktivitas'])] #[Title('Audit Log')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'kategori', except: '')]
    public string $category = '';

    #[Url(as: 'dari', except: '')]
    public string $from = '';

    #[Url(as: 'sampai', except: '')]
    public string $until = '';

    public function mount(): void
    {
        $this->authorize('view-audit-log');
        $this->sanitizeDates();
    }

    public function updated(string $property): void
    {
        $this->sanitizeDates();
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'category', 'from', 'until');
        $this->resetPage();
    }

    protected function sanitizeDates(): void
    {
        foreach (['from', 'until'] as $property) {
            if ($this->{$property} !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->{$property})) {
                $this->{$property} = '';
            }
        }
    }

    /**
     * @return array{q: string, kategori: string, dari: string, sampai: string}
     */
    protected function filters(): array
    {
        return ['q' => $this->search, 'kategori' => $this->category, 'dari' => $this->from, 'sampai' => $this->until];
    }

    public function with(): array
    {
        return [
            'logs' => ExportController::filteredAuditLogs($this->filters(), Auth::user()->scopedFacultyId())
                ->with(['user', 'auditable'])
                ->latest('id')
                ->paginate(25),
            'categories' => AuditLog::CATEGORIES,
            'todayCount' => ExportController::filteredAuditLogs([], Auth::user()->scopedFacultyId())->whereDate('created_at', today())->count(),
            'failedLoginCount' => Auth::user()->scopedFacultyId() ? 0 : AuditLog::where('action', 'auth.failed')->where('created_at', '>=', now()->subDay())->count(),
            'totalCount' => ExportController::filteredAuditLogs([], Auth::user()->scopedFacultyId())->count(),
            'scopedFaculty' => Auth::user()->scopedFacultyId() ? Auth::user()->faculty?->name : null,
            'exportQuery' => array_filter($this->filters()),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @if ($scopedFaculty)
        <div class="alert alert-info animate-fadeUp">
            <i class="fa-solid fa-building-columns a-text" style="margin-top:2px"></i>
            <span>Menampilkan aktivitas terkait proposal <strong style="color:var(--text)">{{ $scopedFaculty }}</strong> saja.</span>
        </div>
    @endif

    <div class="stat-grid animate-fadeUp">
        @foreach ([
            ['Total Catatan', $totalCount, 'fa-clock-rotate-left', 'var(--ac)', 'var(--ac-lt)'],
            ['Aktivitas Hari Ini', $todayCount, 'fa-calendar-day', '#34d399', 'rgba(16,185,129,.14)'],
            ['Login Gagal (24 jam)', $failedLoginCount, 'fa-triangle-exclamation', '#f87171', 'rgba(239,68,68,.14)'],
        ] as [$label, $value, $icon, $color, $background])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div>
                    <div class="stat-num">{{ number_format($value, 0, ',', '.') }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card animate-fadeUp d1">
        <div class="toolbar">
            <div class="f-input-icon" style="flex:1;min-width:200px;max-width:300px">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="f-input" style="width:100%" placeholder="Cari aktivitas atau pengguna..." wire:model.live.debounce.300ms="search">
            </div>
            <select class="f-input" wire:model.live="category" aria-label="Kategori">
                <option value="">Semua kategori</option>
                @foreach ($categories as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" class="f-input" wire:model.live="from" aria-label="Dari tanggal" title="Dari tanggal">
            <input type="date" class="f-input" wire:model.live="until" aria-label="Sampai tanggal" title="Sampai tanggal">
            @if ($search !== '' || $category !== '' || $from !== '' || $until !== '')
                <button type="button" class="btn btn-secondary" style="padding:7px 12px;font-size:12.5px" wire:click="resetFilters">
                    <i class="fa-solid fa-xmark"></i>Reset
                </button>
            @endif
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
            <a href="{{ route('audit.export', $exportQuery) }}" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px;margin-left:auto">
                <i class="fa-solid fa-file-excel"></i>Ekspor Excel
            </a>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pengguna</th>
                        <th>Aktivitas</th>
                        <th>Objek</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr wire:key="audit-{{ $log->id }}" x-data="{ open: false }">
                            <td style="font-size:12px;white-space:nowrap">
                                {{ $log->created_at->translatedFormat('d M Y') }}
                                <div style="color:var(--muted)">{{ $log->created_at->format('H:i:s') }}</div>
                            </td>
                            <td style="font-size:12.5px;min-width:150px">
                                {{ $log->user?->name ?? 'Sistem' }}
                                @if ($log->user)
                                    <div style="font-size:11.5px;color:var(--muted)">{{ $log->user->email }}</div>
                                @endif
                            </td>
                            <td style="min-width:280px">
                                <span class="badge {{ match (strtok($log->action, '.')) { 'auth' => $log->action === 'auth.failed' ? 'badge-red' : 'badge-gray', 'decision' => 'badge-green', 'export' => 'badge-amber', 'review', 'verification' => 'badge-blue', default => 'badge-accent' } }}">{{ $log->categoryLabel() }}</span>
                                <div style="font-size:13px;margin-top:4px">{{ $log->description }}</div>
                                <div style="display:flex;gap:8px;align-items:center;margin-top:2px">
                                    <code style="font-size:11px;color:var(--muted)">{{ $log->action }}</code>
                                    @if ($log->properties)
                                        <button type="button" class="link" style="font-size:11.5px" x-on:click="open = ! open">
                                            <span x-text="open ? 'Sembunyikan detail' : 'Lihat detail'">Lihat detail</span>
                                        </button>
                                    @endif
                                </div>
                                @if ($log->properties)
                                    <pre x-show="open" x-cloak style="margin-top:6px;padding:8px 10px;border-radius:8px;background:var(--surface2);font-size:11.5px;white-space:pre-wrap;word-break:break-word;max-width:520px">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                @endif
                            </td>
                            <td style="font-size:12.5px">
                                @if ($log->auditable instanceof Proposal)
                                    <a href="{{ route('proposals.show', $log->auditable) }}" wire:navigate class="link">{{ $log->auditable->code ?? 'Proposal #'.$log->auditable_id }}</a>
                                @elseif ($log->auditable_type)
                                    <span style="color:var(--sub)">{{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}</span>
                                    @if (! $log->auditable)
                                        <div style="font-size:11px;color:var(--muted)">(sudah dihapus)</div>
                                    @endif
                                @else
                                    <span style="color:var(--muted)">—</span>
                                @endif
                            </td>
                            <td style="font-size:12px;color:var(--sub);white-space:nowrap">{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Tidak ada catatan</div>
                                    <p style="font-size:13px;margin-top:4px">Belum ada aktivitas yang cocok dengan filter.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $logs->links('partials.pagination') }}
    </div>
</div>
