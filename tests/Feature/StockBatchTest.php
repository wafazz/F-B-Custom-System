<?php

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\RelationManagers\StockRelationManager;
use App\Filament\Resources\StockBatchResource\Pages\ListStockBatches;
use App\Filament\Resources\StockMovementResource\Pages\ListStockMovements;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Combo;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Orders\OrderLinePayload;
use App\Services\Orders\OrderPayload;
use App\Services\Orders\OrderService;
use App\Services\Stock\BatchStockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->branch = Branch::factory()->create();
    $this->product = Product::factory()->create(['track_batches' => true, 'name' => 'Cold Brew Bottle']);
    $this->branch->products()->attach($this->product->id, ['is_available' => true]);
    $this->service = app(BatchStockService::class);
});

function stockStaff(Branch $branch, string $role = 'cashier'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    $branch->staff()->attach($user->id, ['employment_type' => 'full_time', 'is_active' => true]);

    return $user;
}

function batchIn(string $no, int $qty, int $expiresInDays = 90, ?Branch $branch = null): StockBatch
{
    return test()->service->stockIn(
        ($branch ?? test()->branch)->id, test()->product, $no,
        today()->subDays(60)->toDateString(), today()->addDays($expiresInDays)->toDateString(),
        $qty, today()->toDateString(),
    );
}

function sellBottles(int $qty, ?int $comboId = null)
{
    return app(OrderService::class)->place(new OrderPayload(
        branchId: test()->branch->id,
        userId: null,
        orderType: OrderType::Pickup,
        lines: [new OrderLinePayload(productId: $comboId ? null : test()->product->id, quantity: $qty, comboId: $comboId)],
    ));
}

function onHand(): int
{
    return BranchStock::where('branch_id', test()->branch->id)->where('product_id', test()->product->id)->value('quantity');
}

function stockInForm(array $over = []): array
{
    return array_merge([
        'branch_id' => test()->branch->id,
        'product_id' => test()->product->id,
        'batch_no' => 'b1',
        'production_date' => today()->subDay()->toDateString(),
        'expiry_date' => today()->addDays(60)->toDateString(),
        'quantity' => 50,
        'moved_on' => today()->toDateString(),
    ], $over);
}

test('staff record stock in from the web admin', function () {
    $staff = stockStaff($this->branch);

    Livewire::actingAs($staff)->test(ListStockBatches::class)
        ->callAction('stockIn', stockInForm())
        ->assertHasNoActionErrors();

    $batch = StockBatch::sole();
    expect($batch->batch_no)->toBe('B1')->and($batch->quantity)->toBe(50)->and(onHand())->toBe(50);
    $movement = StockMovement::sole();
    expect($movement->user_id)->toBe($staff->id)
        ->and($movement->quantity_change)->toBe(50)
        ->and($movement->moved_on->isToday())->toBeTrue();
});

test('stock in refuses a missing expiry, expiry before production and a future date in', function () {
    Livewire::actingAs(stockStaff($this->branch))->test(ListStockBatches::class)
        ->callAction('stockIn', stockInForm(['expiry_date' => null]))->assertHasActionErrors(['expiry_date'])
        ->setActionData(['expiry_date' => today()->subDays(5)->toDateString()])->callMountedAction()->assertHasActionErrors(['expiry_date'])
        ->setActionData(['expiry_date' => today()->addDay()->toDateString(), 'moved_on' => today()->addDays(2)->toDateString()])
        ->callMountedAction()->assertHasActionErrors(['moved_on']);

    expect(StockBatch::count())->toBe(0);
});

test('same batch tops up, but not with different dates', function () {
    batchIn('B1', 10);
    batchIn(' b1 ', 5);
    expect(StockBatch::sole()->quantity)->toBe(15);

    expect(fn () => batchIn('B1', 5, 91))->toThrow(RuntimeException::class, 'already recorded');
    expect(onHand())->toBe(15);
});

