<?php

use Illuminate\Support\Facades\Route;

/*
 * Internal shipper accounts are legacy: ShopNest hands orders to third-party
 * carriers. Keep the route so old links do not 404, but send people home.
 */
Route::middleware(['auth', 'isShipper'])->prefix('shipper')->name('shipper.')->group(function () {
    Route::redirect('/dashboard', '/')->name('dashboard');
});
