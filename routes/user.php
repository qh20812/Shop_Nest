<?php

use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DetailController;
use App\Http\Controllers\PaymentReturnController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\User\AddressController;
use App\Http\Controllers\User\ChangePasswordController;
use App\Http\Controllers\User\NotificationController;
use App\Http\Controllers\User\OrderController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\ReviewController;
use App\Http\Controllers\User\WishlistController;
use App\Http\Controllers\WalletTopupController;
use App\Http\Controllers\WalletWithdrawalController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth', 'verified.optional'])
    ->prefix('/user/orders')
    ->as('user.orders.')
    ->group(function () {
        // Danh sách đơn hàng
        Route::get('/', [OrderController::class, 'index'])->name('index');

        // Chi tiết đơn hàng
        Route::get('{order}', [OrderController::class, 'show'])->name('show');

        // Đánh giá đơn hàng
        Route::post('{order}/review', [OrderController::class, 'review'])->name('review');

        // Hủy đơn hàng
        Route::post('{order}/cancel', [OrderController::class, 'cancel'])->name('cancel')->middleware('throttle:5,1');

        // Đặt lại đơn hàng (reorder)
        Route::post('{order}/reorder', [OrderController::class, 'reorder'])->name('reorder');

        // Tạo đơn hàng mới
        Route::post('/', [OrderController::class, 'store'])->name('store');

        // Xác nhận đã nhận hàng
        Route::post('{order}/confirm-delivery', [OrderController::class, 'confirmDelivery'])->name('confirm-delivery');

        // Theo dõi vận chuyển (JSON, dùng cho polling)
        Route::get('{order}/tracking', [OrderController::class, 'tracking'])->name('tracking');
    });

Route::middleware(['auth', 'verified.optional', 'wallet.access'])
    ->prefix('wallet/topups')
    ->as('wallet.topups.')
    ->group(function () {
        Route::get('/', [WalletTopupController::class, 'index'])->name('index');
        Route::post('/', [WalletTopupController::class, 'store'])->name('store');
        Route::get('/{topup}', [WalletTopupController::class, 'show'])->name('show');
        Route::post('/{topup}/transferred', [WalletTopupController::class, 'transferred'])->name('transferred');
        Route::post('/{topup}/cancel', [WalletTopupController::class, 'cancel'])->name('cancel');
    });

Route::middleware(['auth', 'verified.optional', 'wallet.access'])
    ->prefix('wallet/withdrawals')
    ->as('wallet.withdrawals.')
    ->group(function () {
        Route::get('/', [WalletWithdrawalController::class, 'index'])->name('index');
        Route::post('/', [WalletWithdrawalController::class, 'store'])->name('store');
        Route::get('/{withdrawal}', [WalletWithdrawalController::class, 'show'])->name('show');
        Route::post('/{withdrawal}/cancel', [WalletWithdrawalController::class, 'cancel'])->name('cancel');
    });

Route::middleware(['auth', 'verified.optional'])
    ->prefix('dashboard/reviews')
    ->as('user.reviews.')
    ->group(function () {
        // Danh sách review
        Route::get('/', [ReviewController::class, 'index'])->name('index');

        // Form viết review (theo order + product)
        Route::get('create/{order}/{product}', [ReviewController::class, 'create'])->name('create');

        // Lưu review
        Route::post('{order}/{product}', [ReviewController::class, 'store'])->name('store');

        // Xem chi tiết review
        Route::get('{review}', [ReviewController::class, 'show'])->name('show');
    });

Route::middleware(['auth', 'verified.optional'])
    ->prefix('user/addresses')
    ->as('user.addresses.')
    ->group(function () {
        // Danh sách địa chỉ
        Route::get('/', [AddressController::class, 'index'])->name('index');

        // Form tạo địa chỉ mới
        Route::get('/create', [AddressController::class, 'create'])->name('create');

        // Lưu địa chỉ mới
        Route::post('/', [AddressController::class, 'store'])->name('store');

        // API divisions (2-level: province → ward, 3-level still supported)
        Route::get('/countries', [AddressController::class, 'countries'])->name('countries');
        Route::get('/provinces/{countryId?}', [AddressController::class, 'provinces'])->name('provinces');
        Route::get('/districts/{provinceId}', [AddressController::class, 'districts'])->name('districts');
        Route::get('/wards/{parentId}', [AddressController::class, 'wards'])->name('wards');

        // Xem chi tiết địa chỉ
        Route::get('/{address}', [AddressController::class, 'show'])
            ->whereNumber('address')
            ->name('show');

        // Form chỉnh sửa địa chỉ
        Route::get('/{address}/edit', [AddressController::class, 'edit'])
            ->whereNumber('address')
            ->name('edit');

        // Cập nhật địa chỉ
        Route::put('/{address}', [AddressController::class, 'update'])
            ->whereNumber('address')
            ->name('update');

        // Xóa địa chỉ
        Route::delete('/{address}', [AddressController::class, 'destroy'])
            ->whereNumber('address')
            ->name('destroy');

        // Đặt địa chỉ mặc định
        Route::patch('/{address}/default', [AddressController::class, 'setDefault'])
            ->whereNumber('address')
            ->name('set-default');
    });

