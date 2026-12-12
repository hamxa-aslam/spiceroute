<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AccountingController;
use App\Http\Controllers\Api\V1\AccountTransferController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BankAccountController;
use App\Http\Controllers\Api\V1\BankReconciliationController;
use App\Http\Controllers\Api\V1\CashAccountController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\CustomerPriceController;
use App\Http\Controllers\Api\V1\CustomerTypeController;
use App\Http\Controllers\Api\V1\TripExpenseController;
use App\Http\Controllers\Api\V1\DemoController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EmployeeAdvanceController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\JournalEntryController;
use App\Http\Controllers\Api\V1\LoadingSheetController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentMethodController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\PrintController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\PurchaseController;
use App\Http\Controllers\Api\V1\PurchaseReturnController;
use App\Http\Controllers\Api\V1\QuotationController;
use App\Http\Controllers\Api\V1\CustomProductRequestController;use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SalesInvoiceController;
use App\Http\Controllers\Api\V1\SalesOrderController;
use App\Http\Controllers\Api\V1\SalesReturnController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\StockAdjustmentController;
use App\Http\Controllers\Api\V1\StockCountController;
use App\Http\Controllers\Api\V1\StockLocationController;
use App\Http\Controllers\Api\V1\StockTransferController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\SupplierPaymentController;
use App\Http\Controllers\Api\V1\SupplierRefundController;
use App\Http\Controllers\Api\V1\CommissionController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\TripReturnVerificationController;
use App\Http\Controllers\Api\V1\TripSettlementController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\WarehouseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Spice Route Wholesale Distribution ERP
|--------------------------------------------------------------------------
|
| Versioned under /api/v1. Sanctum handles both SPA cookie session authentication
| and Bearer personal access token authentication.
|
*/

