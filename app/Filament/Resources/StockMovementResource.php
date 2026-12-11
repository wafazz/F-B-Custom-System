<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockMovementResource\Pages;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Stock';

    protected static ?string $navigationLabel = 'History';

    protected static ?string $modelLabel = 'stock movement';

    protected static ?string $pluralModelLabel = 'Stock history';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('moved_on')
                    ->label('Date')
                    ->state(fn (StockMovement $r) => $r->moved_on ?? $r->created_at)
                    ->date('d M Y'),
                Tables\Columns\TextColumn::make('branchStock.product.name')->label('Product')->searchable()->wrap(),
                Tables\Columns\TextColumn::make('batch.batch_no')->label('Batch no.')->searchable()->fontFamily('mono')->placeholder('—'),
                Tables\Columns\TextColumn::make('quantity_change')
                    ->label('In / Out')
                    ->alignEnd()
                    ->formatStateUsing(fn (int $state): string => sprintf('%+d', $state))
                    ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('quantity_after')->label('Balance')->numeric()->alignEnd(),
                Tables\Columns\TextColumn::make('reason')->wrap()->placeholder('—'),
                Tables\Columns\TextColumn::make('user.name')->label('By')->placeholder('System'),
                Tables\Columns\TextColumn::make('branchStock.branch.name')->label('Branch'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('branch')
                    ->relationship('branchStock.branch', 'name', function (Builder $query): void {
                        /** @var User|null $user */
                        $user = auth()->user();
                        $ids = $user?->stockBranchIds();
                        if ($ids !== null) {
                            $query->whereIn('branches.id', $ids);
                        }
                    }),
                Tables\Filters\SelectFilter::make('direction')
                    ->options(['in' => 'In', 'out' => 'Out'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'in' => $query->where('quantity_change', '>', 0),
                        'out' => $query->where('quantity_change', '<', 0),
                        default => $query,
                    }),
            ])
            ->emptyStateHeading('No stock movements yet');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockMovements::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $ids = $user ? $user->stockBranchIds() : [];

        return parent::getEloquentQuery()
            ->with(['branchStock.product', 'branchStock.branch', 'batch', 'user'])
            ->when($ids !== null, fn (Builder $q) => $q->whereHas(
                'branchStock',
                fn (Builder $s) => $s->whereIn('branch_id', $ids),
            ));
    }
}
