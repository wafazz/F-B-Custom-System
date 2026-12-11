<?php

namespace App\Http\Middleware;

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

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isStockOnlyStaff() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        if ($request->routeIs('filament.admin.pages.dashboard', 'filament.admin.home')) {
            return redirect(StockBatchResource::getUrl());
        }

        abort(403);
    }
}
