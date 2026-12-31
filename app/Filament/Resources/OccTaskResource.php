<?php

namespace App\Filament\Resources;

use App\Filament\Occ;
use App\Filament\Resources\OccTaskResource\Pages;
use App\Models\Occ\OccTask;
use App\Services\Occ\OccWorkService;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class OccTaskResource extends Resource
{
    protected static ?string $model = OccTask::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-circle';

    protected static ?string $navigationGroup = 'Staff operations';

    protected static ?string $navigationLabel = 'Tasks';

    protected static ?string $modelLabel = 'task';

    protected static ?int $navigationSort = 2;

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
            Tables\Columns\TextColumn::make('business_date')->label('Date')->date('d M Y')->sortable(),
            Tables\Columns\TextColumn::make('branch.name')->sortable(),
            Tables\Columns\TextColumn::make('name')->searchable()->wrap()->description(fn (OccTask $r) => $r->cover_note),
            Tables\Columns\TextColumn::make('assignee.name')->label('Assigned to')->placeholder(fn (OccTask $r) => "Any {$r->role}"),
            Tables\Columns\TextColumn::make('status')->badge()
                ->formatStateUsing(fn (string $state) => OccTask::STATUSES[$state] ?? $state)
                ->color(fn (string $state) => ['done' => 'success', 'overdue' => 'danger', 'pending_approval' => 'warning'][$state] ?? 'gray'),
            Tables\Columns\TextColumn::make('submitter.name')->label('Submitted by')->placeholder('-'),
            Tables\Columns\IconColumn::make('is_late')->label('Late')->boolean()->trueColor('danger')->falseColor('gray'),
        ])
            ->defaultSort('business_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('branch')->relationship('branch', 'name'),
                Tables\Filters\SelectFilter::make('status')->options(OccTask::STATUSES),
                Tables\Filters\Filter::make('late')->query(fn ($query) => $query->where('is_late', true))->toggle(),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->icon('heroicon-o-eye')
                    ->modalHeading(fn (OccTask $r) => $r->name)
                    ->modalContent(fn (OccTask $r) => view('filament.occ.task', ['task' => $r->load('photos')]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                Tables\Actions\Action::make('approve')->color('success')->icon('heroicon-o-check')
                    ->visible(fn (OccTask $r) => $r->status === 'pending_approval')
                    ->requiresConfirmation()
                    ->action(fn (OccTask $r) => app(OccWorkService::class)->approveTask($r, Occ::user())),
                Tables\Actions\Action::make('reject')->color('danger')->icon('heroicon-o-x-mark')
                    ->visible(fn (OccTask $r) => $r->status === 'pending_approval')
                    ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(500)])
                    ->action(fn (OccTask $r, array $data) => app(OccWorkService::class)->rejectTask($r, Occ::user(), $data['reason'])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOccTasks::route('/'),
        ];
    }
}
