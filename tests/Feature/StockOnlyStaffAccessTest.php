<?php

use App\Filament\Resources\StockBatchResource;
use App\Filament\Resources\StockMovementResource;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->branch = Branch::factory()->create();
});

function stockOnlyStaff(string ...$roles): User
{
    $user = User::factory()->create();
    $user->assignRole($roles);
    test()->branch->staff()->attach($user->id, ['employment_type' => 'full_time', 'is_active' => true]);

    return $user;
}

dataset('non-HQ roles', ['ops_manager', 'mkt_manager', 'branch_manager', 'cashier', 'barista']);

test('every admin URL except stock and own account is refused, whatever permissions the role has', function (string $role) {
    Role::findByName($role, 'web')->syncPermissions(Permission::all());
    $this->actingAs(stockOnlyStaff($role));

    $checked = 0;
    foreach (Route::getRoutes() as $route) {
        $name = (string) $route->getName();
        if (! str_starts_with($name, 'filament.admin.') || ! in_array('GET', $route->methods(), true)
            || str_starts_with($name, 'filament.admin.auth.')) {
            continue;
        }
        $status = $this->get('/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()))->status();
        $expected = match (true) {
            str_contains($name, '.stock-batches.'), str_contains($name, '.stock-movements.'), str_ends_with($name, '.change-password') => 200,
            str_ends_with($name, '.pages.dashboard') => 302,
            default => 403,
        };
        // Record routes may 404 before the panel check when the row doesn't exist.
        expect($status === $expected || ($expected === 403 && $status === 404))->toBeTrue("{$name} returned {$status}");
        $checked++;
    }
    expect($checked)->toBeGreaterThan(40);
})->with('non-HQ roles');

test('the menu and global search offer only stock', function (string $role) {
    $this->actingAs(stockOnlyStaff($role));
    $allowed = [StockBatchResource::class, StockMovementResource::class];

    foreach (Filament::getPanel('admin')->getResources() as $resource) {
        expect($resource::canAccess())->toBe(in_array($resource, $allowed, true), $resource);
    }
    foreach (Filament::getPanel('admin')->getPages() as $page) {
        expect($page::canAccess() && $page::shouldRegisterNavigation())->toBeFalse($page);
    }
    $this->get('/admin')->assertRedirect(StockBatchResource::getUrl());
})->with('non-HQ roles');

test('HQ and super admin keep full access', function (string $role) {
    $this->actingAs(stockOnlyStaff($role, 'cashier'));

    foreach (['', '/orders', '/products', '/vouchers', '/reports', '/stock-batches'] as $path) {
        $this->get("/admin{$path}")->assertOk();
    }
})->with(['super_admin', 'hq_admin']);

test('staff can still see their own customer order on the shop', function () {
    $staff = stockOnlyStaff('cashier');
    $own = Order::factory()->create(['branch_id' => $this->branch->id, 'user_id' => $staff->id]);
    $other = Order::factory()->create(['branch_id' => $this->branch->id]);

    expect($staff->can('view', $own))->toBeTrue()->and($staff->can('view', $other))->toBeFalse();
});