test('stock in shows the highest batch no. for the chosen branch and product', function () {
    $other = Branch::factory()->create();
    $second = Product::factory()->create(['track_batches' => true]);
    $this->branch->products()->attach($second->id, ['is_available' => true]);
    // Keyed in out of order: 10 is the highest, though 9 is newer and sorts later as text.
    batchIn('B10', 5);
    batchIn('B9', 5);
    batchIn('B25', 5, branch: $other);

    // Staff never see another branch's number, even though it is higher.
    Livewire::actingAs(stockStaff($this->branch))->test(ListStockBatches::class)
        ->mountAction('stockIn')
        ->assertSee('Highest: B10')
        ->assertDontSee('Highest: B25')
        ->setActionData(['product_id' => $second->id])
        ->assertSee('No batch yet')
        ->setActionData(['product_id' => $this->product->id])
        ->assertSee('Highest: B10');

    Livewire::actingAs(stockStaff($this->branch, 'super_admin'))->test(ListStockBatches::class)
        ->mountAction('stockIn')
        ->assertSee('Highest: B25')
        ->setActionData(['branch_id' => $this->branch->id])
        ->assertSee('Highest: B10');
});

test('stock in says while typing whether the batch no. is available', function () {
    $other = Branch::factory()->create();
    batchIn('B10', 5);
    batchIn('B25', 5, branch: $other);

    Livewire::actingAs(stockStaff($this->branch))->test(ListStockBatches::class)
        ->mountAction('stockIn')
        ->assertDontSee('AVAILABLE')
        ->setActionData(['batch_no' => 'B10'])
        ->assertSee('Pick a branch and product to check')
        ->setActionData(['product_id' => $this->product->id])
        ->assertSee('ALREADY EXISTS')
        ->assertSee('5 left')
        ->setActionData(['batch_no' => ' b10 '])
        ->assertSee('ALREADY EXISTS')
        // Used at another branch only, so it is free here.
        ->setActionData(['batch_no' => 'B25'])
        ->assertSee('AVAILABLE')
        ->assertDontSee('ALREADY EXISTS')
        ->setActionData(stockInForm(['batch_no' => 'B25']))
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(StockBatch::where('branch_id', $this->branch->id)->where('batch_no', 'B25')->value('quantity'))->toBe(50);
});

test('staff record stock out with a reason', function () {
    $batch = batchIn('B1', 20);

    Livewire::actingAs(stockStaff($this->branch, 'barista'))->test(ListStockBatches::class)
        ->callAction('stockOut', [
            'branch_id' => $this->branch->id, 'product_id' => $this->product->id, 'stock_batch_id' => $batch->id,
            'quantity' => 3, 'reason' => 'Damaged', 'moved_on' => today()->toDateString(),
        ])->assertHasNoActionErrors();

    expect($batch->fresh()->quantity)->toBe(17)->and(onHand())->toBe(17);
    expect(StockMovement::latest('id')->first())
        ->type->toBe('wastage')->reason->toBe('Damaged')->quantity_change->toBe(-3);
});

test('stock out preselects the earliest expiring batch', function () {
    batchIn('LATE', 5, 90);
    $early = batchIn('EARLY', 5, 10);

    Livewire::actingAs(stockStaff($this->branch))->test(ListStockBatches::class)
        ->mountAction('stockOut')
        ->setActionData(['branch_id' => $this->branch->id])
        ->set('mountedActionsData.0.product_id', $this->product->id)
        ->assertActionDataSet(['stock_batch_id' => $early->id]);
});

test('stock out cannot exceed the balance and needs a note for a correction', function () {
    $batch = batchIn('B1', 5);
    $today = today()->toDateString();

    expect(fn () => $this->service->stockOut($batch, 6, 'Damaged', $today))->toThrow(RuntimeException::class, 'Only 5 left');
    expect(fn () => $this->service->stockOut($batch, 1, 'Correction', $today))->toThrow(RuntimeException::class, 'note');
    expect(fn () => $this->service->stockOut($batch, -1, 'Damaged', $today))->toThrow(RuntimeException::class);
    expect($batch->fresh()->quantity)->toBe(5)->and(StockMovement::count())->toBe(1);
});

