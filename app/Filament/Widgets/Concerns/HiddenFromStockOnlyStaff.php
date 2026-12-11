<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\User;

/** Business-wide figures and orders: HQ and admin only. */
trait HiddenFromStockOnlyStaff
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return ! ($user instanceof User && $user->isStockOnlyStaff());
    }
}
