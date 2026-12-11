<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property string $batch_no
 * @property Carbon $production_date
 * @property Carbon $expiry_date
 * @property int $quantity
 */
class StockBatch extends Model
{
    public const EXPIRY_WARNING_DAYS = 30;

    protected $fillable = [
        'branch_id',
        'product_id',
        'batch_no',
        'production_date',
        'expiry_date',
        'quantity',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'production_date' => 'date',
            'expiry_date' => 'date',
            'quantity' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** In stock and not past its expiry date — the expiry date itself still sells. */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('quantity', '>', 0)->whereDate('expiry_date', '>=', today());
    }

    /** @param  list<int>|null  $branchIds  null = every branch */
    public function scopeForBranches(Builder $query, ?array $branchIds): Builder
    {
        return $branchIds === null ? $query : $query->whereIn('branch_id', $branchIds);
    }

    public function isExpired(): bool
    {
        return $this->expiry_date->lt(today());
    }

    public function isExpiringSoon(): bool
    {
        return ! $this->isExpired()
            && $this->expiry_date->lte(today()->addDays(self::EXPIRY_WARNING_DAYS));
    }
}
