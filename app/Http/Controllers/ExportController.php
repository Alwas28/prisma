<?php

namespace App\Http\Controllers;

use App\Enums\ProposalStatus;
use App\Models\AuditLog;
use App\Models\Faculty;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Audit;
use App\Support\GrantReports;
use App\Support\Research\ResearchRecap;
use App\Support\SimpleXlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Ekspor rekap (Excel) dan dokumen cetak (berita acara, lampiran SK) — blueprint bagian 12.
 * Setiap ekspor dicatat di audit log.
 */
class ExportController extends Controller
{
    private const DATASETS = [
        'proposal' => 'Rekap Proposal',
        'penilaian' => 'Rekap Penilaian',
        'luaran' => 'Rekap Luaran',
        'lengkap' => 'Rekap Lengkap',
    ];

    public function workbook(Request $request, string $dataset): BinaryFileResponse
    {
        Gate::authorize('view-reports');
        abort_unless(isset(self::DATASETS[$dataset]), 404);

        [$period, $call] = $this->scope($request);
        $facultyId = $request->user()->scopedFacultyId() ?? ($request->filled('fakultas') ? Faculty::findOrFail($request->integer('fakultas'))->id : null);
        $reports = new GrantReports($period?->id, $call?->id, $facultyId);
        $writer = new SimpleXlsxWriter;

        if (in_array($dataset, ['proposal', 'lengkap'], true)) {
            $writer->addSheet('Proposal', ...$reports->proposalSheet());
        }
        if (in_array($dataset, ['penilaian', 'lengkap'], true)) {
            $sheets = $reports->reviewSheets();
            $writer->addSheet('Penilaian', ...$sheets['summary']);
            $writer->addSheet('Skor per Kriteria', ...$sheets['scores']);
        }
        if (in_array($dataset, ['luaran', 'lengkap'], true)) {
            $writer->addSheet('Luaran', ...$reports->outputSheet());
        }

        $scopeLabel = ($call?->name ?? $period?->name ?? 'Semua Periode').($facultyId ? ' - '.Faculty::find($facultyId)?->code : '');
        Audit::log('export.workbook', $call ?? $period, 'Mengekspor '.self::DATASETS[$dataset]." ({$scopeLabel})");

        return response()
            ->download($writer->save(), Str::slug(self::DATASETS[$dataset].' '.$scopeLabel).'.xlsx')
            ->deleteFileAfterSend();
    }

    /**
     * Rekap profil riset dosen (per dosen & seluruh rekam), mengikuti filter halaman Rekap Riset.
     */
    public function research(Request $request): BinaryFileResponse
    {
        Gate::authorize('view-reports');

        $facultyId = $request->user()->scopedFacultyId() ?? ($request->filled('fakultas') ? Faculty::findOrFail($request->integer('fakultas'))->id : null);
        $sinceYear = $request->filled('sejak') ? max(1950, min((int) now()->year, $request->integer('sejak'))) : null;
        $complete = match ($request->query('kelengkapan')) {
            'lengkap' => true,
            'belum' => false,
            default => null,
        };
        $recap = new ResearchRecap($facultyId, $sinceYear, $request->string('q')->trim()->limit(100, '')->value() ?: null, $complete);

        $writer = (new SimpleXlsxWriter)
            ->addSheet('Rekap Dosen', ...$recap->lecturerSheet())
            ->addSheet('Rekam Riset', ...[...$recap->recordSheet(), [22]])
            ->addSheet('LKPS Penelitian & PkM', ...$recap->lkpsSheet());

        $scopeLabel = ($facultyId ? Faculty::find($facultyId)?->code : 'Semua Fakultas').($sinceYear ? " sejak {$sinceYear}" : '');
        Audit::log('export.research', null, "Mengekspor rekap riset dosen ({$scopeLabel})");

        return response()
            ->download($writer->save(), Str::slug("Rekap Riset Dosen {$scopeLabel}").'.xlsx')
            ->deleteFileAfterSend();
    }