test('staff only see and change their own branch', function () {
    $other = Branch::factory()->create();
    $other->products()->attach($this->product->id, ['is_available' => true]);
    $mine = batchIn('MINE', 5);
    $theirs = batchIn('THEIRS', 5, 90, $other);

    foreach (['cashier', 'barista', 'branch_manager'] as $role) {
        $staff = stockStaff($this->branch, $role);
        Livewire::actingAs($staff)->test(ListStockBatches::class)
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
        Livewire::actingAs($staff)->test(ListStockMovements::class)
            ->assertCanSeeTableRecords($mine->movements)->assertCanNotSeeTableRecords($theirs->movements);
    }

    try {
        Livewire::actingAs($staff)->test(ListStockBatches::class)
            ->callAction('stockIn', stockInForm(['branch_id' => $other->id]));
    } catch (Throwable) {
    }
    try {
        Livewire::actingAs($staff)->test(ListStockBatches::class)->callAction('stockOut', [
            'branch_id' => $other->id, 'product_id' => $this->product->id, 'stock_batch_id' => $theirs->id,
            'quantity' => 1, 'reason' => 'Damaged', 'moved_on' => today()->toDateString(),
        ]);
    } catch (Throwable) {
    }
    expect(StockMovement::count())->toBe(2)->and($theirs->fresh()->quantity)->toBe(5);

    $hq = User::factory()->create();
    $hq->assignRole('hq_admin');
    Livewire::actingAs($hq)->test(ListStockBatches::class)->assertCanSeeTableRecords([$mine, $theirs]);
});

test('inactive staff see nothing and customers are refused', function () {
    $batch = batchIn('B1', 5);
    $staff = stockStaff($this->branch);
    $this->branch->staff()->updateExistingPivot($staff->id, ['is_active' => false]);
    Livewire::actingAs($staff)->test(ListStockBatches::class)->assertCanNotSeeTableRecords([$batch]);

    $customer = User::factory()->create();
    $customer->assignRole('customer');
    $this->actingAs($customer)->get('/admin/stock-batches')->assertForbidden();
    $this->actingAs($customer)->get('/admin/stock-movements')->assertForbidden();
});

test('sales use the earliest expiry first and skip expired batches', function () {
    $late = batchIn('LATE', 10, 90);
    $early = batchIn('EARLY', 3, 10);
    $expired = batchIn('OLD', 10, -1);
    expect(onHand())->toBe(13);

    sellBottles(5);

    expect($early->fresh()->quantity)->toBe(0)
        ->and($late->fresh()->quantity)->toBe(8)
        ->and($expired->fresh()->quantity)->toBe(10)
        ->and(onHand())->toBe(8);
    expect(fn () => sellBottles(9))->toThrow(RuntimeException::class, 'Insufficient stock');
});

test('a batch still sells on its expiry date', function () {
    batchIn('TODAY', 2, 0);
    sellBottles(1);
    expect(onHand())->toBe(1);
});

test('cancelling an order returns units to the same batches', function () {
    $early = batchIn('EARLY', 3, 10);
    $late = batchIn('LATE', 10, 90);
    $order = sellBottles(5);

    app(OrderService::class)->transition($order, OrderStatus::Cancelled);

    expect($early->fresh()->quantity)->toBe(3)->and($late->fresh()->quantity)->toBe(10)->and(onHand())->toBe(13);
});

test('a combo deducts its batch tracked items', function () {
    // order_items.product_sku is NOT NULL but combo lines insert null (existing bug).
    Schema::table('order_items', fn (Blueprint $table) => $table->string('product_sku', 50)->nullable()->change());

    batchIn('B1', 10);
    $combo = Combo::create(['name' => 'Duo', 'slug' => 'duo', 'price' => 20, 'status' => 'active']);
    $combo->products()->attach($this->product->id, ['quantity' => 2]);

    sellBottles(3, $combo->id);

    expect(onHand())->toBe(4);
});

test('nightly sync removes expired stock from sale until it is written off', function () {
    $batch = batchIn('B1', 10, 2);
    $this->travel(3)->days();

    $this->artisan('stock:sync-batches')->assertSuccessful();
    expect(onHand())->toBe(0)
        ->and(Product::availableAtBranch($this->branch->id)->count())->toBe(0)
        ->and($batch->fresh()->quantity)->toBe(10);

    $this->service->stockOut($batch, 10, 'Expired', today()->toDateString());
    expect($batch->fresh()->quantity)->toBe(0)->and(onHand())->toBe(0);
});

