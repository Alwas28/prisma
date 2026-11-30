<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Research\PublicPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserPhotoController extends Controller
{
    /**
     * Foto profil: terlihat oleh pengguna yang login, dan oleh publik hanya untuk dosen yang tampil di Portal Riset.
     */
    public function __invoke(Request $request, User $user): StreamedResponse
    {
        abort_unless($user->photo_path && Storage::disk('local')->exists($user->photo_path), 404);
        abort_unless($request->user() || (PublicPortal::isOpenTo(null) && PublicPortal::isListed($user)), 404);

        return Storage::disk('local')->response($user->photo_path, null, [
            'Cache-Control' => ($request->user() ? 'private' : 'public').', max-age=86400',
        ]);
    }
}
