<?php

namespace App\Filament\Actions;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\Stock\BatchStockService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\HtmlString;
use RuntimeException;

class StockActions
{
    public static function stockIn(): Action
    {
        return Action::make('stockIn')
            ->label('Stock In')
            ->icon('heroicon-o-arrow-down-tray')
            ->authorize(fn (): bool => self::user()->canManageStock())
            ->modalSubmitActionLabel('Record Stock In')
            ->form([Forms\Components\Grid::make(['default' => 1, 'sm' => 2])->schema([
                self::branchSelect()
                    ->afterStateUpdated(fn (Set $set) => $set('product_id', null)),
                self::productSelect()
                    ->live()
                    ->helperText('Not listed? HQ switches on "Track batches" in Products.'),
                Forms\Components\TextInput::make('batch_no')
                    ->label('Batch no.')
                    ->hint(fn (Get $get): string => self::highestBatchHint($get))
                    ->live(debounce: 400)
                    ->helperText(fn (Get $get): ?HtmlString => self::batchNoStatus(
                        $get('batch_no'),
                        $get('branch_id'),
                        $get('product_id'),
                    ))
                    ->required()
                    ->maxLength(50),
                self::quantityInput(),
                Forms\Components\DatePicker::make('production_date')
                    ->required()
                    ->maxDate(fn () => today()),
                Forms\Components\DatePicker::make('expiry_date')
                    ->required()
                    ->afterOrEqual('production_date'),
                self::movedOn('Date in'),
                self::note(),
            ])])
            ->action(function (array $data): void {
                self::assertBranch((int) $data['branch_id']);
                self::attempt(function () use ($data) {
                    $batch = app(BatchStockService::class)->stockIn(
                        (int) $data['branch_id'],
                        Product::findOrFail($data['product_id']),
                        $data['batch_no'],
                        $data['production_date'],
                        $data['expiry_date'],
                        (int) $data['quantity'],
                        $data['moved_on'],
                        $data['note'] ?? null,
                        auth()->id(),
                    );

                    return "Batch {$batch->batch_no}: {$batch->quantity} in stock";
                });
            });
    }

