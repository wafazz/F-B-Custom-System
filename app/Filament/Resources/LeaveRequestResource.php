<?php

namespace App\Filament\Resources;

use App\Filament\Occ;
use App\Filament\Resources\LeaveRequestResource\Pages;
use App\Models\Occ\LeaveRequest;
use App\Services\Occ\LeaveService;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LeaveRequestResource extends Resource
{
    protected static ?string $model = LeaveRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Staff operations';

    protected static ?string $navigationLabel = 'Leave';

    protected static ?string $modelLabel = 'leave request';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return Occ::isOccAdmin();
    }

    public static function canView(Model $record): bool
    {
        return Occ::isOccAdmin();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('user.name')->label('Staff')->searchable(),
            Tables\Columns\TextColumn::make('branch.name')->placeholder('HQ'),
            Tables\Columns\TextColumn::make('type')->formatStateUsing(fn (string $state) => LeaveRequest::TYPES[$state] ?? $state),
            Tables\Columns\TextColumn::make('start_date')->label('From')->date('d M Y')->sortable(),
            Tables\Columns\TextColumn::make('end_date')->label('To')->date('d M Y'),
            Tables\Columns\TextColumn::make('replacement.name')->label('Replacement'),
            Tables\Columns\TextColumn::make('reason')->wrap()->description(fn (LeaveRequest $r) => $r->reject_reason ? "Rejected: {$r->reject_reason}" : null),
            Tables\Columns\TextColumn::make('status')->badge()
                ->formatStateUsing(fn (string $state) => LeaveRequest::STATUSES[$state] ?? $state)
                ->color(fn (string $state) => ['approved' => 'success', 'rejected' => 'danger', 'awaiting_final' => 'warning'][$state] ?? 'gray'),
        ])
            ->defaultSort('start_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(LeaveRequest::STATUSES),
                Tables\Filters\SelectFilter::make('branch')->relationship('branch', 'name'),
            ])
            ->actions([
                Tables\Actions\Action::make('attachment')->icon('heroicon-o-paper-clip')
                    ->visible(fn (LeaveRequest $r) => $r->attachment_path !== null)
                    ->url(fn (LeaveRequest $r) => route('staff.leave.attachment', $r)),
                Tables\Actions\Action::make('approve')->color('success')->icon('heroicon-o-check')
                    ->visible(fn (LeaveRequest $r) => app(LeaveService::class)->actionFor($r, Occ::user()) === 'final')
                    ->requiresConfirmation()
                    ->action(fn (LeaveRequest $r) => app(LeaveService::class)->approve($r, Occ::user())),
                Tables\Actions\Action::make('reject')->color('danger')->icon('heroicon-o-x-mark')
                    ->visible(fn (LeaveRequest $r) => app(LeaveService::class)->canReject($r, Occ::user()))
                    ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(500)])
                    ->action(fn (LeaveRequest $r, array $data) => app(LeaveService::class)->reject($r, Occ::user(), $data['reason'])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveRequests::route('/'),
        ];
    }
}
