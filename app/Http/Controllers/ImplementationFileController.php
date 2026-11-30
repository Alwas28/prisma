<?php

namespace App\Http\Controllers;

use App\Models\GrantOutput;
use App\Models\GrantReport;
use App\Models\Proposal;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduhan berkas pelaksanaan hibah (kontrak, laporan, bukti luaran) dari disk privat.
 */
class ImplementationFileController extends Controller
{
    public function contract(Proposal $proposal): StreamedResponse
    {
        Gate::authorize('view', $proposal);
        $contract = $proposal->contract;
        abort_unless($contract?->file_path, 404);

        return $this->download($contract->file_path, $contract->file_name);
    }

    /**
     * @param  string  $kind  "laporan" atau "keuangan"
     */
    public function report(Proposal $proposal, GrantReport $report, string $kind): StreamedResponse
    {
        abort_unless($report->proposal_id === $proposal->id, 404);
        Gate::authorize('view', $proposal);

        [$path, $name] = match ($kind) {
            'laporan' => [$report->file_path, $report->file_name],
            'keuangan' => [$report->financial_path, $report->financial_name],
            default => abort(404),
        };

        abort_unless($path, 404);

        return $this->download($path, $name);
    }

    public function output(Proposal $proposal, GrantOutput $output): StreamedResponse
    {
        abort_unless($output->proposal_id === $proposal->id && $output->evidence_path, 404);
        Gate::authorize('view', $proposal);

        return $this->download($output->evidence_path, $output->evidence_name);
    }

    private function download(string $path, ?string $name): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $name ?? basename($path));
    }
}
