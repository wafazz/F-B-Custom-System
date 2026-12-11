<?php

namespace App\Models;

use App\Services\Stock\BatchStockService;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'description',
        'sku',
        'base_price',
        'tumbler_discount',
        'sst_applicable',
        'image',
        'gallery',
        'calories',
        'prep_time_minutes',
        'status',
        'track_batches',
        'available_web',
        'available_pwa',
        'available_mobile',
        'is_featured',
        'badge_label',
        'avg_rating',
        'reviews_count',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'gallery' => 'array',
            'base_price' => 'decimal:2',
            'tumbler_discount' => 'decimal:2',
            'sst_applicable' => 'boolean',
            'is_featured' => 'boolean',
            'track_batches' => 'boolean',
            'available_web' => 'boolean',
            'available_pwa' => 'boolean',
            'available_mobile' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (empty($product->slug)) {
                $product->slug = Str::slug($product->name);
            }
        });

        static::updated(function (Product $product) {
            if ($product->wasChanged('track_batches') && $product->track_batches) {
                app(BatchStockService::class)->syncProduct($product);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsToMany<ModifierGroup, $this> */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group')
            ->withPivot('sort_order')
            ->orderBy('product_modifier_group.sort_order')
            ->orderBy('modifier_groups.sort_order')
            ->orderBy('modifier_groups.id')
            ->withTimestamps();
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_product')
            ->withPivot(['is_available', 'price_override'])
            ->withTimestamps();
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(BranchStock::class);
    }

    /** @return HasMany<StockBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /** Products that are visible AND in stock at the given branch. */
    public function scopeAvailableAtBranch(Builder $query, int $branchId): Builder
    {
        return $query->where('status', 'active')
            ->whereHas('branches', fn ($q) => $q
                ->where('branches.id', $branchId)
                ->where('branch_product.is_available', true))
            ->where(function (Builder $q) use ($branchId) {
                // Batch-tracked with nothing recorded yet counts as out of stock.
                $q->where(fn (Builder $untracked) => $untracked
                    ->where('track_batches', false)
                    ->whereDoesntHave('stocks', fn ($s) => $s
                        ->where('branch_id', $branchId)
                        ->where('track_quantity', true)))
                    ->orWhereHas('stocks', fn ($s) => $s
                        ->where('branch_id', $branchId)
                        ->where('is_available', true)
                        ->where(function (Builder $sq) {
                            $sq->where('track_quantity', false)
                                ->orWhere('quantity', '>', 0);
                        }));
            });
    }

    /**
     * Products visible on a branch menu regardless of current stock level.
     * The "Out of stock" watermark on the storefront depends on this — the
     * card needs to render so the customer sees what's coming back, just
     * with the order button disabled.
     */
    public function scopeVisibleAtBranch(Builder $query, int $branchId): Builder
    {
        return $query->where('status', 'active')
            ->whereHas('branches', fn ($q) => $q
                ->where('branches.id', $branchId)
                ->where('branch_product.is_available', true));
    }

    /** True if the product is orderable at the branch right now (stock-aware). */
    public function inStockAtBranch(int $branchId): bool
    {
        /** @var BranchStock|null $stock */
        $stock = $this->stocks->firstWhere('branch_id', $branchId);
        if ($stock === null) {
            return ! $this->track_batches;
        }
        if (! $stock->is_available) {
            return false;
        }
        if (! $stock->track_quantity) {
            return true;
        }

        return $stock->quantity > 0;
    }

    public function priceForBranch(int $branchId): float
    {
        $override = $this->branches
            ->firstWhere('id', $branchId)
            ?->getRelationValue('pivot')
            ?->getAttribute('price_override');

        return (float) ($override ?? $this->base_price);
    }
}
