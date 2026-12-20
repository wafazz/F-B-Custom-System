<?php

namespace App\Services\Stock;

use App\Events\BranchStockChanged;
use App\Models\BranchStock;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Stock in/out for products that track batches. For these products
 * branch_stock.quantity is always the sum of the unexpired batches, so the
 * existing menu, POS and low-stock checks keep working unchanged.
 */
class BatchStockService
{
    /** Reasons staff can pick on Stock Out => stock_movements.type. */
    public const OUT_REASONS = [
        'Damaged' => 'wastage',
        'Expired' => 'wastage',
        'Sample' => 'wastage',
        'Correction' => 'adjustment',
        'Other' => 'adjustment',
    ];

    public function stockIn(
        int $branchId,
        Product $product,
        string $batchNo,
        string $productionDate,
        string $expiryDate,
        int $quantity,
        string $movedOn,
        ?string $note = null,
        ?int $userId = null,
    ): StockBatch {
        $this->assertQuantity($quantity);
        if (! $product->track_batches) {
            throw new RuntimeException("{$product->name} does not track batches.");
        }
        if (Carbon::parse($expiryDate)->lt(Carbon::parse($productionDate))) {
            throw new RuntimeException('Expiry date cannot be before the production date.');
        }
        $batchNo = mb_strtoupper(trim($batchNo));

        return DB::transaction(function () use ($branchId, $product, $batchNo, $productionDate, $expiryDate, $quantity, $movedOn, $note, $userId) {
            $stock = $this->lockStock($branchId, $product->id);

            $batch = StockBatch::query()->firstOrCreate(
                ['branch_id' => $branchId, 'product_id' => $product->id, 'batch_no' => $batchNo],
                ['production_date' => $productionDate, 'expiry_date' => $expiryDate, 'quantity' => 0, 'created_by' => $userId],
            );

            // Same number, different dates is a typo in one of the two — never merge them.
            if (! $batch->production_date->isSameDay($productionDate) || ! $batch->expiry_date->isSameDay($expiryDate)) {
                throw new RuntimeException(sprintf(
                    'Batch %s is already recorded with production %s and expiry %s.',
                    $batchNo,
                    $batch->production_date->format('d M Y'),
                    $batch->expiry_date->format('d M Y'),
                ));
            }

            $this->move($stock, $batch, 'restock', $quantity, $this->reason('Stock in', $note), $batch, $userId, $movedOn);
            $stock->last_restocked_at = now();
            $this->sync($stock);

            return $batch;
        });
    }

    public function stockOut(
        StockBatch $batch,
        int $quantity,
        string $reason,
        string $movedOn,
        ?string $note = null,
        ?int $userId = null,
    ): StockBatch {
        $this->assertQuantity($quantity);
        $type = self::OUT_REASONS[$reason] ?? throw new RuntimeException('Pick a reason.');
        if (in_array($reason, ['Correction', 'Other'], true) && blank($note)) {
            throw new RuntimeException('Add a note explaining this stock out.');
        }

        return DB::transaction(function () use ($batch, $quantity, $type, $reason, $movedOn, $note, $userId) {
            $stock = $this->lockStock($batch->branch_id, $batch->product_id);
            $batch = StockBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($batch->quantity < $quantity) {
                throw new RuntimeException("Only {$batch->quantity} left in batch {$batch->batch_no}.");
            }

            $this->move($stock, $batch, $type, -$quantity, $this->reason($reason, $note), $batch, $userId, $movedOn);
            $this->sync($stock);

            return $batch;
        });
    }

