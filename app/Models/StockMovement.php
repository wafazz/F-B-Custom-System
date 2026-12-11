<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMovement extends Model
{
    protected $fillable = [
        'branch_stock_id',
        'stock_batch_id',
        'user_id',
        'type',
        'quantity_change',
        'quantity_after',
        'reason',
        'moved_on',
        'reference_type',
        'reference_id',
    ];

    public function branchStock(): BelongsTo
    {
        return $this->belongsTo(BranchStock::class);
    }

    protected function casts(): array
    {
        return [
            'moved_on' => 'date',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