// Public divisional lookups used by the checkout address form.
Route::prefix('addresses')->as('addresses.')->group(function () {
    Route::get('/countries', [AddressController::class, 'countries'])->name('countries');
    Route::get('/provinces/{countryId?}', [AddressController::class, 'provinces'])->name('provinces');
    Route::get('/districts/{provinceId}', [AddressController::class, 'districts'])->name('districts');
    Route::get('/wards/{parentId}', [AddressController::class, 'wards'])->name('wards');
});

Route::middleware(['auth', 'verified.optional'])->group(function () {
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
    Route::post('/cart/update/{itemId}', [CartController::class, 'update'])->name('cart.update');
    Route::post('/cart/remove/{itemId}', [CartController::class, 'remove'])->name('cart.remove');
    Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');
    Route::post('/cart/apply-promotion', [CartController::class, 'applyPromotion'])->name('cart.applyPromotion');
    Route::post('/cart/remove-promotion', [CartController::class, 'removePromotion'])->name('cart.removePromotion');
});

Route::middleware(['auth', 'verified.optional'])->group(function () {
    // Change password routes for customer
    Route::get('/user/change-password', [ChangePasswordController::class, 'index'])->name('user.change-password.index');
    Route::post('/user/change-password', [ChangePasswordController::class, 'update'])->name('user.change-password.update');

    // Checkout routes
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

    // Checkout API routes
    Route::get('/checkout/available-promotions', [CheckoutController::class, 'getAvailablePromotions'])->name('checkout.available-promotions');
    Route::post('/checkout/promotions/apply', [CheckoutController::class, 'applyPromotion'])->name('checkout.promotions.apply');
    Route::post('/checkout/promotions/remove', [CheckoutController::class, 'removePromotion'])->name('checkout.promotions.remove');
});

Route::middleware(['auth', 'verified.optional'])
    ->prefix('user/wishlist')
    ->as('user.wishlist.')
    ->group(function () {
        Route::get('items', [WishlistController::class, 'index'])->name('items.index');
        Route::post('items/{productId}', [WishlistController::class, 'store'])->name('items.store');
        Route::delete('items/{productId}', [WishlistController::class, 'destroy'])->name('items.destroy');
    });

// Customer notifications
Route::middleware(['auth', 'verified.optional'])
    ->prefix('/user/notifications')
    ->as('user.notifications.')
    ->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/mark-all-read', [NotificationController::class, 'markAllRead'])->name('mark-all-read');
        Route::post('/{notification}/read', [NotificationController::class, 'markRead'])->name('mark-read');
    });

// Buy Now and Add to Cart routes - exclude CSRF for AJAX requests, allow unauthenticated users
Route::middleware(['web'])->withoutMiddleware([PreventRequestForgery::class])->group(function () {
    Route::post('/product/{productId}/buy-now', [DetailController::class, 'buyNow'])->name('product.buy.now');
    Route::post('/product/{productId}/add-to-cart', [DetailController::class, 'addToCart'])->name('product.addToCart');
    Route::get('/buy-now/checkout/{orderId}', [DetailController::class, 'showBuyNowCheckout'])->name('buy.now.checkout.show');
    Route::post('/buy-now/checkout/{orderId}', [DetailController::class, 'processBuyNowCheckout'])->name('buy.now.checkout');
});

Route::post('/webhooks/stripe', [PaymentWebhookController::class, 'stripe'])
    ->middleware('throttle:60,1')
    ->name('webhooks.stripe');

Route::get('/payments/{provider}/return', [PaymentReturnController::class, 'handle'])
    ->middleware('throttle:30,1');
Route::get('/payments/stripe/cancel', function () {
    return Inertia::render('Customer/PaymentResult', [
        'provider' => 'stripe',
        'status' => 'canceled',
    ]);
});
Route::middleware(['auth', 'verified.optional'])
    ->prefix('/user/profile')
    ->as('user.profile.')
    ->group(function () {
        Route::get('/', [ProfileController::class, 'index'])->name('index');
        Route::put('/', [ProfileController::class, 'update'])->name('update');
    });
