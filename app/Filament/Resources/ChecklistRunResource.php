<?php

namespace App\Filament\Resources;

use App\Filament\Occ;
use App\Filament\Resources\ChecklistRunResource\Pages;
use App\Models\Occ\ChecklistRun;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ChecklistRunResource extends Resource
{
    protected static ?string $model = ChecklistRun::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Staff operations';

    protected static ?string $navigationLabel = 'Checklists';

    protected static ?string $modelLabel = 'checklist';

    protected static ?int $navigationSort = 1;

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
            Tables\Columns\TextColumn::make('name')->wrap()->description(fn (ChecklistRun $r) => $r->cover_note),
            Tables\Columns\TextColumn::make('type')->badge(),
            Tables\Columns\TextColumn::make('submitter.name')->label('Submitted by')->placeholder('Not submitted'),
            Tables\Columns\TextColumn::make('submitted_at')->dateTime('d M H:i')->placeholder('-'),
            Tables\Columns\IconColumn::make('is_late')->label('Late')->boolean()->trueColor('danger')->falseColor('gray'),
        ])
            ->defaultSort('business_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('branch')->relationship('branch', 'name'),
                Tables\Filters\SelectFilter::make('type')->options(['opening' => 'Opening', 'closing' => 'Closing']),
                Tables\Filters\Filter::make('late')->query(fn ($query) => $query->where('is_late', true))->toggle(),
                Tables\Filters\Filter::make('date')
                    ->form([Forms\Components\DatePicker::make('on')])
                    ->query(fn ($query, array $data) => $query->when($data['on'] ?? null, fn ($q, $d) => $q->whereDate('business_date', $d))),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->icon('heroicon-o-eye')
                    ->modalHeading(fn (ChecklistRun $r) => "{$r->name}, {$r->business_date->format('d M Y')}")
                    ->modalContent(fn (ChecklistRun $r) => view('filament.occ.checklist-run', ['run' => $r->load('items.photos')]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChecklistRuns::route('/'),
        ];
    }
}
