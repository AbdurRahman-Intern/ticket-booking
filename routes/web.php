<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FlightController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

/* ---------- Public website ---------- */
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/{page}', [PublicController::class, 'legal'])->whereIn('page', ['privacy', 'terms']);
Route::post('/inquiries', [PublicController::class, 'inquiry'])->middleware('throttle:5,1');
Route::get('/airports', [PublicController::class, 'airports'])->middleware('throttle:60,1');
Route::get('/flights', [FlightController::class, 'index'])->name('flights.index');
Route::get('/flights/offers', [FlightController::class, 'offers'])->middleware('throttle:30,1');
Route::post('/webhooks/{supplier}', WebhookController::class)->middleware('throttle:60,1');

/* ---------- Signed-in users (agency staff and owner) ---------- */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/notifications', [AccountController::class, 'notifications']);
    Route::post('/notifications/read', [AccountController::class, 'readNotifications']);

    // Viewing. Agency users only ever see their own rows (BelongsToAgency).
    Route::middleware('can:bookings.view')->group(function () {
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::get('/tickets', [BookingController::class, 'tickets']);
    });
    Route::get('/tickets/{ticket}', [BookingController::class, 'ticket'])->middleware('can:tickets.print');
    Route::get('/passengers', [AccountController::class, 'passengers'])->middleware('can:passengers.manage');
    Route::get('/transactions', [FinanceController::class, 'transactions'])->middleware('can:wallet.view');
    Route::get('/deposits', [DepositController::class, 'index'])->middleware('can:wallet.view');
    Route::get('/deposits/{deposit}', [DepositController::class, 'show'])->middleware('can:wallet.view');
    Route::get('/deposits/{deposit}/receipt', [DepositController::class, 'receipt'])->middleware('can:wallet.view');
    Route::get('/refunds', [RefundController::class, 'index'])->middleware('can:bookings.view');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('can:reports.view');
    Route::get('/reports/export', [ReportController::class, 'export'])->middleware('can:reports.view');

    /* ---------- Actions that require an agency account ---------- */
    Route::middleware('agency')->group(function () {
        Route::get('/book/{offer}', [FlightController::class, 'book'])->middleware('can:bookings.create');
        Route::post('/bookings', [BookingController::class, 'store'])->middleware(['can:bookings.create', 'throttle:20,1']);
        Route::post('/bookings/{booking}/issue', [BookingController::class, 'issue'])->middleware('can:tickets.issue');
        Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->middleware('can:bookings.create');
        Route::post('/bookings/{booking}/email', [BookingController::class, 'email'])->middleware(['can:tickets.print', 'throttle:5,1']);
        Route::post('/bookings/{booking}/refund', [RefundController::class, 'store'])->middleware('can:refunds.request');
        Route::post('/passengers/{passenger?}', [AccountController::class, 'savePassenger'])->middleware('can:passengers.manage');
        Route::post('/deposits', [DepositController::class, 'store'])->middleware('can:deposits.create');

        Route::middleware('can:employees.manage')->group(function () {
            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::post('/employees', [EmployeeController::class, 'store']);
            Route::post('/employees/{employee}/permissions', [EmployeeController::class, 'permissions']);
            Route::post('/employees/{employee}/toggle', [EmployeeController::class, 'toggle']);
        });

        Route::get('/agency-profile', [AccountController::class, 'profile'])->middleware('can:agency.manage');
        Route::post('/agency-profile', [AccountController::class, 'updateProfile'])->middleware('can:agency.manage');
        Route::get('/support', [AccountController::class, 'support']);
    });

    /* ---------- Platform owner only ---------- */
    Route::middleware('superadmin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/agencies', [Admin\AgencyController::class, 'index']);
        Route::post('/agencies', [Admin\AgencyController::class, 'store']);
        Route::get('/agencies/{agency}', [Admin\AgencyController::class, 'show'])->name('agencies.show');
        Route::post('/agencies/{agency}', [Admin\AgencyController::class, 'update']);
        Route::post('/agencies/{agency}/status', [Admin\AgencyController::class, 'status']);
        Route::post('/agencies/{agency}/adjust', [FinanceController::class, 'adjust']);

        foreach (['airlines' => Admin\AirlineController::class, 'airports' => Admin\AirportController::class, 'suppliers' => Admin\SupplierController::class, 'fees' => Admin\FeeRuleController::class, 'announcements' => Admin\AnnouncementController::class] as $path => $controller) {
            Route::get("/{$path}", [$controller, 'index']);
            Route::post("/{$path}", [$controller, 'store']);
            Route::post("/{$path}/{id}", [$controller, 'update'])->whereNumber('id');
        }
        Route::post('/suppliers/{supplier}/test', [Admin\SupplierController::class, 'test']);

        Route::get('/wallets', [FinanceController::class, 'wallets']);
        Route::get('/supplier-accounts', [FinanceController::class, 'supplierAccounts']);
        Route::post('/supplier-accounts/{account}/pay', [FinanceController::class, 'paySupplier']);
        Route::get('/accounting', [FinanceController::class, 'accounting']);
        Route::post('/deposits/{deposit}/approve', [DepositController::class, 'approve']);
        Route::post('/deposits/{deposit}/reject', [DepositController::class, 'reject']);
        Route::post('/refunds/{refund}/approve', [RefundController::class, 'approve']);
        Route::post('/refunds/{refund}/reject', [RefundController::class, 'reject']);
        Route::post('/refunds/{refund}/settle', [RefundController::class, 'settle']);
        Route::post('/bookings/{booking}/reconcile', [BookingController::class, 'reconcile']);

        Route::get('/users', [Admin\SystemController::class, 'users']);
        Route::post('/users/{user}/toggle', [Admin\SystemController::class, 'toggleUser']);
        Route::post('/users/{user}/invite', [Admin\SystemController::class, 'inviteUser']);
        Route::get('/inquiries', [Admin\SystemController::class, 'inquiries']);
        Route::post('/inquiries/{inquiry}/handled', [Admin\SystemController::class, 'handled']);
        Route::get('/partners', [Admin\SystemController::class, 'partners']);
        Route::post('/partners/{agency}/toggle', [Admin\SystemController::class, 'togglePartner']);
        Route::get('/settings', [Admin\SystemController::class, 'settings']);
        Route::post('/settings', [Admin\SystemController::class, 'updateSettings']);
        Route::get('/roles', [Admin\SystemController::class, 'roles']);
        Route::get('/audit-logs', [Admin\SystemController::class, 'audit']);
    });
});

require __DIR__.'/settings.php';
