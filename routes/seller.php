<?php

use App\Http\Controllers\Seller\ChatController;
use App\Http\Controllers\Seller\DashboardController;
use App\Http\Controllers\Seller\OrderController;
use App\Http\Controllers\Seller\ProductController;
use App\Http\Controllers\Seller\PromotionController;
use App\Http\Controllers\Seller\Settings\NotificationSettingsController;
use App\Http\Controllers\Seller\Settings\PaymentSettingsController;
use App\Http\Controllers\Seller\ShopController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller')->name('seller.')->middleware(['auth', 'isSeller'])->group(function () {
    // Seller Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Seller Products
    Route::resource('products', ProductController::class)->only(['index', 'create', 'show', 'edit', 'destroy']);
    Route::post('products', [ProductController::class, 'store'])->middleware('throttle:5,1')->name('products.store');
    Route::put('products/{product}', [ProductController::class, 'update'])->middleware('throttle:5,1')->name('products.update');

    // Seller Orders
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::put('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.updateStatus');
    Route::post('/orders/{order}/shipment', [OrderController::class, 'handover'])->name('orders.shipment');
    Route::patch('/orders/{order}/shipment', [OrderController::class, 'updateShipment'])->name('orders.shipment.update');
    Route::patch('/orders/{order}/shipment/tracking', [OrderController::class, 'updateTracking'])->name('orders.shipment.tracking');

    // Seller Promotions
    Route::resource('promotions', PromotionController::class);
    Route::post('promotions/{promotion}/pause', [PromotionController::class, 'pause'])->name('promotions.pause');
    Route::post('promotions/{promotion}/resume', [PromotionController::class, 'resume'])->name('promotions.resume');

    // Seller Wallet: the shared prepaid wallet replaced the old escrow pages.
    Route::redirect('wallet', '/wallet')->name('wallet.show');
    Route::redirect('wallet/transactions', '/wallet#lich-su')->name('wallet.transactions');

    // Shop profile now lives in the seller settings area.
    Route::redirect('/shop', '/seller/settings/shop')->name('shop.legacy');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::redirect('/', '/seller/settings/profile');

        Route::get('profile', [ProfileController::class, 'edit'])
            ->defaults('settingsScope', 'seller')
            ->name('profile.edit');
        Route::patch('profile', [ProfileController::class, 'update'])
            ->defaults('settingsScope', 'seller')
            ->name('profile.update');
        Route::delete('profile', [ProfileController::class, 'destroy'])
            ->defaults('settingsScope', 'seller')
            ->name('profile.destroy');

        Route::get('shop', [ShopController::class, 'edit'])->name('shop.edit');
        Route::post('shop', [ShopController::class, 'update'])->name('shop.update');

        Route::get('payments', [PaymentSettingsController::class, 'edit'])->name('payments.edit');
        Route::put('payments', [PaymentSettingsController::class, 'update'])->name('payments.update');

        Route::get('notifications', [NotificationSettingsController::class, 'edit'])->name('notifications.edit');
        Route::put('notifications', [NotificationSettingsController::class, 'update'])->name('notifications.update');

        Route::get('password', [PasswordController::class, 'edit'])
            ->defaults('settingsScope', 'seller')
            ->name('password.edit');
        Route::put('password', [PasswordController::class, 'update'])
            ->defaults('settingsScope', 'seller')
            ->middleware('throttle:6,1')
            ->name('password.update');

        Route::get('appearance', [AppearanceController::class, 'edit'])
            ->defaults('settingsScope', 'seller')
            ->name('appearance.edit');
    });

    // Seller inbox for one-to-one customer conversations.
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
});
