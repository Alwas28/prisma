<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProposalDocumentController extends Controller
{
    /**
     * Unduh dokumen proposal dari penyimpanan privat setelah memeriksa izin melihat proposal.
     */
    public function __invoke(Proposal $proposal, ProposalDocument $document): StreamedResponse
    {
        abort_unless($document->proposal_id === $proposal->id, 404);
        Gate::authorize('view', $proposal);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }
}
