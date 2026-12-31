<?php

namespace App\Filament;

use App\Models\Branch;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Get;

/** Form pieces shared by the Operations screens. */
class Occ
{
    public const FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public static function user(): ?User
    {
        return auth()->user();
    }

    public static function isHqAdmin(): bool
    {
        return self::user()?->hasAnyRole(['super_admin', 'hq_admin']) ?? false;
    }

    public static function isOccAdmin(): bool
    {
        return self::user()?->isOccAdmin() ?? false;
    }

    /** @return list<Forms\Components\Component> */
    public static function scheduleFields(): array
    {
        return [
            Forms\Components\Select::make('branch_id')->label('Branch')
                ->options(fn () => Branch::orderBy('name')->pluck('name', 'id'))
                ->placeholder('All branches'),
            Forms\Components\Select::make('frequency')->options(self::FREQUENCIES)->required()->default('daily')->live(),
            Forms\Components\Select::make('weekday')->label('Day of week')->options(self::WEEKDAYS)
                ->visible(fn (Get $get) => $get('frequency') === 'weekly')
                ->required(fn (Get $get) => $get('frequency') === 'weekly'),
            Forms\Components\TextInput::make('month_day')->label('Day of month')->numeric()->minValue(1)->maxValue(31)
                ->helperText('Past the end of a month, it runs on the last day.')
                ->visible(fn (Get $get) => $get('frequency') === 'monthly')
                ->required(fn (Get $get) => $get('frequency') === 'monthly'),
            Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
        ];
    }
}