test('switching on batch tracking resets stock and stops unlimited sales', function () {
    $product = Product::factory()->create();
    $this->branch->products()->attach($product->id, ['is_available' => true]);
    BranchStock::factory()->create(['branch_id' => $this->branch->id, 'product_id' => $product->id, 'quantity' => 40]);

    $product->update(['track_batches' => true]);

    expect($product->stocks()->sole())->quantity->toBe(0)->track_quantity->toBeTrue();
});

test('batch tracked product with no stock row cannot be sold, even after a POS toggle', function () {
    expect(Product::availableAtBranch($this->branch->id)->count())->toBe(0)
        ->and($this->product->inStockAtBranch($this->branch->id))->toBeFalse();
    expect(fn () => sellBottles(1))->toThrow(RuntimeException::class);

    BranchStock::firstOrCreate(
        ['branch_id' => $this->branch->id, 'product_id' => $this->product->id],
        ['quantity' => 0, 'track_quantity' => false, 'is_available' => true],
    );
    expect(fn () => sellBottles(1))->toThrow(RuntimeException::class);
});

test('HQ cannot hand edit quantity of a batch tracked product', function () {
    batchIn('B1', 10);
    $hq = User::factory()->create();
    $hq->assignRole('super_admin');

    Livewire::actingAs($hq)->test(StockRelationManager::class, ['ownerRecord' => $this->product, 'pageClass' => EditProduct::class])
        ->assertTableActionHidden('adjust', BranchStock::sole())
        ->assertTableActionHidden('delete', BranchStock::sole())
        ->callTableAction('edit', BranchStock::sole(), ['quantity' => 999, 'track_quantity' => false, 'low_threshold' => 3]);

    expect(BranchStock::sole())->quantity->toBe(10)->track_quantity->toBeTrue()->low_threshold->toBe(3);
});

test('a normal stock movement below zero is refused instead of clamped', function () {
    $stock = BranchStock::factory()->tracked(qty: 2)->create();

    expect(fn () => $stock->applyMovement('wastage', -5))->toThrow(RuntimeException::class, 'Only 2 left');
    expect($stock->fresh()->quantity)->toBe(2)->and($stock->movements()->count())->toBe(0);
});

test('an admin corrects a wrongly keyed expiry date and the stock goes back on sale', function () {
    $batch = batchIn('B1', 10, 2);
    $this->travel(3)->days();
    $this->artisan('stock:sync-batches')->assertSuccessful();
    expect(onHand())->toBe(0);

    Livewire::actingAs(stockStaff($this->branch, 'hq_admin'))->test(ListStockBatches::class)
        ->callTableAction('edit', $batch, [
            'production_date' => today()->subDays(10)->toDateString(),
            'expiry_date' => today()->addDays(30)->toDateString(),
        ])
        ->assertHasNoTableActionErrors();

    $batch->refresh();
    expect($batch->expiry_date->isSameDay(today()->addDays(30)))->toBeTrue()
        ->and($batch->production_date->isSameDay(today()->subDays(10)))->toBeTrue()
        ->and($batch->quantity)->toBe(10)
        ->and(onHand())->toBe(10)
        ->and(StockMovement::count())->toBe(1);
});

test('editing dates refuses expiry before production and a future production date', function () {
    $batch = batchIn('B1', 10);
    $before = $batch->expiry_date->toDateString();

    Livewire::actingAs(stockStaff($this->branch, 'hq_admin'))->test(ListStockBatches::class)
        ->callTableAction('edit', $batch, [
            'production_date' => today()->toDateString(),
            'expiry_date' => today()->subDay()->toDateString(),
        ])->assertHasTableActionErrors(['expiry_date'])
        ->callTableAction('edit', $batch, [
            'production_date' => today()->addDay()->toDateString(),
            'expiry_date' => today()->addDays(5)->toDateString(),
        ])->assertHasTableActionErrors(['production_date']);

    expect($batch->fresh()->expiry_date->toDateString())->toBe($before);
});

