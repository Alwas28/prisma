<?php

namespace App\Http\Controllers;

use App\Models\TktAssessment;
use App\Models\TktEvidence;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TktEvidenceController extends Controller
{
    /**
     * Unduh bukti TKT dari penyimpanan privat setelah memeriksa izin melihat asesmen.
     */
    public function __invoke(TktAssessment $assessment, TktEvidence $evidence): StreamedResponse
    {
        abort_unless($evidence->tkt_assessment_id === $assessment->id, 404);
        Gate::authorize('view', $assessment);
        abort_unless(Storage::disk('local')->exists($evidence->path), 404);

        return Storage::disk('local')->download($evidence->path, $evidence->original_name);
    }
}
