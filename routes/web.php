<?php

use App\Http\Controllers\Owner\AuthController;
use App\Http\Controllers\Owner\DashboardController;
use App\Http\Controllers\Owner\ProductController;
use App\Http\Controllers\Owner\SettingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StoreController;
use App\Http\Middleware\OwnerOnly;
use Illuminate\Support\Facades\Route;

Route::get('/', [StoreController::class, 'index'])->name('home');
Route::post('/cart/add/{product}', [StoreController::class, 'add'])->name('cart.add');
Route::get('/cart', [StoreController::class, 'cart'])->name('cart');
Route::post('/cart/update/{product}', [StoreController::class, 'update'])->name('cart.update');
Route::post('/cart/remove/{product}', [StoreController::class, 'remove'])->name('cart.remove');
Route::post('/orders', [StoreController::class, 'placeOrder'])->middleware('throttle:orders')->name('orders.store');
Route::get('/orders/{order:public_id}', [StoreController::class, 'confirmation'])->name('orders.confirmation');
Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

Route::prefix('owner')->name('owner.')->group(function (): void {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:owner-login')->name('login.submit');
    Route::middleware(OwnerOnly::class)->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/completed', [DashboardController::class, 'completed'])->name('completed');
        Route::post('/orders/{order:public_id}/done', [DashboardController::class, 'markDone'])->name('orders.done');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::post('/products/bulk-photos', [ProductController::class, 'bulkStickerPhotos'])->name('products.photos.bulk');
        Route::get('/products/photo-report', [ProductController::class, 'stickerPhotoReport'])->name('products.photos.report');
        Route::post('/products/{product}/photo', [ProductController::class, 'uploadStickerPhoto'])->name('products.photo.upload');
        Route::delete('/products/{product}/photo', [ProductController::class, 'removeStickerPhoto'])->name('products.photo.remove');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::get('/settings', [SettingController::class, 'edit'])->name('settings');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/sync', [SettingController::class, 'syncNow'])->name('settings.sync');
    });
});
