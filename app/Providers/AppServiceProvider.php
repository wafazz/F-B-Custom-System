<?php

namespace App\Providers;

use App\Events\OrderStatusChanged;
use App\Filament\Resources\StockBatchResource;
use App\Listeners\SendOrderPreparingPush;
use App\Models\Occ\ChecklistRun;
use App\Models\Occ\LeaveRequest;
use App\Models\Occ\OccTask;
use App\Models\Order;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // super_admin bypasses every gate / permission check so it can never
        // be locked out of newly added resources.
        Gate::before(fn ($user) => $user?->hasRole('super_admin') ? true : null);

        // Non-HQ staff get Stock in the admin, nothing else. Order is left to
        // OrderPolicy, because staff can also be customers viewing their own order.
        // Filament allows any model that has no policy, so deny here — new
        // resources are then closed to them by default.
        Gate::before(function ($user, string $ability, array $arguments) {
            $model = $arguments[0] ?? null;
            $class = is_object($model) ? $model::class : $model;
            if (! $user instanceof User || ! is_string($class) || ! is_subclass_of($class, Model::class)) {
                return null;
            }

            return $user->isStockOnlyStaff() && ! in_array($class, [Order::class, StockBatch::class, StockMovement::class], true)
                ? false
                : null;
        });

        // An owner who is not also an admin only gets the Operations records.
        Gate::before(function ($user, string $ability, array $arguments) {
            $model = $arguments[0] ?? null;
            $class = is_object($model) ? $model::class : $model;
            if (! $user instanceof User || ! is_string($class) || ! is_subclass_of($class, Model::class)) {
                return null;
            }

            return $user->isOwnerOnly() && ! in_array($class, [Order::class, ChecklistRun::class, OccTask::class, LeaveRequest::class], true)
                ? false
                : null;
        });

        Event::listen(OrderStatusChanged::class, SendOrderPreparingPush::class);

        // select2 for the Stock In / Stock Out popups (native selects with data-stock-select2).
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn (): View => view('filament.stock-select2'),
            StockBatchResource::class,
        );
    }
}
