<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockBatchResource\Pages;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\Stock\BatchStockService;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockBatchResource extends Resource
{
    protected static ?string $model = StockBatch::class;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationGroup = 'Stock';

    protected static ?string $navigationLabel = 'Batches';

    protected static ?string $modelLabel = 'batch';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('product.name')->searchable()->wrap(),
                Tables\Columns\TextColumn::make('batch_no')->label('Batch no.')->searchable()->fontFamily('mono'),
                Tables\Columns\TextColumn::make('quantity')->label('Qty left')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('production_date')->label('Produced')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('expiry_date')
                    ->label('Expires')
                    ->date('d M Y')
                    ->sortable()
                    ->color(fn (StockBatch $r): ?string => match (true) {
                        $r->isExpired() => 'danger',
                        $r->isExpiringSoon() => 'warning',
                        default => null,
                    })
                    ->description(fn (StockBatch $r): ?string => match (true) {
                        $r->isExpired() => 'Expired, write off',
                        $r->isExpiringSoon() => 'Expiring soon',
                        default => null,
                    }),
                Tables\Columns\TextColumn::make('branch.name')->label('Branch')->sortable(),
            ])
            ->defaultSort('expiry_date')
            ->filters([
                Tables\Filters\SelectFilter::make('branch')
                    ->relationship('branch', 'name', function (Builder $query): void {
                        /** @var User|null $user */
                        $user = auth()->user();
                        $ids = $user?->stockBranchIds();
                        if ($ids !== null) {
                            $query->whereIn('branches.id', $ids);
                        }
                    }),
                Tables\Filters\SelectFilter::make('expiry')
                    ->options(['soon' => 'Expiring in 30 days', 'expired' => 'Expired'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'expired' => $query->whereDate('expiry_date', '<', today()),
                        'soon' => $query->whereDate('expiry_date', '>=', today())
                            ->whereDate('expiry_date', '<=', today()->addDays(StockBatch::EXPIRY_WARNING_DAYS)),
                        default => $query,
                    }),
                Tables\Filters\Filter::make('in_stock')
                    ->label('Hide finished batches')
                    ->query(fn (Builder $query): Builder => $query->where('quantity', '>', 0))
                    ->default(),
            ])
            ->actions([
                // Dates only: quantity moves through Stock In / Stock Out so every change has a movement row.
                Tables\Actions\EditAction::make()
                    ->label('Edit dates')
                    ->modalHeading(fn (StockBatch $r): string => "Edit dates: {$r->batch_no}")
                    ->form([
                        Forms\Components\DatePicker::make('production_date')
                            ->required()
                            ->maxDate(fn () => today()),
                        Forms\Components\DatePicker::make('expiry_date')
                            ->required()
                            ->afterOrEqual('production_date'),
                    ])
                    ->using(function (StockBatch $record, array $data): StockBatch {
                        app(BatchStockService::class)->updateDates($record, $data['production_date'], $data['expiry_date']);

                        return $record;
                    }),
            ])
            ->emptyStateHeading('No batches in stock')
            ->emptyStateDescription('Use Stock In to record the first batch.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockBatches::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();

        $ids = $user ? $user->stockBranchIds() : [];

        return parent::getEloquentQuery()
            ->with(['product', 'branch'])
            ->when($ids !== null, fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }
}