Route::prefix('v1')->group(function () {
    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Public System Health ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
    Route::get('/health', [HealthController::class, 'ready']);
    Route::get('/health/live', [HealthController::class, 'live']);
    Route::get('/health/ready', [HealthController::class, 'ready']);

    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Public Authentication (SPA Cookie Flow) ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    });

    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Personal Access Token Issuance Contract ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
    Route::post('/tokens', [TokenController::class, 'store'])->middleware('throttle:tokens');

    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Authenticated Routes (Sanctum SPA cookie or Bearer Token) ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
    Route::middleware('auth:sanctum')->group(function () {
        Route::prefix('auth')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });

        // Personal Access Token Management
        Route::prefix('tokens')->group(function () {
            Route::get('/', [TokenController::class, 'index']);
            Route::delete('/current', [TokenController::class, 'destroyCurrent']);
            Route::delete('/{id}', [TokenController::class, 'destroy']);
        });

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ RBAC: Users, Roles, Permissions, Audit ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::get('/users', [UserController::class, 'index'])->middleware('can:users.view');
        Route::post('/users', [UserController::class, 'store'])->middleware('can:users.manage');
        Route::patch('/users/{user}', [UserController::class, 'update'])->middleware('can:users.manage');
        Route::put('/users/{user}/roles', [UserController::class, 'syncRoles'])->middleware('can:users.manage');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('can:users.manage');

        Route::get('/roles', [RoleController::class, 'index'])->middleware('can:roles.view');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('can:roles.manage');
        Route::patch('/roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.manage');
        Route::put('/roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->middleware('can:roles.manage');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.manage');

        Route::get('/permissions', [PermissionController::class, 'index'])->middleware('can:roles.view');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit.view');

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Settings, Document Sequences, Payment Methods (BD-012) ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::get('/settings', [SettingsController::class, 'show'])->middleware('can:settings.view');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('can:settings.manage');
        Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->middleware('can:settings.view');
        Route::post('/payment-methods', [PaymentMethodController::class, 'store'])->middleware('can:settings.manage');
        Route::patch('/payment-methods/{payment_method}', [PaymentMethodController::class, 'update'])->middleware('can:settings.manage');

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Phase 2: Catalogue, Suppliers, Warehouses, Inventory ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::get('/units', [UnitController::class, 'index'])->middleware('can:products.view');
        Route::post('/units', [UnitController::class, 'store'])->middleware('can:products.create');
        Route::patch('/units/{unit}', [UnitController::class, 'update'])->middleware('can:products.update');

        Route::get('/categories', [CategoryController::class, 'index'])->middleware('can:products.view');
        Route::post('/categories', [CategoryController::class, 'store'])->middleware('can:products.create');
        Route::get('/categories/{category}', [CategoryController::class, 'show'])->middleware('can:products.view');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->middleware('can:products.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->middleware('can:products.update');

        Route::get('/products', [ProductController::class, 'index'])->middleware('can:products.view');
        Route::get('/product-variants', [ProductController::class, 'variants'])->middleware('can:products.view');
        Route::post('/products', [ProductController::class, 'store'])->middleware('can:products.create');
        Route::get('/products/{product}', [ProductController::class, 'show'])->middleware('can:products.view');
        Route::patch('/products/{product}', [ProductController::class, 'update'])->middleware('can:products.update');
        Route::post('/products/{product}/variants', [ProductController::class, 'storeVariant'])->middleware('can:products.update');
        Route::patch('/products/{product}/variants/{variant}', [ProductController::class, 'updateVariant'])->middleware('can:products.update');
        Route::delete('/products/{product}/variants/{variant}', [ProductController::class, 'destroyVariant'])->middleware('can:products.update');
        Route::post('/products/{product}/images', [ProductController::class, 'uploadImage'])->middleware('can:products.update');
        Route::patch('/products/{product}/images/{image}', [ProductController::class, 'updateImage'])->middleware('can:products.update');
        Route::delete('/products/{product}/images/{image}', [ProductController::class, 'deleteImage'])->middleware('can:products.update');

        Route::get('/suppliers', [SupplierController::class, 'index'])->middleware('can:suppliers.view');
        Route::post('/suppliers', [SupplierController::class, 'store'])->middleware('can:suppliers.create');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->middleware('can:suppliers.view');
        Route::patch('/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('can:suppliers.update');

        Route::get('/warehouses', [WarehouseController::class, 'index'])->middleware('can:warehouses.view');
        Route::post('/warehouses', [WarehouseController::class, 'store'])->middleware('can:warehouses.manage');
        Route::patch('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->middleware('can:warehouses.manage');

        Route::get('/stock-locations', [StockLocationController::class, 'index'])->middleware('can:inventory.view');
        Route::post('/stock-locations', [StockLocationController::class, 'store'])->middleware('can:warehouses.manage');

        Route::post('/purchases/upload', [PurchaseController::class, 'uploadAttachment'])->middleware('can:purchases.receive');
        Route::get('/purchases', [PurchaseController::class, 'index'])->middleware('can:purchases.view');
        Route::post('/purchases', [PurchaseController::class, 'store'])->middleware(['can:purchases.receive', 'idempotent']);
        Route::post('/purchases/{purchase}/confirm', [PurchaseController::class, 'confirm'])->middleware(['can:purchases.receive', 'idempotent']);

        Route::get('/purchase-returns', [PurchaseReturnController::class, 'index'])->middleware('can:purchases.view');
        Route::post('/purchase-returns', [PurchaseReturnController::class, 'store'])->middleware(['can:purchases.return', 'idempotent']);
        Route::get('/purchase-returns/{purchase_return}', [PurchaseReturnController::class, 'show'])->middleware('can:purchases.view');
        Route::post('/purchase-returns/{purchase_return}/confirm', [PurchaseReturnController::class, 'confirm'])->middleware(['can:purchases.return', 'idempotent']);

        Route::get('/supplier-payments', [SupplierPaymentController::class, 'index'])->middleware('can:payments.view');
        Route::post('/supplier-payments', [SupplierPaymentController::class, 'store'])->middleware(['can:payments.create', 'idempotent']);

        Route::get('/supplier-refunds', [SupplierRefundController::class, 'index'])->middleware('can:payments.view');
        Route::post('/supplier-refunds', [SupplierRefundController::class, 'store'])->middleware(['can:payments.create', 'idempotent']);
        Route::post('/supplier-refunds/{supplier_refund}/reverse', [SupplierRefundController::class, 'reverse'])->middleware(['can:payments.reverse', 'idempotent']);

        Route::get('/stock-transfers', [StockTransferController::class, 'index'])->middleware('can:inventory.view');
        Route::post('/stock-transfers', [StockTransferController::class, 'store'])->middleware(['can:inventory.transfer', 'idempotent']);
Route::post('/stock-transfers/{stock_transfer}/receive', [StockTransferController::class, 'receive'])->middleware(['can:inventory.transfer', 'idempotent']);

        Route::get('/stock-adjustments', [StockAdjustmentController::class, 'index'])->middleware('can:inventory.view');
        Route::post('/stock-adjustments', [StockAdjustmentController::class, 'store'])->middleware(['can:inventory.adjust', 'idempotent']);
        Route::post('/stock-adjustments/{stock_adjustment}/approve', [StockAdjustmentController::class, 'approve'])->middleware(['can:inventory.adjust.approve', 'idempotent']);

        Route::get('/stock-counts', [StockCountController::class, 'index'])->middleware('can:inventory.view');
        Route::post('/stock-counts', [StockCountController::class, 'store'])->middleware(['can:inventory.count', 'idempotent']);
        Route::get('/stock-counts/{stock_count}', [StockCountController::class, 'show'])->middleware('can:inventory.view');
        Route::post('/stock-counts/{stock_count}/confirm', [StockCountController::class, 'confirm'])->middleware(['can:inventory.count', 'idempotent']);
        Route::post('/stock-counts/{stock_count}/approve', [StockCountController::class, 'approve'])->middleware(['can:inventory.count', 'idempotent']);

        Route::get('/inventory/movements', [InventoryController::class, 'movements'])->middleware('can:inventory.view');
        Route::get('/inventory/balances', [InventoryController::class, 'balances'])->middleware('can:inventory.view');
        Route::get('/inventory/batch-balances', [InventoryController::class, 'batchBalances'])->middleware('can:inventory.view');
        Route::get('/inventory/low-stock', [InventoryController::class, 'lowStock'])->middleware('can:inventory.view');

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Phase 3: Customers & Wholesale Sales ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::get('/customers', [CustomerController::class, 'index'])->middleware('can:customers.view');
        Route::post('/customers', [CustomerController::class, 'store'])->middleware('can:customers.create');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('can:customers.view');
        Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->middleware('can:customers.update');
        Route::get('/customers/{customer}/prices', [CustomerPriceController::class, 'index'])->middleware('can:customers.view');
Route::get('/customers/{customer}/prices/history', [CustomerPriceController::class, 'history'])->middleware('can:customers.view');
        Route::post('/customers/{customer}/prices', [CustomerPriceController::class, 'store'])->middleware('can:customers.update');
        Route::delete('/customers/{customer}/prices/{price}', [CustomerPriceController::class, 'destroy'])->middleware('can:customers.update');
        Route::get('/pricing/resolve', [CustomerPriceController::class, 'resolve'])->middleware('can:sales.view');
Route::get('/customer-types', [CustomerTypeController::class, 'index'])->middleware('can:customers.view');
Route::post('/customer-types', [CustomerTypeController::class, 'store'])->middleware('can:customers.update');
Route::patch('/customer-types/{customer_type}', [CustomerTypeController::class, 'update'])->middleware('can:customers.update');
Route::delete('/customer-types/{customer_type}', [CustomerTypeController::class, 'destroy'])->middleware('can:customers.update');

        Route::get('/quotations', [QuotationController::class, 'index'])->middleware('can:sales.view');
        Route::post('/quotations', [QuotationController::class, 'store'])->middleware(['can:sales.create', 'idempotent']);
        Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->middleware('can:sales.view');
        Route::post('/quotations/{quotation}/status', [QuotationController::class, 'updateStatus'])->middleware(['can:sales.create', 'idempotent']);
        Route::post('/quotations/{quotation}/convert-to-order', [QuotationController::class, 'convertToOrder'])->middleware(['can:sales.create', 'idempotent']);

        // Custom product requests (PRD Â§12.11 / Â§24.5) â€” admin review workflow; creation via API (mobile out of scope)
        Route::get('/custom-product-requests', [CustomProductRequestController::class, 'index']);
        Route::post('/custom-product-requests', [CustomProductRequestController::class, 'store'])->middleware(['can:sales.create', 'idempotent']);
        Route::get('/custom-product-requests/{custom_product_request}', [CustomProductRequestController::class, 'show']);
        Route::patch('/custom-product-requests/{custom_product_request}', [CustomProductRequestController::class, 'update'])->middleware('can:sales.create');
        Route::post('/custom-product-requests/{custom_product_request}/review', [CustomProductRequestController::class, 'review'])->middleware('can:mobile.custom_requests.review');
        Route::post('/custom-product-requests/{custom_product_request}/convert-to-order', [CustomProductRequestController::class, 'convertToOrder'])->middleware(['can:mobile.custom_requests.review', 'idempotent']);

        Route::get('/sales-orders', [SalesOrderController::class, 'index'])->middleware('can:sales.view');
        Route::post('/sales-orders', [SalesOrderController::class, 'store'])->middleware(['can:sales.create', 'idempotent']);
        Route::get('/sales-orders/{sales_order}', [SalesOrderController::class, 'show'])->middleware('can:sales.view');
        Route::post('/sales-orders/{sales_order}/confirm', [SalesOrderController::class, 'confirm'])->middleware(['can:sales.create', 'idempotent']);
        Route::post('/sales-orders/{sales_order}/cancel', [SalesOrderController::class, 'cancel'])->middleware(['can:sales.create', 'idempotent']);
        Route::post('/sales-orders/{sales_order}/status', [SalesOrderController::class, 'updateStatus'])->middleware(['can:sales.create', 'idempotent']);
        Route::post('/sales-orders/{sales_order}/delivery-status', [SalesOrderController::class, 'updateDelivery'])->middleware(['can:sales.create', 'idempotent']);
        Route::post('/sales-orders/{sales_order}/convert-to-invoice', [SalesOrderController::class, 'convertToInvoice'])->middleware(['can:sales.create', 'idempotent']);

        Route::get('/sales-invoices', [SalesInvoiceController::class, 'index'])->middleware('can:sales.view');
        Route::post('/sales-invoices', [SalesInvoiceController::class, 'store'])->middleware(['can:sales.create', 'idempotent']);
        Route::get('/sales-invoices/{sales_invoice}', [SalesInvoiceController::class, 'show'])->middleware('can:sales.view');
        Route::post('/sales-invoices/{sales_invoice}/confirm', [SalesInvoiceController::class, 'confirm'])->middleware(['can:sales.create', 'idempotent']);
        Route::post('/sales-invoices/{sales_invoice}/delivery-status', [SalesInvoiceController::class, 'updateDelivery'])->middleware(['can:sales.create', 'idempotent']);
        Route::post('/sales-invoices/{sales_invoice}/cancel', [SalesInvoiceController::class, 'cancel'])->middleware('can:sales.create');

        Route::get('/payments', [PaymentController::class, 'index'])->middleware('can:payments.view');
        Route::post('/payments', [PaymentController::class, 'store'])->middleware(['can:payments.create', 'idempotent']);
        Route::post('/payments/{payment}/verify', [PaymentController::class, 'verify'])->middleware(['can:payments.verify', 'idempotent']);
        Route::post('/payments/{payment}/allocate', [PaymentController::class, 'allocate'])->middleware(['can:payments.create', 'idempotent']);
        Route::post('/payments/{payment}/reverse', [PaymentController::class, 'reverse'])->middleware(['can:payments.reverse', 'idempotent']);

        Route::get('/sales-returns', [SalesReturnController::class, 'index'])->middleware('can:sales.view');
        Route::post('/sales-returns', [SalesReturnController::class, 'store'])->middleware(['can:sales.return', 'idempotent']);
        Route::post('/sales-returns/{sales_return}/confirm', [SalesReturnController::class, 'confirm'])->middleware(['can:sales.return', 'idempotent']);

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Phase 4: Employees, Distribution, Trips ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::get('/employees', [EmployeeController::class, 'index'])->middleware('can:employees.manage');
        Route::post('/employees', [EmployeeController::class, 'store'])->middleware('can:employees.manage');
Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->middleware('can:employees.manage');
Route::patch('/employees/{employee}', [EmployeeController::class, 'update'])->middleware('can:employees.manage');

        // Employee advances (PRD Â§14.11): employee receivable subledger, tracked independently
        Route::get('/employee-advances', [EmployeeAdvanceController::class, 'index'])->middleware('can:employees.manage');
        Route::get('/employee-advances/summary', [EmployeeAdvanceController::class, 'summary'])->middleware('can:employees.manage');
        Route::post('/employee-advances', [EmployeeAdvanceController::class, 'store'])->middleware(['can:employees.manage', 'idempotent']);
        Route::get('/employee-advances/{employee_advance}', [EmployeeAdvanceController::class, 'show'])->middleware('can:employees.manage');
        Route::post('/employee-advances/{employee_advance}/recoveries', [EmployeeAdvanceController::class, 'recordRecovery'])->middleware(['can:employees.manage', 'idempotent']);
        Route::post('/employee-advances/{employee_advance}/cancel', [EmployeeAdvanceController::class, 'cancel'])->middleware(['can:employees.manage', 'idempotent']);
        Route::get('/employee-salary-payments', [EmployeeSalaryPaymentController::class, 'index'])->middleware('can:employees.manage');
        Route::post('/employee-salary-payments', [EmployeeSalaryPaymentController::class, 'store'])->middleware(['can:employees.manage', 'idempotent']);

        Route::get('/vehicles', [VehicleController::class, 'index'])->middleware('can:distribution.manage');
        Route::post('/vehicles', [VehicleController::class, 'store'])->middleware('can:distribution.manage');
Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->middleware('can:distribution.manage');
Route::patch('/vehicles/{vehicle}', [VehicleController::class, 'update'])->middleware('can:distribution.manage');

        Route::get('/trips', [TripController::class, 'index'])->middleware('can:trips.create');
        Route::post('/trips', [TripController::class, 'store'])->middleware(['can:trips.create', 'idempotent']);
Route::patch('/trips/{trip}', [TripController::class, 'update'])->middleware('can:trips.create');
        Route::get('/trips/{trip}', [TripController::class, 'show'])->middleware('can:trips.create');
        Route::get('/trips/{trip}/return-verifications', [TripReturnVerificationController::class, 'index'])->middleware('can:trips.create');
        Route::post('/trips/{trip}/return-verifications', [TripReturnVerificationController::class, 'store'])->middleware(['can:trips.settle', 'idempotent']);
        Route::post('/trips/{trip}/return-verifications/verify', [TripReturnVerificationController::class, 'verify'])->middleware(['can:trips.settle', 'idempotent']);
        Route::get('/trips/{trip}/reconciliation-summary', [TripReturnVerificationController::class, 'summaryPayload'])->middleware('can:trips.create');
        Route::get('/trips/{trip}/reconciliation', [TripSettlementController::class, 'reconciliation'])->middleware('can:trips.create');

        Route::get('/loading-sheets', [LoadingSheetController::class, 'index'])->middleware('can:trips.create');
        Route::post('/loading-sheets', [LoadingSheetController::class, 'store'])->middleware(['can:trips.load', 'idempotent']);
Route::get('/loading-sheets/{loading_sheet}', [LoadingSheetController::class, 'show'])->middleware('can:trips.create');
        Route::post('/loading-sheets/{loading_sheet}/approve', [LoadingSheetController::class, 'approve'])->middleware(['can:trips.approve', 'idempotent']);

        Route::post('/trips/{trip}/settle', [TripSettlementController::class, 'settle'])->middleware(['can:trips.settle', 'idempotent']);
        Route::post('/trips/{trip}/settlement/approve', [TripSettlementController::class, 'approve'])->middleware(['can:trips.settle', 'idempotent']);

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Phase 5: Offline Sync & Idempotency ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::post('/sync/devices', [SyncController::class, 'registerDevice']);
        Route::get('/sync/devices', [SyncController::class, 'devices']);
        Route::post('/sync/push', [SyncController::class, 'push'])->middleware('idempotent');
        Route::get('/sync/pull', [SyncController::class, 'pull']);
        Route::get('/sync/conflicts', [SyncController::class, 'conflicts']);
        Route::post('/sync/conflicts/{sync_conflict}/resolve', [SyncController::class, 'resolveConflict']);

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Phase 6: Finance & Accounting ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::get('/accounts', [AccountController::class, 'index'])->middleware('can:accounting.view');
        Route::post('/accounts', [AccountController::class, 'store'])->middleware('can:accounting.manage');
        Route::patch('/accounts/{account}', [AccountController::class, 'update'])->middleware('can:accounting.manage');

        Route::get('/journal-entries', [JournalEntryController::class, 'index'])->middleware('can:accounting.view');
        Route::post('/journal-entries', [JournalEntryController::class, 'store'])->middleware(['can:accounting.post', 'idempotent']);
        Route::get('/journal-entries/{journal_entry}', [JournalEntryController::class, 'show'])->middleware('can:accounting.view');
        Route::post('/journal-entries/{journal_entry}/reverse', [JournalEntryController::class, 'reverse'])->middleware(['can:accounting.post', 'idempotent']);

        Route::get('/accounting/period-status', [AccountingController::class, 'periodStatus'])->middleware('can:accounting.view');
        Route::post('/accounting/period-close', [AccountingController::class, 'closePeriod'])->middleware(['can:accounting.close_period', 'idempotent']);
        Route::post('/accounting/period-open', [AccountingController::class, 'openPeriod'])->middleware(['can:accounting.close_period', 'idempotent']);
        Route::post('/accounting/opening-journal', [AccountingController::class, 'postOpeningJournal'])->middleware(['can:accounting.post', 'idempotent']);

        Route::get('/cash-accounts', [CashAccountController::class, 'index'])->middleware('can:finance.view');
        Route::post('/cash-accounts', [CashAccountController::class, 'store'])->middleware('can:finance.manage');
        Route::get('/bank-accounts', [BankAccountController::class, 'index'])->middleware('can:finance.view');
        Route::post('/bank-accounts', [BankAccountController::class, 'store'])->middleware('can:finance.manage');

        Route::get('/bank-reconciliations', [BankReconciliationController::class, 'index'])->middleware('can:accounting.view');
        Route::post('/bank-reconciliations', [BankReconciliationController::class, 'store'])->middleware('can:accounting.manage');
        Route::get('/bank-reconciliations/{bankReconciliation}', [BankReconciliationController::class, 'show'])->middleware('can:accounting.view');
        Route::post('/bank-reconciliations/{bankReconciliation}/lines', [BankReconciliationController::class, 'addLine'])->middleware('can:accounting.manage');
        Route::post('/bank-reconciliations/{bankReconciliation}/import', [BankReconciliationController::class, 'importStatement'])->middleware('can:accounting.manage');
        Route::get('/bank-reconciliations/{bankReconciliation}/candidates', [BankReconciliationController::class, 'candidates'])->middleware('can:accounting.view');
        Route::post('/bank-reconciliations/{bankReconciliation}/lines/{line}/match', [BankReconciliationController::class, 'matchLine'])->middleware('can:accounting.manage');
        Route::post('/bank-reconciliations/{bankReconciliation}/lines/{line}/unmatch', [BankReconciliationController::class, 'unmatchLine'])->middleware('can:accounting.manage');
        Route::patch('/bank-reconciliations/{bankReconciliation}/lines/{line}', [BankReconciliationController::class, 'updateLine'])->middleware('can:accounting.manage');
        Route::post('/bank-reconciliations/{bankReconciliation}/finalize', [BankReconciliationController::class, 'finalize'])->middleware('can:accounting.manage');

        Route::post('/expenses/upload', [ExpenseController::class, 'uploadAttachment'])->middleware('can:expenses.create');
        Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('can:expenses.view');
        Route::post('/expenses', [ExpenseController::class, 'store'])->middleware(['can:expenses.create', 'idempotent']);
        Route::post('/expenses/{expense}/approve', [ExpenseController::class, 'approve'])->middleware(['can:expenses.approve', 'idempotent']);
        Route::post('/expenses/{expense}/pay', [ExpenseController::class, 'pay'])->middleware(['can:expenses.approve', 'idempotent']);

        Route::get('/account-transfers', [AccountTransferController::class, 'index'])->middleware('can:finance.view');
        Route::post('/account-transfers', [AccountTransferController::class, 'store'])->middleware(['can:finance.manage', 'idempotent']);

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Phase 7: Reports & Dashboard ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read', [NotificationController::class, 'markRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::get('/reports/dashboard', [ReportController::class, 'dashboard'])->middleware('can:reports.view');
        Route::get('/reports/sales', [ReportController::class, 'sales'])->middleware('can:reports.view');
        Route::get('/reports/inventory', [ReportController::class, 'inventory'])->middleware('can:reports.view');
        Route::get('/reports/inventory-valuation', [ReportController::class, 'inventoryValuation'])->middleware('can:reports.view');
        Route::get('/reports/inventory-by-vehicle', [ReportController::class, 'inventoryByVehicle'])->middleware('can:reports.view');
        Route::get('/reports/inventory-by-warehouse', [ReportController::class, 'inventoryByWarehouse'])->middleware('can:reports.view');
        Route::get('/reports/damaged-stock', [ReportController::class, 'damagedStock'])->middleware('can:reports.view');
        Route::get('/reports/receivables', [ReportController::class, 'receivables'])->middleware('can:reports.view');
        Route::get('/reports/payables', [ReportController::class, 'payables'])->middleware('can:reports.view');
        Route::get('/reports/profitability', [ReportController::class, 'profitability'])->middleware('can:reports.view');
        Route::get('/reports/employees', [ReportController::class, 'employees'])->middleware('can:reports.view');
        Route::get('/reports/employee-advances', [ReportController::class, 'employeeAdvances'])->middleware('can:reports.view');
        Route::get('/commissions', [CommissionController::class, 'index'])->middleware('can:reports.view');
        Route::get('/commissions/summary', [CommissionController::class, 'summary'])->middleware('can:reports.view');
        Route::post('/commissions/{commission}/approve', [CommissionController::class, 'approve'])->middleware(['can:commissions.manage', 'idempotent']);
        Route::post('/commissions/{commission}/pay', [CommissionController::class, 'pay'])->middleware(['can:commissions.manage', 'idempotent']);
        Route::get('/commissions/rules', [CommissionController::class, 'rules'])->middleware('can:reports.view');
        Route::post('/commissions/rules', [CommissionController::class, 'storeRule'])->middleware(['can:settings.manage', 'idempotent']);
        Route::get('/reports/trips', [ReportController::class, 'trips'])->middleware('can:reports.view');
Route::get('/trip-expenses', [TripExpenseController::class, 'index'])->middleware('can:trips.create');
Route::post('/trip-expenses', [TripExpenseController::class, 'store'])->middleware('can:trips.create');
Route::post('/trip-expenses/{trip_expense}/verify', [TripExpenseController::class, 'verify'])->middleware('can:trips.settle');
        Route::get('/reports/sales-breakdown', [ReportController::class, 'salesBreakdown'])->middleware('can:reports.view');
        Route::get('/reports/discounts', [ReportController::class, 'discounts'])->middleware('can:reports.view');
        Route::get('/reports/credit-sales', [ReportController::class, 'creditSales'])->middleware('can:reports.view');
        Route::get('/reports/inventory-expiry', [ReportController::class, 'inventoryExpiry'])->middleware('can:reports.view');
        Route::get('/reports/inventory-discrepancies', [ReportController::class, 'inventoryDiscrepancies'])->middleware('can:reports.view');
        Route::get('/reports/commissions', [ReportController::class, 'commissions'])->middleware('can:reports.view');
        Route::get('/reports/trip-profitability', [ReportController::class, 'tripProfitability'])->middleware('can:reports.view');
        Route::get('/reports/expenses', [ReportController::class, 'expenses'])->middleware('can:reports.view');
        Route::get('/reports/sales-returns', [ReportController::class, 'salesReturns'])->middleware('can:reports.view');
        Route::get('/reports/stock-movements', [ReportController::class, 'stockMovements'])->middleware('can:reports.view');
        Route::get('/reports/settlement-history', [ReportController::class, 'settlementHistory'])->middleware('can:reports.view');
        Route::get('/reports/low-stock', [ReportController::class, 'lowStock'])->middleware('can:reports.view');
        Route::get('/reports/loading-report', [ReportController::class, 'loadingReport'])->middleware('can:reports.view');
        Route::get('/reports/trip-returns', [ReportController::class, 'tripReturns'])->middleware('can:reports.view');
        Route::get('/reports/filter-options', [ReportController::class, 'filterOptions'])->middleware('can:reports.view');
        Route::get('/reports/customer-statement/{customer}', [ReportController::class, 'customerStatement'])->middleware('can:reports.view');
        Route::get('/reports/supplier-statement/{supplier}', [ReportController::class, 'supplierStatement'])->middleware('can:reports.view');
        Route::get('/reports/trial-balance', [ReportController::class, 'trialBalance'])->middleware('can:accounting.view');
        Route::get('/reports/profit-loss', [ReportController::class, 'profitLoss'])->middleware('can:accounting.view');
        Route::get('/reports/balance-sheet', [ReportController::class, 'balanceSheet'])->middleware('can:accounting.view');
        Route::get('/reports/cash-bank', [ReportController::class, 'cashBank'])->middleware('can:accounting.view');
Route::get('/reports/general-ledger', [ReportController::class, 'generalLedger'])->middleware('can:accounting.view');
Route::get('/reports/cashbook', [ReportController::class, 'cashbook'])->middleware('can:accounting.view');
Route::get('/reports/bankbook', [ReportController::class, 'bankbook'])->middleware('can:accounting.view');
        Route::get('/reports/receivables-drilldown', [ReportController::class, 'receivablesDrilldown'])->middleware('can:reports.view');
        Route::get('/reports/payables-drilldown', [ReportController::class, 'payablesDrilldown'])->middleware('can:reports.view');
        Route::get('/reports/{type}/export', [ReportController::class, 'export'])->middleware('can:reports.export');

        Route::get('/print/invoices/{sales_invoice}', [PrintController::class, 'invoice'])->middleware('can:sales.view');
        Route::get('/print/delivery-notes/{sales_invoice}', [PrintController::class, 'deliveryNote'])->middleware('can:sales.view');
        Route::get('/print/payment-receipts/{payment}', [PrintController::class, 'paymentReceipt'])->middleware('can:payments.view');
        Route::get('/print/supplier-payment-receipts/{supplier_payment}', [PrintController::class, 'supplierPaymentReceipt'])->middleware('can:payments.view');
        Route::get('/print/supplier-refund-receipts/{supplier_refund}', [PrintController::class, 'supplierRefundReceipt'])->middleware('can:payments.view');
        Route::get('/print/sales-returns/{sales_return}', [PrintController::class, 'salesReturn'])->middleware('can:sales.view');
        Route::get('/print/quotations/{quotation}', [PrintController::class, 'quotation'])->middleware('can:sales.view');
        Route::get('/print/customer-statement/{customer}', [PrintController::class, 'customerStatement'])->middleware('can:reports.view');
        Route::get('/print/supplier-statement/{supplier}', [PrintController::class, 'supplierStatement'])->middleware('can:reports.view');
        Route::get('/print/trip-settlements/{trip}', [PrintController::class, 'tripSettlement'])->middleware('can:trips.settle');
Route::get('/print/loading-sheets/{loading_sheet}', [PrintController::class, 'loadingSheet'])->middleware('can:trips.create');
        Route::get('/print/reports/{report}', [PrintController::class, 'report'])->middleware('can:reports.view');

        // Demo/diagnostic resources (explicit local/demo config only)
        Route::middleware('demo.enabled')->group(function () {
            Route::get('/tasks', [DemoController::class, 'tasks']);
            Route::post('/queue-test', [DemoController::class, 'dispatchJob'])->middleware('can:settings.manage');
            Route::get('/admin-check', [DemoController::class, 'adminOnly'])->middleware('can:users.view');
        });
    });
});

// Legacy / unversioned fallback
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});





