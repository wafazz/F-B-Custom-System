<?php

use App\Http\Controllers\Api\BillplzWebhookController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Pos\PinLoginController;
use App\Http\Controllers\Pos\QueueController as PosQueueController;
use App\Http\Controllers\Pos\RewardPickupController as PosRewardPickupController;
use App\Http\Controllers\Pos\ShiftController as PosShiftController;
use App\Http\Controllers\Pos\StockController as PosStockController;
use App\Http\Controllers\Pos\WalkInController;
use App\Http\Controllers\Staff\CaptureController as StaffCaptureController;
use App\Http\Controllers\Staff\LeaveController as StaffLeaveController;
use App\Http\Controllers\Staff\WorkController as StaffWorkController;
use App\Http\Controllers\Web\AccountController;
use App\Http\Controllers\Web\DailyCheckInController;
use App\Http\Controllers\Web\DisplayController;
use App\Http\Controllers\Web\MenuDisplayController;
use App\Http\Controllers\Web\FavouriteController;
use App\Http\Controllers\Web\InfoPagesController;
use App\Http\Controllers\Web\LoyaltyController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\PointRewardController;
use App\Http\Controllers\Web\SpinController;
use App\Http\Controllers\Web\OrderPagesController;
use App\Http\Controllers\Web\PromoPickerController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\ReceiptController;
use App\Http\Controllers\Web\ReferralController;
use App\Http\Controllers\Web\ReviewController;
use App\Http\Controllers\Web\StorefrontController;
use App\Http\Controllers\Web\VoucherClaimController;
use App\Http\Controllers\Web\WalletController;
use Illuminate\Support\Facades\Route;

// PWA assets at origin root so the service worker scope is `/`, not `/build/`.
Route::get('/sw.js', function () {
    $path = public_path('build/sw.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache, must-revalidate',
    ]);
})->name('pwa.sw');

