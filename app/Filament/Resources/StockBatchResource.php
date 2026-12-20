<?php

namespace App\Filament\Resources;

use App\Filament\Actions\StockActions;
use App\Filament\Resources\StockBatchResource\Pages;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\Stock\BatchStockService;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Exceptions\Halt;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use RuntimeException;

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
                // Admins only (StockBatchPolicy::update). Staff change quantity through Stock In / Stock Out.
                Tables\Actions\EditAction::make()
                    ->modalHeading(fn (StockBatch $r): string => "Edit batch: {$r->batch_no}")
                    ->mutateRecordDataUsing(fn (array $data): array => [...$data, 'seen_quantity' => $data['quantity']])
                    ->form([
                        Forms\Components\Hidden::make('seen_quantity'),
                        Forms\Components\TextInput::make('batch_no')
                            ->label('Batch no.')
                            ->live(debounce: 400)
                            ->helperText(fn (Get $get, StockBatch $record): ?HtmlString => StockActions::batchNoStatus(
                                $get('batch_no'),
                                $record->branch_id,
                                $record->product_id,
                                $record,
                            ))
                            ->required()
                            ->maxLength(50),
                        Forms\Components\TextInput::make('quantity')
                            ->label('Qty left')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100000)
                            ->required()
                            ->helperText('A change here is recorded in Stock history.'),
                        Forms\Components\DatePicker::make('production_date')
                            ->required()
                            ->maxDate(fn () => today()),
                        Forms\Components\DatePicker::make('expiry_date')
                            ->required()
                            ->afterOrEqual('production_date'),
                    ])
                    ->using(function (StockBatch $record, array $data): StockBatch {
                        try {
                            return app(BatchStockService::class)->correct(
                                $record,
                                $data['batch_no'],
                                $data['production_date'],
                                $data['expiry_date'],
                                (int) $data['quantity'],
                                (int) $data['seen_quantity'],
                                auth()->id(),
                            );
                        } catch (RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            throw new Halt;
                        }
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
