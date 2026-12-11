<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\Stock\BatchStockService;
use Illuminate\Console\Command;

class SyncStockBatches extends Command
{
    protected $signature = 'stock:sync-batches';

    protected $description = 'Take batches that expired overnight out of sellable stock';

    public function handle(BatchStockService $service): int
    {
        $products = Product::query()->where('track_batches', true)->get();
        $products->each(fn (Product $product) => $service->syncProduct($product));
        $this->info("Synced {$products->count()} products.");

        return self::SUCCESS;
    }
}