Route::get('/manifest.webmanifest', function () {
    $path = public_path('build/manifest.webmanifest');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/manifest+json',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->name('pwa.manifest');

Route::get('/', [StorefrontController::class, 'splash'])->name('home');
Route::get('/branches', [StorefrontController::class, 'selectBranch'])->name('branches.select');
Route::get('/branches/{branch}', [StorefrontController::class, 'branchHome'])->name('branches.home');
Route::get('/branches/{branch}/menu', [StorefrontController::class, 'menu'])->name('branches.menu');
// Voucher binding is intentionally NOT scoped to the parent branch — there's
// no Branch::vouchers() relation and the controller does its own branch_ids
// check. Without withoutScopedBindings() Laravel tries to call that relation
// and 500s.
Route::get('/branches/{branch}/promos/{voucher:code}', [PromoPickerController::class, 'show'])
    ->withoutScopedBindings()
    ->name('branches.promo');
Route::get('/branches/{branch}/cart', [OrderPagesController::class, 'cart'])->name('branches.cart');
Route::get('/branches/{branch}/checkout', [OrderPagesController::class, 'checkout'])
    ->middleware('auth')
    ->name('branches.checkout');

Route::get('/orders', [OrderPagesController::class, 'index'])->middleware('auth')->name('orders.index');
Route::get('/orders/{order}', [OrderPagesController::class, 'show'])->middleware('can:view,order')->name('orders.show');
Route::post('/orders/{order}/pay', [OrderPagesController::class, 'payAgain'])
    ->middleware(['auth', 'can:view,order', 'throttle:10,1'])
    ->name('orders.pay-again');
Route::get('/orders/{order}/simulate-paid', [OrderPagesController::class, 'simulatePaid'])->name('orders.simulate-paid');

// Public receipt — no auth, no signature. Bound by order number so
// the URL matches the human-friendly identifier on prints.
// Trade-off: order numbers are sequential, so anyone who guesses
// /r/SC-2026-00xxxx patterns can view other customers' receipts.
Route::get('/r/{order:number}', [ReceiptController::class, 'show'])
    ->name('receipt.public');

// Billplz hosted-page redirect (customer's browser, not server-to-server)
Route::get('/payments/billplz/return/{order}', [BillplzWebhookController::class, 'return'])
    ->name('billplz.return');

// Mobile app return — public (no web session in the in-app browser); renders a
// confirmation page that deep-links back into the app via starcoffee://order-return.
Route::get('/payments/billplz/app-return/{order}', [BillplzWebhookController::class, 'appReturn'])
    ->name('billplz.app-return');

Route::get('/loyalty', [LoyaltyController::class, 'show'])->middleware('auth')->name('loyalty');
Route::get('/referral', [ReferralController::class, 'show'])->middleware('auth')->name('referral');

Route::get('/terms', [InfoPagesController::class, 'terms'])->name('info.terms');
Route::get('/privacy', [InfoPagesController::class, 'privacy'])->name('info.privacy');
Route::get('/faq', [InfoPagesController::class, 'faq'])->name('info.faq');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:6,1');

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:6,1');

    // Password reset
    Route::get('forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

// Public mobile-app top-up return page — opened inside the app's in-app browser
// after Billplz payment (no web session). The server-to-server webhook is still
// the primary crediting path; this page just confirms + bounces back to the app.
Route::get('wallet/topup/{topup}/app-return', [WalletController::class, 'topupAppReturn'])
    ->name('wallet.topup-app-return');

Route::middleware('auth')->group(function () {
    Route::post('logout', LogoutController::class)->name('logout');
    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/photo', [ProfileController::class, 'updatePhoto'])
        ->middleware('throttle:20,1')
        ->name('profile.photo');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:5,1')
        ->name('profile.password');
    Route::get('account/data-export', [AccountController::class, 'dataExport'])->name('account.data-export');
    Route::delete('account', [AccountController::class, 'destroy'])->middleware('throttle:3,60')->name('account.destroy');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    Route::get('favourites', [FavouriteController::class, 'index'])->name('favourites.index');
    Route::post('favourites/{product}/toggle', [FavouriteController::class, 'toggle'])
        ->middleware('throttle:60,1')
        ->name('favourites.toggle');

    Route::get('rewards', [PointRewardController::class, 'index'])->name('point-rewards.index');
    Route::post('rewards/{pointReward}/redeem', [PointRewardController::class, 'redeem'])
        ->middleware('throttle:20,1')
        ->name('point-rewards.redeem');

    Route::get('spin', [SpinController::class, 'index'])->name('spin.index');
    Route::post('spin', [SpinController::class, 'spin'])
        ->middleware('throttle:10,1')
        ->name('spin.spin');

    Route::get('check-in', [DailyCheckInController::class, 'index'])->name('check-in.index');
    Route::post('check-in', [DailyCheckInController::class, 'checkIn'])
        ->middleware('throttle:10,1')
        ->name('check-in.store');

    Route::get('wallet', [WalletController::class, 'show'])->name('wallet');
    Route::post('wallet/topup', [WalletController::class, 'topup'])
        ->middleware('throttle:10,1')
        ->name('wallet.topup');
    Route::get('wallet/topup/{topup}/return', [WalletController::class, 'topupReturn'])
        ->name('wallet.topup-return');

    Route::get('vouchers', [VoucherClaimController::class, 'index'])->name('vouchers.index');
    Route::post('vouchers/{voucher}/claim', [VoucherClaimController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('vouchers.claim');

    Route::post('products/{product}/reviews', [ReviewController::class, 'storeProductReview'])
        ->middleware('throttle:20,1')
        ->name('products.reviews.store');
    Route::post('branches/{branch}/reviews', [ReviewController::class, 'storeBranchReview'])
        ->middleware('throttle:20,1')
        ->name('branches.reviews.store');
});

Route::get('products/{product}/reviews', [ReviewController::class, 'productReviews'])
    ->name('products.reviews');
Route::get('branches/{branch}/reviews', [ReviewController::class, 'branchReviews'])
    ->name('branches.reviews');

// POS (Branch staff)
Route::prefix('pos')->name('pos.')->group(function () {
    Route::get('login', [PinLoginController::class, 'show'])->name('login');
    Route::post('login', [PinLoginController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
    Route::post('logout', [PinLoginController::class, 'destroy'])->name('logout');

    Route::middleware('pos')->group(function () {
        Route::get('/', [PosQueueController::class, 'index'])->name('queue');
        Route::post('orders/{order}/transition', [PosQueueController::class, 'transition'])->name('orders.transition');
        Route::post('orders/{order}/print-receipt', [PosQueueController::class, 'printReceipt'])->name('orders.print-receipt');
        Route::get('orders/{order}/receipt-payload', [PosQueueController::class, 'receiptPayload'])->name('orders.receipt-payload');
        Route::get('orders/{order}/receipt-data', [PosQueueController::class, 'receiptData'])->name('orders.receipt-data');
        Route::get('stock', [PosStockController::class, 'index'])->name('stock');
        Route::post('stock/{product}/toggle', [PosStockController::class, 'toggle'])->name('stock.toggle');
        Route::get('walk-in', [WalkInController::class, 'index'])->name('walk-in');
        Route::post('walk-in', [WalkInController::class, 'store'])->name('walk-in.store');
        Route::get('customers/search', [WalkInController::class, 'searchCustomers'])->name('customers.search');
        Route::get('customer-display', [WalkInController::class, 'customerDisplay'])->name('customer-display');

        Route::get('reward-pickups', [PosRewardPickupController::class, 'index'])->name('reward-pickups');
        Route::get('reward-pickups/lookup', [PosRewardPickupController::class, 'lookup'])->name('reward-pickups.lookup');
        Route::post('reward-pickups/{pickup}/fulfil', [PosRewardPickupController::class, 'fulfil'])->name('reward-pickups.fulfil');

        Route::get('shift', [PosShiftController::class, 'index'])->name('shift');
        Route::post('shift/open', [PosShiftController::class, 'open'])->name('shift.open');
        Route::post('shift/{shift}/close', [PosShiftController::class, 'close'])->name('shift.close');
        Route::post('shift/{shift}/movements', [PosShiftController::class, 'recordMovement'])->name('shift.movements');
        Route::get('shift/{shift}/report', [PosShiftController::class, 'report'])->name('shift.report');
    });
});

// Staff operations: checklists, tasks and leave
Route::prefix('staff')->name('staff.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/', [StaffWorkController::class, 'today'])->name('today');
    Route::get('checklists/{run}', [StaffWorkController::class, 'checklist'])->name('checklist');
    Route::post('checklists/{run}', [StaffWorkController::class, 'submitChecklist'])->name('checklist.submit');
    Route::get('tasks/{task}', [StaffWorkController::class, 'task'])->name('task');
    Route::post('tasks/{task}', [StaffWorkController::class, 'submitTask'])->name('task.submit');

    Route::post('capture/token', [StaffCaptureController::class, 'token'])->middleware('throttle:60,1')->name('capture.token');
    Route::post('capture', [StaffCaptureController::class, 'store'])->middleware('throttle:60,1')->name('capture.store');
    Route::get('photos/{photo}', [StaffCaptureController::class, 'show'])->name('photo');

    Route::get('leave', [StaffLeaveController::class, 'index'])->name('leave');
    Route::post('leave', [StaffLeaveController::class, 'store'])->middleware('throttle:10,1')->name('leave.store');
    Route::get('leave/{leave}/attachment', [StaffLeaveController::class, 'attachment'])->name('leave.attachment');
    Route::get('approvals', [StaffLeaveController::class, 'approvals'])->name('approvals');
    Route::post('leave/{leave}/approve', [StaffLeaveController::class, 'approve'])->name('leave.approve');
    Route::post('leave/{leave}/reject', [StaffLeaveController::class, 'reject'])->name('leave.reject');
});

// TV Display (token-authed, no user session)
Route::get('branch/{branch}/display', [DisplayController::class, 'show'])->name('display.show');
Route::post('branch/{branch}/display/heartbeat', [DisplayController::class, 'heartbeat'])->name('display.heartbeat');

// TV Menu Board (token-authed slider, no user session)
Route::get('menu-display/{token}', [MenuDisplayController::class, 'show'])->name('menu-display.show');
Route::post('menu-display/{token}/heartbeat', [MenuDisplayController::class, 'heartbeat'])->name('menu-display.heartbeat');

