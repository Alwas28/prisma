<?php

namespace App\Http\Controllers;

use App\Models\ResearchRecordDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResearchDocumentController extends Controller
{
    /**
     * Unduh dokumen pendukung rekam riset dari penyimpanan privat (pemilik, admin, dan peninjau laporan).
     */
    public function __invoke(ResearchRecordDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document->record);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }
}
