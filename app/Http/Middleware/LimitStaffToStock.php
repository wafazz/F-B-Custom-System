<?php

namespace App\Http\Middleware;

use App\Filament\Resources\LeaveRequestResource;
use App\Filament\Resources\StockBatchResource;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel allow-list for non-HQ staff. Anything not listed is refused, so
 * pages added later are closed to them unless added here.
 */
class LimitStaffToStock
{
    public const ALLOWED = [
        'filament.admin.resources.stock-batches.*',
        'filament.admin.resources.stock-movements.*',
        'filament.admin.pages.change-password',
        'filament.admin.auth.*',
    ];

    /** What an owner without an admin role may open. */
    public const OWNER_ALLOWED = [
        'filament.admin.resources.checklist-runs.*',
        'filament.admin.resources.occ-tasks.*',
        'filament.admin.resources.leave-requests.*',
        'filament.admin.pages.change-password',
        'filament.admin.auth.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isOwnerOnly() && ! $request->routeIs(...self::OWNER_ALLOWED)) {
            if ($request->routeIs('filament.admin.pages.dashboard', 'filament.admin.home')) {
                return redirect(LeaveRequestResource::getUrl());
            }

            abort(403);
        }

        if (! $request->user()?->isStockOnlyStaff() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        if ($request->routeIs('filament.admin.pages.dashboard', 'filament.admin.home')) {
            return redirect(StockBatchResource::getUrl());
        }

        abort(403);
    }
}
