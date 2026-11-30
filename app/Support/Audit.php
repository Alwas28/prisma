<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Pencatat audit log. Dipanggil pada setiap aksi sensitif:
 * Audit::log('decision.approved', $proposal, 'Proposal PDP-2027-0001 ditetapkan didanai', ['amount' => ...]).
 */
class Audit
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public static function log(string $action, ?Model $subject, string $description, array $properties = [], ?User $user = null): AuditLog
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::create([
            'user_id' => ($user ?? Auth::user())?->id,
            'action' => $action,
            'description' => Str::limit($description, 497),
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 497) : null,
        ]);
    }
}