    public static function stockOut(): Action
    {
        return Action::make('stockOut')
            ->label('Stock Out')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->authorize(fn (): bool => self::user()->canManageStock())
            ->modalSubmitActionLabel('Record Stock Out')
            ->modalDescription('Orders deduct automatically. Use this for damaged, expired or sample stock.')
            ->form([Forms\Components\Grid::make(['default' => 1, 'sm' => 2])->schema([
                self::branchSelect()
                    ->afterStateUpdated(function (Set $set) {
                        $set('product_id', null);
                        $set('stock_batch_id', null);
                    }),
                self::productSelect()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $set(
                        'stock_batch_id',
                        array_key_first(self::batchOptions($get)),
                    )),
                Forms\Components\Select::make('stock_batch_id')
                    ->label('Batch')
                    ->options(fn (Get $get): array => self::batchOptions($get))
                    ->placeholder(fn (Get $get): string => $get('product_id') && self::batchOptions($get) === []
                        ? 'No stock left for this product'
                        : 'Select a batch')
                    ->helperText('Earliest expiry first.')
                    ->required()
                    ->native()
                    ->extraInputAttributes(['data-stock-select2' => 'true']),
                self::quantityInput(),
                Forms\Components\Select::make('reason')
                    ->options(array_combine(
                        array_keys(BatchStockService::OUT_REASONS),
                        array_keys(BatchStockService::OUT_REASONS),
                    ))
                    ->live()
                    ->required()
                    ->native()
                    ->extraInputAttributes(['data-stock-select2' => 'true']),
                self::movedOn('Date out'),
                self::note()
                    ->required(fn (Get $get): bool => in_array($get('reason'), ['Correction', 'Other'], true)),
            ])])
            ->action(function (array $data): void {
                $batch = StockBatch::query()
                    ->forBranches(self::user()->stockBranchIds())
                    ->findOrFail($data['stock_batch_id']);

                self::attempt(function () use ($batch, $data) {
                    $batch = app(BatchStockService::class)->stockOut(
                        $batch,
                        (int) $data['quantity'],
                        $data['reason'],
                        $data['moved_on'],
                        $data['note'] ?? null,
                        auth()->id(),
                    );

                    return "Batch {$batch->batch_no}: {$batch->quantity} left";
                });
            });
    }

    protected static function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /** @return array<int, string> */
    protected static function branchOptions(): array
    {
        $ids = self::user()->stockBranchIds();

        return Branch::query()
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    protected static function branchSelect(): Forms\Components\Select
    {
        return Forms\Components\Select::make('branch_id')
            ->label('Branch')
            ->options(fn (): array => self::branchOptions())
            ->default(fn (): ?int => count($options = self::branchOptions()) === 1 ? array_key_first($options) : null)
            ->live()
            ->required()
            ->native()
            ->extraInputAttributes(['data-stock-select2' => 'true']);
    }

    protected static function productSelect(): Forms\Components\Select
    {
        return Forms\Components\Select::make('product_id')
            ->label('Product')
            ->options(fn (Get $get): array => $get('branch_id')
                ? Product::query()
                    ->where('track_batches', true)
                    ->where(fn ($q) => $q
                        ->whereHas('branches', fn ($b) => $b->where('branches.id', $get('branch_id')))
                        ->orWhereHas('batches', fn ($b) => $b->where('branch_id', $get('branch_id'))))
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all()
                : [])
            ->required()
            ->native()
            ->extraInputAttributes(['data-stock-select2' => 'true']);
    }

    /** @return array<int, string> */
    protected static function batchOptions(Get $get): array
    {
        if (! $get('branch_id') || ! $get('product_id')) {
            return [];
        }

        return StockBatch::query()
            ->forBranches(self::user()->stockBranchIds())
            ->where('branch_id', $get('branch_id'))
            ->where('product_id', $get('product_id'))
            ->where('quantity', '>', 0)
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (StockBatch $b) => [$b->id => sprintf(
                '%s · %s %s · %d left',
                $b->batch_no,
                $b->isExpired() ? 'EXPIRED' : 'expires',
                $b->expiry_date->format('d M Y'),
                $b->quantity,
            )])
            ->all();
    }

    /** Highest batch no. recorded, narrowed to the branch and product picked so far. */
    protected static function highestBatchHint(Get $get): string
    {
        // batch_no is free text, so SQL max() would rank B9 above B10.
        $highest = StockBatch::query()
            ->forBranches(self::user()->stockBranchIds())
            ->when($get('branch_id'), fn ($q, $id) => $q->where('branch_id', $id))
            ->when($get('product_id'), fn ($q, $id) => $q->where('product_id', $id))
            ->distinct()
            ->pluck('batch_no')
            ->sort(SORT_NATURAL)
            ->last();

        return $highest === null ? 'No batch yet' : "Highest: {$highest}";
    }

    /**
     * Says, while typing, whether the batch no. is new for the branch and product.
     * Pass the batch being edited so it does not clash with itself.
     */
    public static function batchNoStatus(mixed $batchNo, mixed $branchId, mixed $productId, ?StockBatch $editing = null): ?HtmlString
    {
        // Same clean-up as BatchStockService::stockIn(), so both compare the same value.
        $batchNo = mb_strtoupper(trim((string) $batchNo));
        if ($batchNo === '' || $batchNo === $editing?->batch_no) {
            return null;
        }
        if (! $branchId || ! $productId) {
            return new HtmlString('Pick a branch and product to check this batch no.');
        }

        $batch = StockBatch::query()
            ->forBranches(self::user()->stockBranchIds())
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->where('batch_no', $batchNo)
            ->when($editing, fn ($q) => $q->whereKeyNot($editing->id))
            ->first();

        [$color, $status, $detail] = $batch === null
            ? ['success', 'AVAILABLE', $editing ? 'You can use this no.' : 'New batch, you can proceed.']
            : ['danger', 'ALREADY EXISTS', sprintf(
                'Produced %s, expires %s, %d left. %s',
                $batch->production_date->format('d M Y'),
                $batch->expiry_date->format('d M Y'),
                $batch->quantity,
                $editing ? 'Enter another no.' : 'Use the same dates to add to it, or enter another no.',
            )];

        return new HtmlString(
            "<span role=\"status\"><strong style=\"color: rgb(var(--{$color}-600))\">{$status}</strong> · {$detail}</span>",
        );
    }

    protected static function quantityInput(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('quantity')
            ->label('Qty')
            ->integer()
            ->minValue(1)
            ->maxValue(100000)
            ->required();
    }

    protected static function movedOn(string $label): Forms\Components\DatePicker
    {
        return Forms\Components\DatePicker::make('moved_on')
            ->label($label)
            ->default(fn () => today()->toDateString())
            ->maxDate(fn () => today())
            ->required();
    }

    protected static function note(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('note')->maxLength(200);
    }

    /** Never trust the posted branch: staff may only touch their own. */
    protected static function assertBranch(int $branchId): void
    {
        $ids = self::user()->stockBranchIds();
        abort_unless($ids === null || in_array($branchId, $ids, true), 403);
    }

    /** Show a refused movement as a notification and keep the form open. */
    protected static function attempt(callable $callback): void
    {
        try {
            $title = $callback();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }

        Notification::make()->title($title)->success()->send();
    }
}
