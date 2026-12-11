<?php

namespace App\Filament\Resources\StockBatchResource\Pages;

use App\Filament\Actions\StockActions;
use App\Filament\Resources\StockBatchResource;
use Filament\Resources\Pages\ListRecords;

class ListStockBatches extends ListRecords
{
    protected static string $resource = StockBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StockActions::stockIn(),
            StockActions::stockOut(),
        ];
    }
}
