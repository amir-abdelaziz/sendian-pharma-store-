<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Pharmacy\AccountController;
use App\Http\Controllers\Pharmacy\OrderController as PharmacyOrderController;
use App\Http\Controllers\Pharmacy\ShopController;
use App\Http\Controllers\Staff\DashboardController;
use App\Http\Controllers\Staff\ImportController;
use App\Http\Controllers\Staff\InventoryController;
use App\Http\Controllers\Staff\OrderController as StaffOrderController;
use App\Http\Controllers\Staff\PaymentController;
use App\Http\Controllers\Staff\PharmacyController;
use App\Http\Controllers\Staff\ProductController;
use App\Http\Controllers\Staff\ReceivablesController;
use App\Http\Controllers\Staff\ReferenceController;
use App\Http\Controllers\Staff\SettingsController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('home');
Route::post('/locale/{locale}', LocaleController::class)->name('locale');
Route::get('/health', HealthController::class)->name('health');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/two-factor-challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorController::class, 'verify'])->middleware('throttle:two-factor');
    Route::get('/forgot-password', [PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'email'])->middleware('throttle:password')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'update'])->middleware('throttle:password')->name('password.update');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// ---------------------------------------------------------------- Pharmacy portal
Route::middleware(['auth', 'type:pharmacy'])->group(function () {
    Route::get('/verify-email', [VerifyEmailController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [VerifyEmailController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [VerifyEmailController::class, 'send'])->middleware('throttle:3,1')->name('verification.send');

    Route::name('pharmacy.')->group(function () {
        // Always reachable: application status, own profile and permitted historical records.
        Route::get('/account', [AccountController::class, 'home'])->name('home');
        Route::get('/account/status', [AccountController::class, 'status'])->name('status');
        Route::post('/account/documents/{type}', [AccountController::class, 'uploadDocument'])->middleware('throttle:uploads')->name('documents.upload');
        Route::get('/account/documents/{document}', [AccountController::class, 'document'])->name('documents.show');
        Route::get('/account/logo', [AccountController::class, 'logo'])->name('logo');
        Route::get('/account/profile', [AccountController::class, 'profile'])->name('profile');
        Route::put('/account/profile', [AccountController::class, 'updateProfile'])->name('profile.update');
        Route::get('/orders', [PharmacyOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [PharmacyOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/transfer', [PharmacyOrderController::class, 'submitTransfer'])->middleware('throttle:uploads')->name('orders.transfer');
        Route::post('/orders/{order}/cancel', [PharmacyOrderController::class, 'cancel'])->name('orders.cancel');
        Route::get('/receipts/{submission}', [PharmacyOrderController::class, 'receipt'])->name('receipts.show');
        Route::get('/invoices', [PharmacyOrderController::class, 'invoices'])->name('invoices.index');
        Route::get('/invoices/{invoice}', [PharmacyOrderController::class, 'invoice'])->name('invoices.show');
        Route::get('/statement', [PharmacyOrderController::class, 'statement'])->name('statement');

        // Trade pricing and buying: active pharmacy + verified email, checked on every request.
        Route::middleware('shop')->group(function () {
            Route::get('/catalog', [ShopController::class, 'catalog'])->name('catalog');
            Route::get('/catalog/{product}', [ShopController::class, 'product'])->name('product');
            Route::get('/cart', [ShopController::class, 'cart'])->name('cart');
            Route::get('/checkout', [ShopController::class, 'checkout'])->name('checkout');
        });
    });
});

// ---------------------------------------------------------------- Staff portal
Route::middleware(['auth', 'type:staff'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/security', [TwoFactorController::class, 'show'])->name('two-factor.show');
    Route::post('/security', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
    Route::delete('/security', [TwoFactorController::class, 'disable'])->name('two-factor.disable');

    Route::middleware('staff.2fa')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/notifications', [DashboardController::class, 'notifications'])->name('notifications.index');
        Route::post('/notifications/read-all', [DashboardController::class, 'readAll'])->name('notifications.read-all');
        Route::get('/notifications/{notification}', [DashboardController::class, 'openNotification'])->name('notifications.open');

        Route::middleware('can:pharmacies.view')->group(function () {
            Route::get('/pharmacies', [PharmacyController::class, 'index'])->name('pharmacies.index');
            Route::get('/pharmacies/{pharmacy}', [PharmacyController::class, 'show'])->name('pharmacies.show');
            Route::get('/pharmacies/{pharmacy}/logo', [PharmacyController::class, 'logo'])->name('pharmacies.logo');
        });
        Route::middleware('can:pharmacies.review')->group(function () {
            Route::post('/pharmacies/{pharmacy}/status', [PharmacyController::class, 'transition'])->name('pharmacies.transition');
            Route::post('/pharmacies/{pharmacy}/request-changes', [PharmacyController::class, 'requestChanges'])->name('pharmacies.request-changes');
            Route::post('/pharmacies/{pharmacy}/notes', [PharmacyController::class, 'note'])->name('pharmacies.note');
            Route::get('/documents/{document}', [AccountController::class, 'document'])->name('documents.show');
        });

        Route::middleware('can:catalog.manage')->group(function () {
            Route::get('/products', [ProductController::class, 'index'])->name('products.index');
            Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('/products', [ProductController::class, 'store'])->name('products.store');
            Route::get('/products/{product}', [ProductController::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::post('/products/{product}/archive', [ProductController::class, 'archive'])->name('products.archive');
            Route::post('/products/{product}/images', [ProductController::class, 'storeImage'])->middleware('throttle:uploads')->name('products.images.store');
            Route::post('/products/{product}/images/order', [ProductController::class, 'reorderImages'])->name('products.images.reorder');
            Route::put('/products/{product}/images/{image}', [ProductController::class, 'updateImage'])->name('products.images.update');
            Route::delete('/products/{product}/images/{image}', [ProductController::class, 'destroyImage'])->name('products.images.destroy');
            Route::get('/catalog/{type}', [ReferenceController::class, 'index'])->whereIn('type', ['categories', 'manufacturers', 'agents'])->name('references.index');
            Route::post('/catalog/{type}', [ReferenceController::class, 'store'])->whereIn('type', ['categories', 'manufacturers', 'agents'])->name('references.store');
            Route::put('/catalog/{type}/{id}', [ReferenceController::class, 'update'])->whereIn('type', ['categories', 'manufacturers', 'agents'])->name('references.update');
            Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
            Route::get('/imports/template', [ImportController::class, 'template'])->name('imports.template');
            Route::post('/imports', [ImportController::class, 'store'])->middleware('throttle:uploads')->name('imports.store');
            Route::get('/imports/{import}', [ImportController::class, 'show'])->name('imports.show');
            Route::post('/imports/{import}/confirm', [ImportController::class, 'confirm'])->name('imports.confirm');
            Route::get('/imports/{import}/errors', [ImportController::class, 'report'])->name('imports.report');
        });

        Route::middleware('can:inventory.manage')->group(function () {
            Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('/inventory/receive', [InventoryController::class, 'create'])->name('inventory.create');
            Route::post('/inventory', [InventoryController::class, 'store'])->name('inventory.store');
            Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
            Route::get('/inventory/{batch}', [InventoryController::class, 'show'])->name('inventory.show');
            Route::put('/inventory/{batch}', [InventoryController::class, 'update'])->name('inventory.update');
        });

        Route::middleware('can:orders.view')->group(function () {
            Route::get('/orders', [StaffOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [StaffOrderController::class, 'show'])->name('orders.show');
            Route::get('/invoices/{invoice}', [PharmacyOrderController::class, 'invoice'])->name('invoices.show');
        });
        Route::middleware('can:orders.manage')->group(function () {
            Route::post('/orders/{order}/status', [StaffOrderController::class, 'transition'])->name('orders.transition');
            Route::post('/orders/{order}/returns', [StaffOrderController::class, 'storeReturn'])->name('orders.returns.store');
        });

        Route::middleware('can:payments.view')->group(function () {
            Route::get('/transfers', [PaymentController::class, 'transfers'])->name('transfers.index');
            Route::get('/transfers/{submission}', [PaymentController::class, 'showTransfer'])->name('transfers.show');
            Route::get('/receipts/{submission}', [PharmacyOrderController::class, 'receipt'])->name('receipts.show');
            Route::get('/cod', [PaymentController::class, 'cod'])->name('cod.index');
            Route::get('/receivables', [ReceivablesController::class, 'index'])->name('receivables.index');
            Route::get('/receivables/{pharmacy}', [ReceivablesController::class, 'show'])->name('receivables.show');
            Route::get('/finance-items', [ReceivablesController::class, 'financeItems'])->name('finance-items.index');
        });
        Route::middleware('can:payments.manage')->group(function () {
            Route::post('/transfers/{submission}', [PaymentController::class, 'reviewTransfer'])->name('transfers.review');
            Route::post('/cod/{order}', [PaymentController::class, 'collect'])->name('cod.collect');
            Route::post('/payments/{payment}/reverse', [PaymentController::class, 'reverse'])->name('payments.reverse');
            Route::post('/invoices/{invoice}/credit-notes', [ReceivablesController::class, 'creditNote'])->name('invoices.credit-notes.store');
            Route::post('/invoices/{invoice}/allocations', [ReceivablesController::class, 'allocate'])->name('invoices.allocations.store');
            Route::post('/refunds', [ReceivablesController::class, 'refund'])->name('refunds.store');
            Route::post('/finance-items/{item}', [ReceivablesController::class, 'resolveFinanceItem'])->name('finance-items.resolve');
        });
        Route::middleware('can:exports.finance')->group(function () {
            Route::get('/exports', [ReceivablesController::class, 'exports'])->name('exports.index');
            Route::get('/exports/download', [ReceivablesController::class, 'export'])->name('exports.download');
        });

        Route::middleware('can:settings.manage')->group(function () {
            Route::get('/settings/payment', [SettingsController::class, 'payment'])->name('settings.payment');
            Route::put('/settings/payment', [SettingsController::class, 'updatePayment'])->name('settings.payment.update');
            Route::put('/settings/catalog', [SettingsController::class, 'updateCatalog'])->name('settings.catalog.update');
        });
        Route::get('/audit', [SettingsController::class, 'audit'])->middleware('can:audit.view')->name('settings.audit');
        Route::middleware('can:staff.manage')->group(function () {
            Route::get('/team', [SettingsController::class, 'staff'])->name('settings.staff');
            Route::post('/team', [SettingsController::class, 'storeStaff'])->name('settings.staff.store');
            Route::put('/team/{user}', [SettingsController::class, 'updateStaff'])->name('settings.staff.update');
        });
    });
});