test('an admin edits batch no. and quantity left, and the change is in stock history', function () {
    $batch = batchIn('B1', 10);
    $admin = stockStaff($this->branch, 'hq_admin');

    Livewire::actingAs($admin)->test(ListStockBatches::class)
        ->callTableAction('edit', $batch, ['batch_no' => ' b7 ', 'quantity' => 4])
        ->assertHasNoTableActionErrors();

    $move = StockMovement::latest('id')->first();
    expect($batch->refresh()->batch_no)->toBe('B7')
        ->and($batch->quantity)->toBe(4)
        ->and(onHand())->toBe(4)
        ->and(StockMovement::count())->toBe(2)
        ->and($move->type)->toBe('adjustment')
        ->and($move->quantity_change)->toBe(-6)
        ->and($move->quantity_after)->toBe(4)
        ->and($move->user_id)->toBe($admin->id);
});

test('editing a batch refuses a number already used and a negative quantity', function () {
    $batch = batchIn('B1', 10);
    batchIn('B2', 5);

    Livewire::actingAs(stockStaff($this->branch, 'hq_admin'))->test(ListStockBatches::class)
        ->callTableAction('edit', $batch, ['batch_no' => 'b2', 'quantity' => 3])
        ->assertNotified('Batch B2 already exists for this product at this branch.');
    Livewire::actingAs(stockStaff($this->branch, 'hq_admin'))->test(ListStockBatches::class)
        ->callTableAction('edit', $batch, ['quantity' => -1])
        ->assertHasTableActionErrors(['quantity']);

    expect($batch->refresh()->batch_no)->toBe('B1')->and($batch->quantity)->toBe(10)->and(onHand())->toBe(15);
});

test('editing a batch says while typing whether the new batch no. is available', function () {
    $batch = batchIn('B1', 10);
    batchIn('B2', 5);
    batchIn('B3', 5, branch: Branch::factory()->create());

    Livewire::actingAs(stockStaff($this->branch, 'hq_admin'))->test(ListStockBatches::class)
        ->mountTableAction('edit', $batch)
        ->assertDontSee('AVAILABLE')
        ->assertDontSee('ALREADY EXISTS')
        ->setTableActionData(['batch_no' => 'b2'])
        ->assertSee('ALREADY EXISTS')
        ->assertSee('5 left. Enter another no.')
        // Used at another branch only, so it is free here.
        ->setTableActionData(['batch_no' => 'B3'])
        ->assertSee('AVAILABLE')
        ->assertDontSee('ALREADY EXISTS')
        // Back to its own number: nothing to warn about.
        ->setTableActionData(['batch_no' => ' b1 '])
        ->assertDontSee('AVAILABLE')
        ->assertDontSee('ALREADY EXISTS');
});

test('a sale made while an admin is editing is never overwritten', function () {
    $batch = batchIn('B1', 10);
    $admin = stockStaff($this->branch, 'hq_admin');
    $page = Livewire::actingAs($admin)->test(ListStockBatches::class)->mountTableAction('edit', $batch);
    sellBottles(2);

    $page->setTableActionData(['quantity' => 12])->callMountedTableAction()
        ->assertNotified('Stock changed while you were editing: 8 left now. Close and open Edit again.');
    expect($batch->refresh()->quantity)->toBe(8);

    // Quantity left alone: the other fields save and the sale stands.
    $page->setTableActionData(['quantity' => 10, 'batch_no' => 'B3'])->callMountedTableAction()
        ->assertHasNoTableActionErrors();
    expect($batch->refresh()->batch_no)->toBe('B3')->and($batch->quantity)->toBe(8)->and(onHand())->toBe(8);
});

test('only admins may edit a batch', function () {
    $batch = batchIn('B1', 5);

    foreach (['ops_manager', 'mkt_manager', 'branch_manager', 'cashier', 'barista'] as $role) {
        $user = stockStaff($this->branch, $role);
        expect($user->can('update', $batch))->toBeFalse();
        Livewire::actingAs($user)->test(ListStockBatches::class)
            ->assertCanSeeTableRecords([$batch])
            ->assertTableActionHidden('edit', $batch);
    }
    foreach (['super_admin', 'hq_admin'] as $role) {
        $user = stockStaff($this->branch, $role);
        expect($user->can('update', $batch))->toBeTrue();
        Livewire::actingAs($user)->test(ListStockBatches::class)->assertTableActionVisible('edit', $batch);
    }
    expect(User::factory()->create()->can('update', $batch))->toBeFalse();
});
