<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Occ\OccAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaff
{
    private const ROLE_LABELS = ['hq_admin' => 'HQ admin', 'ops_manager' => 'Operations manager', 'mkt_manager' => 'Marketing manager'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->isStaffMember(), 403);

        // Shown in the header of every staff page.
        Inertia::share('staff', function () use ($user): array {
            $branches = $user->branches()->wherePivot('is_active', true)->orderByDesc('branch_staff.is_primary')->pluck('branches.name')->all();

            return [
                'role' => $user->getRoleNames()->intersect(User::STAFF_ROLES)
                    ->map(fn (string $role): string => self::ROLE_LABELS[$role] ?? Str::ucfirst(str_replace('_', ' ', $role)))->implode(', '),
                'branches' => $branches,
                'needs_branch' => $branches === [] && $user->hasAnyRole(OccAccess::FLOOR_ROLES),
            ];
        });

        return $next($request);
    }
}
