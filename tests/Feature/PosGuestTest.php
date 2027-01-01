<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Order;
use App\Models\PosGuest;
use App\Models\Product;
use App\Models\User;
use App\Services\Pos\PosShiftService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function posCashier(Branch $branch): User
{
    $user = User::factory()->create();
    $user->assignRole('cashier');

    return $user;
}

/** Calls the POS API the way the app does: with a token issued for one branch. */
function asPos(User $cashier, Branch $branch)
{
    // Drop the user resolved by an earlier request, so each call uses its own token.
    app('auth')->forgetGuards();

    return test()->withToken($cashier->createToken("pos:{$branch->code}", ['pos'])->plainTextToken);
}

test('phone numbers normalise to E.164 and reject junk', function () {
    expect(PosGuest::normalisePhone('012-345 6789'))->toBe('+60123456789')
        ->and(PosGuest::normalisePhone('+60 12-345 6789'))->toBe('+60123456789')
        ->and(PosGuest::normalisePhone('0060123456789'))->toBe('+60123456789')
        ->and(PosGuest::normalisePhone('abc'))->toBeNull()
        ->and(PosGuest::normalisePhone('123'))->toBeNull();
});

test('storing a guest twice with the same phone across branches keeps one record', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $cashier = posCashier($branchA);

    $first = asPos($cashier, $branchA)->postJson("/api/pos/branches/{$branchA->id}/guests", [
        'phone' => '012-345 6789',
        'nickname' => 'Ali',
        'marketing_consent' => true,
    ]);
    $first->assertCreated()->assertJsonPath('guest.name', 'Ali')->assertJsonPath('guest.phone', '+60123456789');

    $second = asPos($cashier, $branchB)->postJson("/api/pos/branches/{$branchB->id}/guests", [
        'phone' => '+60123456789',
        'nickname' => 'Different name',
        'marketing_consent' => false,
    ]);
    // An existing number must not leak the stored nickname or phone back to the caller.
    $second->assertStatus(409)->assertJsonMissing(['nickname' => 'Ali'])->assertJsonMissingPath('guest');

    expect(PosGuest::count())->toBe(1)
        ->and(PosGuest::first()->nickname)->toBe('Ali')
        ->and(PosGuest::first()->consented_at)->not->toBeNull();
});

test('cashier opt-out stamps the guest so the follow-up job skips them', function () {
    $branch = Branch::factory()->create();
    $cashier = posCashier($branch);
    $guest = PosGuest::create(['phone' => '+60123456789', 'nickname' => 'Ali', 'marketing_consent' => false]);

    asPos($cashier, $branch)
        ->postJson("/api/pos/branches/{$branch->id}/guests/{$guest->id}/opt-out")
        ->assertOk()
        ->assertJsonPath('messages_opted_out', true);

    expect($guest->fresh()->messages_opted_out_at)->not->toBeNull();
});

test('partial digits do not list guests, only a full phone number does', function () {
    $branch = Branch::factory()->create();
    $cashier = posCashier($branch);
    PosGuest::create(['phone' => '+60123456789', 'nickname' => 'Ali', 'marketing_consent' => false]);

    asPos($cashier, $branch)
        ->getJson("/api/pos/branches/{$branch->id}/customers/search?q=2345")
        ->assertOk()
        ->assertJsonCount(0, 'results');
});

test('guest is found by phone in member search', function () {
    $branch = Branch::factory()->create();
    $cashier = posCashier($branch);
    PosGuest::create(['phone' => '+60123456789', 'nickname' => 'Ali', 'marketing_consent' => false]);

    asPos($cashier, $branch)
        ->getJson("/api/pos/branches/{$branch->id}/customers/search?q=0123456789")
        ->assertOk()
        ->assertJsonPath('results.0.kind', 'guest')
        ->assertJsonPath('results.0.name', 'Ali');
});

test('walk-in with a guest records the guest on the order and counts the visit', function () {
    $branch = Branch::factory()->create();
    $cashier = posCashier($branch);
    $category = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $category->id, 'base_price' => 10.00]);
    $branch->products()->attach($product->id, ['is_available' => true]);
    app(PosShiftService::class)->open($branch->id, $cashier->id, 100.00);

    $guest = PosGuest::create(['phone' => '+60123456789', 'nickname' => 'Ali', 'marketing_consent' => false]);

    asPos($cashier, $branch)->postJson("/api/pos/branches/{$branch->id}/walk-in", [
        'order_type' => 'pickup',
        'payment_method' => 'cash',
        'pos_guest_id' => $guest->id,
        'lines' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertCreated()->assertJsonPath('order.customer_name', 'Ali');

    expect(Order::firstWhere('branch_id', $branch->id)->pos_guest_id)->toBe($guest->id)
        ->and($guest->fresh()->visit_count)->toBe(1)
        ->and($guest->fresh()->last_visit_at)->not->toBeNull();
});

test('the POS API refuses a web session and a token for another branch', function () {
    $branch = Branch::factory()->create();
    $other = Branch::factory()->create();
    $cashier = posCashier($branch);
    $url = "/api/pos/branches/{$branch->id}/customers/search?q=0123456789";

    asPos($cashier, $other)->getJson($url)->assertForbidden();

    app('auth')->forgetGuards();
    $this->withoutToken()->actingAs($cashier)->getJson($url)->assertForbidden();
});
