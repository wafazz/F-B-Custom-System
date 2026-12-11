<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Events\OrderQueuedForDineIn;
use App\Events\OrderReadyForDineIn;
use App\Events\OrderStatusChanged;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Enums\PaymentStatus;
use App\Notifications\OrderCancelledNotification;
use App\Notifications\OrderReadyNotification;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Push\PushService;
use App\Services\Referrals\ReferralService;
use App\Services\Settings\SettingsRepository;
use App\Services\Stock\BatchStockService;
use App\Services\Vouchers\VoucherService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderService
{
    public function __construct(
        protected VoucherService $vouchers,
        protected LoyaltyService $loyalty,
        protected PushService $push,
        protected ReferralService $referrals,
        protected WalletService $wallet,
        protected SettingsRepository $settings,
        protected BatchStockService $batchStock,
    ) {}

    /**
     * HQ-set upsell prices, product id => price. Only products still listed in
     * the upsell settings are priced this way.
     *
     * @return array<int, float>
     */
    protected function upsellPrices(): array
    {
        if ($this->settings->get('upsell.enabled', '0') !== '1') {
            return [];
        }

        $ids = json_decode($this->settings->get('upsell.product_ids', '[]') ?? '[]', true);
        $prices = json_decode($this->settings->get('upsell.prices', '{}') ?? '{}', true);
        if (! is_array($ids) || ! is_array($prices)) {
            return [];
        }

        $out = [];
        foreach ($ids as $id) {
            if (isset($prices[(string) $id])) {
                $out[(int) $id] = (float) $prices[(string) $id];
            }
        }

        return $out;
    }

    public function place(OrderPayload $payload): Order
    {
        if (count($payload->lines) === 0) {
            throw new RuntimeException('Cannot place an empty order.');
        }

        return DB::transaction(function () use ($payload) {
            $branch = Branch::query()->lockForUpdate()->findOrFail($payload->branchId);
            if ($branch->status !== 'active' || ! $branch->accepts_orders) {
                throw new RuntimeException('Branch is not accepting orders.');
            }

            $productIds = collect($payload->lines)
                ->pluck('productId')
                ->filter()
                ->unique()
                ->values();
            $products = $productIds->isEmpty()
                ? collect()
                : Product::query()
                    ->whereIn('id', $productIds)
                    ->with([
                        'branches' => fn ($q) => $q->where('branches.id', $branch->id),
                        'stocks' => fn ($q) => $q->where('branch_id', $branch->id),
                    ])
                    ->get()
                    ->keyBy('id');

            foreach ($productIds as $id) {
                if (! $products->has($id)) {
                    throw new RuntimeException("Product {$id} not found.");
                }
            }

            $comboIds = collect($payload->lines)
                ->pluck('comboId')
                ->filter()
                ->unique()
                ->values();
            $combos = $comboIds->isEmpty()
                ? collect()
                : \App\Models\Combo::query()
                    ->whereIn('id', $comboIds)
                    ->with('products:id,name,track_batches')
                    ->get()
                    ->keyBy('id');

            foreach ($comboIds as $id) {
                if (! $combos->has($id)) {
                    throw new RuntimeException("Combo {$id} not found.");
                }
            }

            $optionIds = collect($payload->lines)->flatMap(fn ($l) => $l->modifierOptionIds)->unique()->values();
            $options = $optionIds->isEmpty()
                ? collect()
                : ModifierOption::query()->whereIn('id', $optionIds)->with('group')->get()->keyBy('id');

            $sstRate = $branch->sst_enabled ? (float) $branch->sst_rate / 100 : 0;
            $serviceRate = $branch->service_charge_enabled ? (float) $branch->service_charge_rate / 100 : 0;
            $subtotal = 0;
            $sstAmount = 0;
            $tumblerDiscount = 0.0;

            $itemsToInsert = [];
            $stockToDecrement = [];
            $batchesToSell = [];
            $upsellPrices = $this->upsellPrices();

            foreach ($payload->lines as $line) {
                if ($line->comboId !== null) {
                    /** @var \App\Models\Combo $combo */
                    $combo = $combos->get($line->comboId);
                    $unit = (float) $combo->price;
                    $lineTotal = $unit * $line->quantity;
                    $subtotal += $lineTotal;
                    $sstAmount += $lineTotal * $sstRate;

                    $snapshot = $combo->products->map(fn (Product $p) => [
                        'product_id' => $p->id,
                        'name' => $p->name,
                        'quantity' => (int) $p->getRelationValue('pivot')->quantity,
                    ])->all();

                    foreach ($combo->products->where('track_batches', true) as $comboProduct) {
                        $batchesToSell[] = [
                            'product' => $comboProduct,
                            'qty' => (int) $comboProduct->getRelationValue('pivot')->quantity * $line->quantity,
                        ];
                    }

                    $itemsToInsert[] = [
                        'combo' => $combo,
                        'product' => null,
                        'unit_price' => $unit,
                        'quantity' => $line->quantity,
                        'line_total' => $lineTotal,
                        'notes' => $line->notes,
                        'modifiers' => [],
                        'combo_snapshot' => $snapshot,
                        'voucher_code' => $line->voucherCode,
                        'voucher_role' => $line->voucherRole,
                    ];
                    continue;
                }

                /** @var Product $product */
                $product = $products->get($line->productId);

                /** @var Branch|null $branchPivot */
                $branchPivot = $product->branches->first();
                $branchPivotRel = $branchPivot?->getRelationValue('pivot');
                if (! $branchPivot || ! $branchPivotRel || ! $branchPivotRel->getAttribute('is_available')) {
                    throw new RuntimeException("{$product->name} is not available at this branch.");
                }

                /** @var BranchStock|null $stock */
                $stock = $product->stocks->first();
                if ($product->track_batches && ! $stock) {
                    throw new RuntimeException("Insufficient stock for {$product->name}.");
                }
                if ($stock && $stock->track_quantity && $stock->quantity < $line->quantity) {
                    throw new RuntimeException("Insufficient stock for {$product->name}.");
                }
                if ($stock && ! $stock->is_available) {
                    throw new RuntimeException("{$product->name} is out of stock.");
                }

                $unitBase = (float) ($branchPivotRel->getAttribute('price_override') ?? $product->base_price);
                if ($line->isUpsell && isset($upsellPrices[$product->id])) {
                    $unitBase = $upsellPrices[$product->id];
                }
                $modifiers = [];
                foreach ($line->modifierOptionIds as $optionId) {
                    $option = $options->get($optionId);
                    if (! $option) {
                        throw new RuntimeException("Modifier option {$optionId} not found.");
                    }
                    $unitBase += (float) $option->price_delta;
                    $modifiers[] = $option;
                }

                $lineTotal = $unitBase * $line->quantity;
                $subtotal += $lineTotal;
                if ($product->sst_applicable) {
                    $sstAmount += $lineTotal * $sstRate;
                }

                if ($payload->useOwnTumbler) {
                    $tumblerDiscount += (float) $product->tumbler_discount * $line->quantity;
                }

                $itemsToInsert[] = [
                    'product' => $product,
                    'unit_price' => $unitBase,
                    'quantity' => $line->quantity,
                    'line_total' => $lineTotal,
                    'notes' => $line->notes,
                    'modifiers' => $modifiers,
                    'voucher_code' => $line->voucherCode,
                    'voucher_role' => $line->voucherRole,
                ];

                if ($product->track_batches) {
                    $batchesToSell[] = ['product' => $product, 'qty' => $line->quantity];
                } elseif ($stock && $stock->track_quantity) {
                    $stockToDecrement[] = ['stock' => $stock, 'qty' => $line->quantity];
                }
            }

            $sstAmount = round($sstAmount, 2);
            $subtotal = round($subtotal, 2);

            // Voucher discount
            $voucher = null;
            $voucherDiscount = 0.0;
            if (! empty($payload->voucherCode)) {
                $voucher = $this->vouchers->find($payload->voucherCode, $branch->id, $payload->userId);
                $voucherItems = array_map(
                    fn (array $row) => [
                        'product_id' => isset($row['product'])
                            ? (int) $row['product']->getKey() : null,
                        'combo_id' => isset($row['combo'])
                            ? (int) $row['combo']->getKey() : null,
                        'line_total' => (float) $row['line_total'],
                        'quantity' => (int) $row['quantity'],
                        'unit_price' => (float) $row['unit_price'],
                        'voucher_code' => $row['voucher_code'] ?? null,
                        'voucher_role' => $row['voucher_role'] ?? null,
                    ],
                    $itemsToInsert,
                );
                $voucherDiscount = $this->vouchers->discountFor($voucher, $subtotal, $voucherItems);
            }

            // Loyalty redemption
            $loyaltyDiscount = 0.0;
            if ($payload->loyaltyRedeemPoints > 0 && $payload->userId !== null) {
                $available = $this->loyalty->balance($payload->userId);
                if ($available < $payload->loyaltyRedeemPoints) {
                    throw new RuntimeException('Insufficient loyalty points.');
                }
                $loyaltyDiscount = $this->loyalty->dollarsForPoints($payload->loyaltyRedeemPoints);
            }

            $tumblerDiscount = round($tumblerDiscount, 2);
            $discountTotal = round(min($subtotal, $voucherDiscount + $loyaltyDiscount + $tumblerDiscount), 2);

            // Recompute SST on discounted subtotal proportionally.
            $discountedSubtotal = max(0, $subtotal - $discountTotal);
            if ($discountTotal > 0 && $subtotal > 0) {
                $sstAmount = round($sstAmount * ($discountedSubtotal / $subtotal), 2);
            }
            $serviceChargeAmount = $serviceRate > 0
                ? round($discountedSubtotal * $serviceRate, 2)
                : 0.0;
            $total = round($discountedSubtotal + $sstAmount + $serviceChargeAmount, 2);

            // Wallet payment validates upfront so we don't create a half-paid order.
            if ($payload->paymentMethod === 'wallet') {
                if ($payload->userId === null) {
                    throw new RuntimeException('Wallet payment requires an authenticated user.');
                }
                if ($this->wallet->balance($payload->userId) < $total) {
                    throw new RuntimeException(sprintf(
                        'Wallet balance is insufficient — RM%.2f required.',
                        $total,
                    ));
                }
            }

            $order = Order::create([
                'number' => Order::generateNumber($branch->code),
                'branch_id' => $branch->id,
                'shift_id' => $payload->shiftId,
                'user_id' => $payload->userId,
                'order_type' => $payload->orderType,
                'dine_in_table' => $payload->dineInTable,
                'pickup_at' => $payload->pickupAt,
                'status' => OrderStatus::Pending,
                'subtotal' => $subtotal,
                'sst_amount' => $sstAmount,
                'service_charge_amount' => $serviceChargeAmount,
                'discount_amount' => $discountTotal,
                'total' => $total,
                'notes' => $payload->notes,
                'packaging' => $payload->packaging !== [] ? $payload->packaging : null,
                'use_own_tumbler' => $payload->useOwnTumbler,
                'tumbler_discount_amount' => $tumblerDiscount,
                'customer_snapshot' => $payload->customerSnapshot,
                'payment_method' => $payload->paymentMethod === 'wallet' ? 'wallet' : null,
            ]);

            if ($voucher !== null) {
                $this->vouchers->commit($voucher, $order, $voucherDiscount);
            }
            if ($loyaltyDiscount > 0 && $payload->userId !== null) {
                $this->loyalty->redeem($payload->userId, $payload->loyaltyRedeemPoints, $order);
            }

            if ($payload->paymentMethod === 'wallet' && $payload->userId !== null && $total > 0) {
                $this->wallet->debit(
                    $payload->userId,
                    (float) $total,
                    type: 'spend',
                    reference: $order,
                    description: "Order {$order->number}",
                );
                // Wallet pays instantly, so the order is already paid before
                // we leave place(). Mirror the Billplz webhook flow and
                // auto-advance Pending → Preparing so kitchens see it
                // immediately on /pos/queue without staff having to tap
                // "mark paid" themselves.
                $order->forceFill([
                    'payment_status' => PaymentStatus::Paid,
                    'paid_at' => now(),
                    'status' => OrderStatus::Preparing,
                    'preparing_at' => now(),
                ])->save();
                event(new OrderStatusChanged($order->fresh() ?? $order, OrderStatus::Pending->value));
            }

            foreach ($itemsToInsert as $row) {
                if (isset($row['combo'])) {
                    /** @var \App\Models\Combo $combo */
                    $combo = $row['combo'];
                    $order->items()->create([
                        'product_id' => null,
                        'combo_id' => $combo->id,
                        'product_name' => $combo->name,
                        'product_sku' => null,
                        'combo_snapshot' => $row['combo_snapshot'],
                        'unit_price' => $row['unit_price'],
                        'quantity' => $row['quantity'],
                        'line_total' => $row['line_total'],
                        'notes' => $row['notes'],
                        'voucher_code' => $row['voucher_code'] ?? null,
                        'voucher_role' => $row['voucher_role'] ?? null,
                    ]);
                    continue;
                }

                /** @var Product $product */
                $product = $row['product'];
                /** @var OrderItem $item */
                $item = $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'unit_price' => $row['unit_price'],
                    'quantity' => $row['quantity'],
                    'line_total' => $row['line_total'],
                    'notes' => $row['notes'],
                    'voucher_code' => $row['voucher_code'] ?? null,
                    'voucher_role' => $row['voucher_role'] ?? null,
                ]);
                foreach ($row['modifiers'] as $option) {
                    /** @var ModifierOption $option */
                    $group = $option->group;
                    $item->modifiers()->create([
                        'modifier_group_id' => $option->modifier_group_id,
                        'modifier_option_id' => $option->id,
                        'group_name' => $group instanceof ModifierGroup ? $group->name : '—',
                        'option_name' => $option->name,
                        'price_delta' => $option->price_delta,
                    ]);
                }
            }

            foreach ($stockToDecrement as $row) {
                /** @var BranchStock $stock */
                $stock = $row['stock'];
                $stock->applyMovement('sale', -$row['qty'], "order {$order->number}", $order, $payload->userId);
            }

            foreach ($batchesToSell as $row) {
                $this->batchStock->sell($branch->id, $row['product'], $row['qty'], $order, $payload->userId);
            }

            return $order->fresh(['items.modifiers']);
        });
    }

    /**
     * Read-only price + voucher preview for the POS cashier. Mirrors the
     * pricing + tax-after-discount math in place() without persisting, so
     * the cashier collects exactly what place() will charge. Throws
     * RuntimeException (with a human-readable message) when the voucher is
     * invalid — the caller surfaces it as a 422. Product lines only (the POS
     * payload has no combos).
     *
     * @return array{subtotal: float, discount_amount: float, sst_amount: float, service_charge_amount: float, total: float, voucher_code: string|null}
     */
    public function quote(OrderPayload $payload): array
    {
        $branch = Branch::query()->findOrFail($payload->branchId);

        $productIds = collect($payload->lines)->pluck('productId')->filter()->unique()->values();
        $products = $productIds->isEmpty()
            ? collect()
            : Product::query()
                ->whereIn('id', $productIds)
                ->with(['branches' => fn ($q) => $q->where('branches.id', $branch->id)])
                ->get()
                ->keyBy('id');

        $optionIds = collect($payload->lines)->flatMap(fn ($l) => $l->modifierOptionIds)->unique()->values();
        $options = $optionIds->isEmpty()
            ? collect()
            : ModifierOption::query()->whereIn('id', $optionIds)->get()->keyBy('id');

        $sstRate = $branch->sst_enabled ? (float) $branch->sst_rate / 100 : 0;
        $serviceRate = $branch->service_charge_enabled ? (float) $branch->service_charge_rate / 100 : 0;
        $subtotal = 0.0;
        $sstAmount = 0.0;
        $tumblerDiscount = 0.0;
        $voucherItems = [];
        $upsellPrices = $this->upsellPrices();

        foreach ($payload->lines as $line) {
            /** @var Product|null $product */
            $product = $products->get($line->productId);
            if (! $product) {
                throw new RuntimeException("Product {$line->productId} not found.");
            }
            $branchPivot = $product->branches->first();
            $unitBase = (float) ($branchPivot?->getRelationValue('pivot')?->getAttribute('price_override') ?? $product->base_price);
            if ($line->isUpsell && isset($upsellPrices[$product->id])) {
                $unitBase = $upsellPrices[$product->id];
            }
            foreach ($line->modifierOptionIds as $optionId) {
                $option = $options->get($optionId);
                if ($option) {
                    $unitBase += (float) $option->price_delta;
                }
            }
            $lineTotal = $unitBase * $line->quantity;
            $subtotal += $lineTotal;
            if ($product->sst_applicable) {
                $sstAmount += $lineTotal * $sstRate;
            }
            if ($payload->useOwnTumbler) {
                $tumblerDiscount += (float) $product->tumbler_discount * $line->quantity;
            }
            $voucherItems[] = [
                'product_id' => (int) $product->id,
                'combo_id' => null,
                'line_total' => $lineTotal,
                'quantity' => $line->quantity,
                'unit_price' => $unitBase,
                'voucher_code' => $line->voucherCode,
                'voucher_role' => $line->voucherRole,
            ];
        }

        $sstAmount = round($sstAmount, 2);
        $subtotal = round($subtotal, 2);

        $voucherDiscount = 0.0;
        if (! empty($payload->voucherCode)) {
            $voucher = $this->vouchers->find($payload->voucherCode, $branch->id, $payload->userId);
            $voucherDiscount = $this->vouchers->discountFor($voucher, $subtotal, $voucherItems);
        }

        $tumblerDiscount = round($tumblerDiscount, 2);
        $discountTotal = round(min($subtotal, $voucherDiscount + $tumblerDiscount), 2);

        // Recompute SST on the discounted subtotal proportionally (matches place()).
        $discountedSubtotal = max(0, $subtotal - $discountTotal);
        if ($discountTotal > 0 && $subtotal > 0) {
            $sstAmount = round($sstAmount * ($discountedSubtotal / $subtotal), 2);
        }
        $serviceChargeAmount = $serviceRate > 0
            ? round($discountedSubtotal * $serviceRate, 2)
            : 0.0;
        $total = round($discountedSubtotal + $sstAmount + $serviceChargeAmount, 2);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountTotal,
            'sst_amount' => $sstAmount,
            'service_charge_amount' => $serviceChargeAmount,
            'total' => $total,
            'voucher_code' => $payload->voucherCode ? strtoupper($payload->voucherCode) : null,
        ];
    }

    public function transition(Order $order, OrderStatus $next): Order
    {
        if (! $order->status->canTransitionTo($next)) {
            throw new RuntimeException("Cannot transition {$order->status->value} → {$next->value}.");
        }

        $previous = $order->status;
        $stamps = match ($next) {
            OrderStatus::Preparing => ['preparing_at' => now()],
            OrderStatus::Ready => ['ready_at' => now()],
            OrderStatus::Completed => ['completed_at' => now()],
            OrderStatus::Cancelled => ['cancelled_at' => now()],
            default => [],
        };

        $order->forceFill(array_merge(['status' => $next], $stamps))->save();

        if ($next === OrderStatus::Cancelled) {
            $this->restoreStock($order);
            // Wallet-paid orders get refunded to wallet on cancellation.
            if ($order->payment_method === 'wallet' && $order->user_id !== null && (float) $order->total > 0) {
                $this->wallet->credit(
                    $order->user_id,
                    (float) $order->total,
                    type: 'refund',
                    reference: $order,
                    description: "Refund for cancelled {$order->number}",
                );
                $order->forceFill(['payment_status' => PaymentStatus::Refunded])->save();
            }
            // Reverse any loyalty activity tied to this order — points earned
            // on Completed get debited back, and any points the customer
            // redeemed at checkout get credited back. No-op when neither
            // happened (e.g. cancelled while still Pending).
            if ($order->user_id !== null) {
                $this->loyalty->refundFromOrder($order);
            }
        }

        $fresh = $order->fresh() ?? $order;
        event(new OrderStatusChanged($fresh, $previous->value));

        if ($order->order_type === OrderType::DineIn) {
            if ($next === OrderStatus::Preparing) {
                event(new OrderQueuedForDineIn($fresh));
            } elseif ($next === OrderStatus::Ready) {
                event(new OrderReadyForDineIn($fresh));
            }
        }

        if (
            $next === OrderStatus::Completed
            && $fresh->user_id !== null
            && $fresh->payment_status === PaymentStatus::Paid
        ) {
            $earned = $this->loyalty->earnFromOrder($fresh);
            $this->loyalty->applyTierUpgrade($fresh->user_id, (float) $fresh->subtotal);
            $this->referrals->maybeAwardForCompletedOrder($fresh);

            $points = (int) ($earned->points ?? 0);
            if ($points > 0) {
                $this->push->sendToUser($fresh->user_id, [
                    'title' => 'You earned '.$points.' point'.($points === 1 ? '' : 's').'!',
                    'body' => "Order {$fresh->number} earned you {$points} loyalty point".($points === 1 ? '' : 's').'.',
                    'url' => route('loyalty'),
                    'tag' => "order-points-{$fresh->id}",
                    'data' => ['points_earned' => $points, 'order_id' => $fresh->id],
                ]);
            }
        }
        if ($next === OrderStatus::Refunded && $fresh->user_id !== null) {
            $this->loyalty->refundFromOrder($fresh);
        }

        // Customer push + in-app notification: pickup-path order ready, or any cancellation.
        if ($fresh->user_id !== null) {
            if ($next === OrderStatus::Ready && $order->order_type === OrderType::Pickup) {
                $this->push->sendToUser($fresh->user_id, [
                    'title' => 'Your order is ready!',
                    'body' => "Order {$fresh->number} is ready for pickup.",
                    'url' => route('orders.show', ['order' => $fresh->id]),
                    'tag' => "order-{$fresh->id}",
                ]);
                $user = User::query()->find($fresh->user_id);
                $user?->notify(new OrderReadyNotification($fresh));
            }
            if ($next === OrderStatus::Cancelled) {
                $this->push->sendToUser($fresh->user_id, [
                    'title' => 'Order cancelled',
                    'body' => "Order {$fresh->number} was cancelled.".($fresh->cancellation_reason ? " {$fresh->cancellation_reason}" : ''),
                    'url' => route('orders.show', ['order' => $fresh->id]),
                    'tag' => "order-{$fresh->id}",
                ]);
                $user = User::query()->find($fresh->user_id);
                $user?->notify(new OrderCancelledNotification($fresh));
            }
        }

        return $order;
    }

    protected function restoreStock(Order $order): void
    {
        $this->batchStock->restoreOrder($order);

        foreach ($order->items as $item) {
            if ($item->product_id === null
                || Product::withTrashed()->whereKey($item->product_id)->value('track_batches')) {
                continue;
            }
            $stock = BranchStock::query()
                ->where('branch_id', $order->branch_id)
                ->where('product_id', $item->product_id)
                ->where('track_quantity', true)
                ->first();
            $stock?->applyMovement('adjustment', $item->quantity, "cancel {$order->number}", $order);
        }
    }
}