    /** Deduct a sale, earliest expiry first. Expired batches are never sold. */
    public function sell(int $branchId, Product $product, int $quantity, Order $order, ?int $userId = null): void
    {
        $this->assertQuantity($quantity);

        DB::transaction(function () use ($branchId, $product, $quantity, $order, $userId) {
            $stock = $this->lockStock($branchId, $product->id);
            $batches = StockBatch::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $product->id)
                ->sellable()
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($batches->sum('quantity') < $quantity) {
                throw new RuntimeException("Insufficient stock for {$product->name}.");
            }

            foreach ($batches as $batch) {
                $take = min($quantity, $batch->quantity);
                $this->move($stock, $batch, 'sale', -$take, "order {$order->number}", $order, $userId);
                $quantity -= $take;
                if ($quantity === 0) {
                    break;
                }
            }
            $this->sync($stock);
        });
    }

    /** Put a cancelled order's units back into the exact batches they came from. */
    public function restoreOrder(Order $order): void
    {
        $sales = StockMovement::query()
            ->where('reference_type', $order->getMorphClass())
            ->where('reference_id', $order->getKey())
            ->where('type', 'sale')
            ->whereNotNull('stock_batch_id')
            ->get();

        foreach ($sales as $sale) {
            DB::transaction(function () use ($sale, $order) {
                $stock = BranchStock::query()->lockForUpdate()->findOrFail($sale->branch_stock_id);
                $batch = StockBatch::query()->lockForUpdate()->findOrFail($sale->stock_batch_id);
                $this->move($stock, $batch, 'adjustment', -$sale->quantity_change, "cancel {$order->number}", $order);
                $this->sync($stock);
            });
        }
    }

    /**
     * Admin fix for a batch keyed in wrong. A quantity change is written to stock
     * history as an adjustment, and the branch count is recounted under the same lock
     * because a new expiry can also put units back on, or take them off, sale.
     *
     * @param  int  $seenQuantity  quantity shown when the form was opened, so a sale made
     *                             in the meantime is never overwritten
     */
    public function correct(
        StockBatch $batch,
        string $batchNo,
        string $productionDate,
        string $expiryDate,
        int $quantity,
        int $seenQuantity,
        ?int $userId = null,
    ): StockBatch {
        if ($quantity < 0) {
            throw new RuntimeException('Quantity cannot be below 0.');
        }
        $batchNo = mb_strtoupper(trim($batchNo));
        if ($batchNo === '') {
            throw new RuntimeException('Enter a batch no.');
        }

        return DB::transaction(function () use ($batch, $batchNo, $productionDate, $expiryDate, $quantity, $seenQuantity, $userId) {
            $stock = $this->lockStock($batch->branch_id, $batch->product_id);
            $batch = StockBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($quantity !== $seenQuantity && $batch->quantity !== $seenQuantity) {
                throw new RuntimeException("Stock changed while you were editing: {$batch->quantity} left now. Close and open Edit again.");
            }

            $taken = StockBatch::query()
                ->where('branch_id', $batch->branch_id)
                ->where('product_id', $batch->product_id)
                ->where('batch_no', $batchNo)
                ->whereKeyNot($batch->id)
                ->exists();
            if ($taken) {
                throw new RuntimeException("Batch {$batchNo} already exists for this product at this branch.");
            }

            $batch->update(['batch_no' => $batchNo, 'production_date' => $productionDate, 'expiry_date' => $expiryDate]);
            if ($quantity !== $seenQuantity) {
                $this->move($stock, $batch, 'adjustment', $quantity - $seenQuantity, 'Admin edit', $batch, $userId);
            }
            $this->sync($stock);

            return $batch;
        });
    }

    /**
     * Recount a batch-tracked product at every branch that carries it. Run when
     * tracking is switched on, and nightly so stock that expired overnight stops
     * showing as available.
     */
    public function syncProduct(Product $product): void
    {
        $branchIds = $product->branches()->pluck('branches.id')
            ->merge($product->stocks()->pluck('branch_id'))
            ->unique();

        foreach ($branchIds as $branchId) {
            DB::transaction(fn () => $this->sync($this->lockStock((int) $branchId, $product->id)));
        }
    }

    protected function lockStock(int $branchId, int $productId): BranchStock
    {
        $stock = BranchStock::query()->firstOrCreate(
            ['branch_id' => $branchId, 'product_id' => $productId],
            ['quantity' => 0, 'low_threshold' => 5, 'is_available' => true, 'track_quantity' => true],
        );

        return BranchStock::query()->lockForUpdate()->findOrFail($stock->id);
    }

    protected function move(
        BranchStock $stock,
        StockBatch $batch,
        string $type,
        int $delta,
        string $reason,
        Model $reference,
        ?int $userId = null,
        ?string $movedOn = null,
    ): void {
        // Re-read under the branch_stock lock so a concurrent change isn't overwritten.
        $batch->refresh();
        $batch->update(['quantity' => $batch->quantity + $delta]);

        $stock->movements()->create([
            'stock_batch_id' => $batch->id,
            'user_id' => $userId,
            'type' => $type,
            'quantity_change' => $delta,
            'quantity_after' => $batch->quantity,
            'reason' => $reason,
            'moved_on' => $movedOn ?? today()->toDateString(),
            'reference_type' => $reference->getMorphClass(),
            'reference_id' => $reference->getKey(),
        ]);
    }

    /** branch_stock.quantity = unexpired batches; broadcast if that flips availability. */
    protected function sync(BranchStock $stock): void
    {
        // Tracking may have been switched off since; its count is then managed by hand.
        if (! Product::withTrashed()->whereKey($stock->product_id)->value('track_batches')) {
            return;
        }

        $wasAvailable = $stock->is_available && (! $stock->track_quantity || $stock->quantity > 0);

        $stock->quantity = (int) StockBatch::query()
            ->where('branch_id', $stock->branch_id)
            ->where('product_id', $stock->product_id)
            ->sellable()
            ->sum('quantity');
        $stock->track_quantity = true;
        $stock->save();

        $nowAvailable = $stock->is_available && $stock->quantity > 0;
        if ($wasAvailable !== $nowAvailable) {
            event(new BranchStockChanged($stock->branch_id, $stock->product_id, $nowAvailable, $stock->quantity));
        }
    }

    protected function assertQuantity(int $quantity): void
    {
        if ($quantity < 1) {
            throw new RuntimeException('Quantity must be at least 1.');
        }
    }

    protected function reason(string $label, ?string $note): string
    {
        return blank($note) ? $label : "{$label}: {$note}";
    }
}