    public function auditLog(Request $request): BinaryFileResponse
    {
        Gate::authorize('view-audit-log');

        $logs = self::filteredAuditLogs($request->only(['q', 'kategori', 'dari', 'sampai']), $request->user()->scopedFacultyId())
            ->with('user')
            ->latest('id')
            ->limit(20000)
            ->get();

        $writer = (new SimpleXlsxWriter)->addSheet('Audit Log', ['Waktu', 'Pengguna', 'Email', 'Kategori', 'Aksi', 'Deskripsi', 'Objek', 'Detail', 'IP'], $logs->map(fn (AuditLog $log) => [
            $log->created_at->format('Y-m-d H:i:s'),
            $log->user?->name ?? 'Sistem',
            $log->user?->email,
            $log->categoryLabel(),
            $log->action,
            $log->description,
            $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : null,
            $log->properties ? json_encode($log->properties, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $log->ip_address,
        ])->all());

        Audit::log('export.audit_log', null, "Mengekspor audit log ({$logs->count()} baris)", array_filter($request->only(['q', 'kategori', 'dari', 'sampai'])));

        return response()
            ->download($writer->save(), 'audit-log-'.now()->format('Ymd-His').'.xlsx')
            ->deleteFileAfterSend();
    }

    /**
     * Berita acara penetapan penerima hibah (halaman cetak → simpan PDF lewat browser).
     */
    public function decisionMinutes(Request $request, GrantCall $call): View
    {
        Gate::authorize('view-reports');
        abort_if($request->user()->scopedFacultyId() !== null, 403, 'Dokumen penetapan mencakup seluruh fakultas.');

        return $this->printView('exports.decision-minutes', $call, 'Berita Acara Penetapan');
    }

    /**
     * Lampiran Surat Keputusan: daftar penerima hibah dan dana yang disetujui.
     */
    public function decreeAttachment(Request $request, GrantCall $call): View
    {
        Gate::authorize('view-reports');
        abort_if($request->user()->scopedFacultyId() !== null, 403, 'Dokumen penetapan mencakup seluruh fakultas.');

        return $this->printView('exports.decree-attachment', $call, 'Lampiran SK Penerima Hibah');
    }

    private function printView(string $view, GrantCall $call, string $title): View
    {
        $call->load(['period', 'schemes', 'stages']);
        $proposals = $call->proposals()
            ->with(['leader', 'scheme', 'members.user', 'reviewAssignments', 'decider'])
            ->whereIn('status', [...GrantReports::FUNDED_STATUSES, ProposalStatus::Rejected])
            ->orderBy('grant_scheme_id')
            ->orderBy('code')
            ->get();

        Audit::log('export.print', $call, "Mencetak {$title} ({$call->name})");

        return view($view, [
            'call' => $call,
            'title' => $title,
            'funded' => $proposals->filter(fn ($proposal) => in_array($proposal->status, GrantReports::FUNDED_STATUSES, true))->values(),
            'rejected' => $proposals->where('status', ProposalStatus::Rejected)->values(),
            'signer' => $this->signer($proposals->first()?->decider),
            'institution' => [
                'name' => Setting::get('institution_name'),
                'lppm' => Setting::get('lppm_name'),
                'address' => Setting::get('address'),
                'contact' => Setting::get('contact'),
                'city' => Setting::get('city'),
                'logo' => Setting::get('logo_path') !== '' ? route('settings.logo', ['v' => md5(Setting::get('logo_path'))]) : null,
            ],
        ]);
    }

    /**
     * Penanda tangan: pimpinan yang menetapkan; bila belum ada, penanda tangan bawaan di Pengaturan.
     *
     * @return array{title: string, name: ?string, nidn: ?string}
     */
    private function signer(?User $decider): array
    {
        if ($decider?->hasRole(Role::PIMPINAN)) {
            return ['title' => 'Pimpinan', 'name' => $decider->name, 'nidn' => $decider->nidn];
        }

        if (Setting::get('chairman_name') !== '') {
            return ['title' => Setting::get('chairman_title'), 'name' => Setting::get('chairman_name'), 'nidn' => Setting::get('chairman_nidn')];
        }

        $pimpinan = $decider ?? User::whereHas('roles', fn ($query) => $query->where('name', Role::PIMPINAN))->first();

        return [
            'title' => $pimpinan?->hasRole(Role::PIMPINAN) ? 'Pimpinan' : Setting::get('chairman_title'),
            'name' => $pimpinan?->name,
            'nidn' => $pimpinan?->nidn,
        ];
    }

    /**
     * @return array{0: ?GrantPeriod, 1: ?GrantCall}
     */
    private function scope(Request $request): array
    {
        $call = $request->filled('pembukaan') ? GrantCall::findOrFail($request->integer('pembukaan')) : null;
        $period = $call?->period ?? ($request->filled('periode') ? GrantPeriod::findOrFail($request->integer('periode')) : null);

        return [$period, $call];
    }

    /**
     * Query audit log sesuai filter halaman Audit Log.
     *
     * Auditor fakultas hanya melihat catatan yang terkait proposal dari fakultasnya.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<AuditLog>
     */
    public static function filteredAuditLogs(array $filters, ?int $facultyId = null): Builder
    {
        $search = trim((string) ($filters['q'] ?? ''));
        $category = (string) ($filters['kategori'] ?? '');

        return AuditLog::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('description', 'like', "%{$search}%")
                ->orWhere('action', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->when(isset(AuditLog::CATEGORIES[$category]), fn (Builder $query) => $query->where('action', 'like', "{$category}.%"))
            ->when(! empty($filters['dari']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['dari']))
            ->when(! empty($filters['sampai']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['sampai']))
            ->when($facultyId, fn (Builder $query) => $query
                ->where('auditable_type', (new Proposal)->getMorphClass())
                ->whereIn('auditable_id', Proposal::query()->select('id')->whereHas('leader', fn (Builder $query) => $query->where('faculty_id', $facultyId))));
    }
}
