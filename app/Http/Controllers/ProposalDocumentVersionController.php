<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalDocumentVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProposalDocumentVersionController extends Controller
{
    /**
     * Unduh dokumen proposal versi lama setelah memeriksa izin melihat proposal.
     */
    public function __invoke(Proposal $proposal, ProposalDocumentVersion $version): StreamedResponse
    {
        abort_unless($version->proposal_id === $proposal->id, 404);
        Gate::authorize('view', $proposal);
        abort_unless(Storage::disk('local')->exists($version->path), 404);

        return Storage::disk('local')->download($version->path, $version->original_name);
    }
}
