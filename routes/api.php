<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ConsultationController;
use App\Http\Controllers\ConsultationMediaController;
use App\Http\Controllers\ConsultationQrController;
use App\Http\Controllers\DiagnosticReportController;
use App\Http\Controllers\LTOComplianceController;
use App\Http\Controllers\MaintenanceLogController;
use App\Http\Controllers\MechanicController;
use App\Http\Controllers\MechanicWalletController;
use App\Http\Controllers\MotorcycleController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\PartOrderController;
use App\Http\Controllers\PersonalMaintenanceEntryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SellerController;
use App\Http\Controllers\UserMotorcycleController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthOtpController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DeviceTokenController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
/*
|--------------------------------------------------------------------------
| 1. Public Routes (No Authentication Required)
|--------------------------------------------------------------------------
*/
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');

Route::apiResource('motorcycles', MotorcycleController::class)->only(['index', 'show']);
Route::apiResource('parts', PartController::class)->only(['index', 'show']);
Route::apiResource('mechanics', MechanicController::class)->only(['index', 'show']);
Route::apiResource('sellers', SellerController::class)->only(['index', 'show']);
Route::apiResource('categories', CategoryController::class)->only(['index']);
Route::apiResource('brands', BrandController::class)->only(['index']);
Route::apiResource('reviews', ReviewController::class)->only(['index', 'show']);
Route::post('/auth/otp/send', [AuthOtpController::class, 'send'])->middleware('throttle:10,1');
Route::post('/auth/otp/verify', [AuthOtpController::class, 'verify'])->middleware('throttle:20,1');
Route::post('/auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');

/*
|--------------------------------------------------------------------------
| 2. Authenticated & Non-Banned User Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {

    // --- Identity, Profile, Security & Rider KYC ---
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::match(['post', 'patch'], '/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:20,1');
    Route::post('/profile/verify-id', [ProfileController::class, 'submitVerification'])
        ->middleware('throttle:10,1');
    Route::patch('/password', [AuthController::class, 'updatePassword'])
        ->middleware('throttle:10,1');
    Route::post('/logout-other-devices', [AuthController::class, 'logoutOtherDevices'])
        ->middleware('throttle:10,1');

    // --- Mechanic Onboarding & Profile Management ---
    Route::post('/mechanic/apply/otp/send', [MechanicController::class, 'sendOtp'])
        ->middleware('throttle:20,1');
    Route::post('/mechanic/apply/otp/verify', [MechanicController::class, 'verifyOtp'])
        ->middleware('throttle:30,1');
    Route::post('/mechanic/apply', [MechanicController::class, 'store']);
    Route::get('/mechanic/profile', [MechanicController::class, 'myProfile']);
    Route::get('/mechanic-profile', [MechanicController::class, 'myProfile']); // Legacy alias
    Route::apiResource('mechanics', MechanicController::class)->except(['index', 'show']);

    // --- Verified Mechanic Workspace (Requires Approved Mechanic Profile) ---
    Route::middleware('verified.mechanic')->group(function () {
        Route::prefix('mechanic')->group(function () {
            Route::get('/dashboard', [ConsultationController::class, 'mechanicDashboard']);
            Route::patch('/availability', [MechanicController::class, 'toggleAvailability']);
            Route::get('/consultations', [ConsultationController::class, 'mechanicRequests']);
            Route::get('/wallet', [MechanicWalletController::class, 'show']);
            Route::post('/wallet/topup', [MechanicWalletController::class, 'submitTopup']);
        });

        // Mechanic-only consultation execution actions
        Route::post('consultations/{consultation}/qr-challenge/scan', [ConsultationQrController::class, 'scan']);
        Route::post('consultations/{consultation}/complete', [ConsultationController::class, 'complete']);
    });

    // --- Rider Garage & LTO Compliance ---
    Route::get('user-motorcycles/archived', [UserMotorcycleController::class, 'archived']);
    Route::get('user-motorcycles/archived/{id}', [UserMotorcycleController::class, 'showArchived']);
    Route::post('/user-motorcycles/archived/{id}/restore', [UserMotorcycleController::class, 'restore']);
    Route::apiResource('user-motorcycles', UserMotorcycleController::class);

    Route::apiResource('personal-maintenance-entries', PersonalMaintenanceEntryController::class);

    Route::prefix('lto-compliance')->group(function () {
        Route::get('/', [LTOComplianceController::class, 'index']);
        Route::post('/scan', [LTOComplianceController::class, 'scan'])->middleware('throttle:10,60');
        Route::post('/{user_motorcycle}', [LTOComplianceController::class, 'store']);
        Route::get('/{lto_compliance}', [LTOComplianceController::class, 'show']);
        Route::get('/{lto_compliance}/image', [LTOComplianceController::class, 'showImage']);
    });

    // --- Consultations, Diagnostics & Service History ---
    Route::apiResource('consultations', ConsultationController::class);
    Route::patch('consultations/{consultation}/location', [ConsultationController::class, 'updateLocation']);
    Route::post('consultations/{consultation}/qr-challenge', [ConsultationQrController::class, 'store']);
    Route::get('consultations/{consultation}/qr-challenge/pending', [ConsultationQrController::class, 'pendingScan']);
    Route::post('consultations/{consultation}/qr-challenge/confirm', [ConsultationQrController::class, 'confirmArrival']);

    Route::apiResource('consultation-media', ConsultationMediaController::class)->only(['destroy']);
    Route::apiResource('consultations.diagnostic-reports', DiagnosticReportController::class)->shallow();
    Route::apiResource('maintenance-logs', MaintenanceLogController::class)->only(['index', 'store', 'show']);

    
    // --- Sellers, Rider Listings & Reviews ---
    Route::get('/seller/profile', [SellerController::class, 'myProfile']);
    Route::apiResource('sellers', SellerController::class)->except(['index', 'show']);
    Route::apiResource('reviews', ReviewController::class)->except(['index', 'show']);

    Route::get('/my-listings', [PartController::class, 'myListings']);
    Route::post('/parts', [PartController::class, 'store'])->middleware('throttle:20,1');
    Route::match(['post', 'put', 'patch'], '/parts/{part}', [PartController::class, 'update'])
        ->middleware('throttle:30,1');
    Route::patch('/parts/{part}/status', [PartController::class, 'updateStatus'])
        ->middleware('throttle:30,1');
    Route::delete('/parts/{part}', [PartController::class, 'destroy']);

    // --- Parts Marketplace Orders ---
    Route::get('/part-orders', [PartOrderController::class, 'index']);
    Route::post('/part-orders', [PartOrderController::class, 'store']);
    Route::get('/part-orders/{partOrder}', [PartOrderController::class, 'show']);
    Route::patch('/part-orders/{partOrder}/cancel', [PartOrderController::class, 'cancel']);

    // --- Real-Time Messaging & Push Device Tokens ---
    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations/consultation/{consultation}', [ConversationController::class, 'openForConsultation']);
    Route::post('/conversations/marketplace', [ConversationController::class, 'openForMarketplace']);
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
    Route::post('/conversations/{conversation}/read', [ConversationController::class, 'markRead']);

    Route::get('/conversations/{conversation}/messages', [MessageController::class, 'index']);
    Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store'])
        ->middleware('throttle:60,1');
    Route::get('/conversations/{conversation}/messages/{message}/attachment', [MessageController::class, 'attachment']);

    Route::post('/device-tokens', [DeviceTokenController::class, 'store'])
        ->middleware('throttle:30,1');
    Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy']);

    // --- System & Activity Notifications ---
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
    });
});

/*
|--------------------------------------------------------------------------
| 3. Admin Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'not.banned', 'admin'])->prefix('admin')->name('admin.')->group(function () {

    // Dashboard & Catalog Management
    Route::get('/stats', [AdminDashboardController::class, 'index']);
    Route::apiResource('brands', BrandController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('parts', PartController::class);

    // Account & Compliance Verifications
    Route::get('/mechanics/pending', [MechanicController::class, 'pendingApplications']);
    Route::get('/mechanics/{mechanic}/documents/{media}', [MechanicController::class, 'showDocument']);
    Route::patch('/mechanics/{mechanic}/verify', [MechanicController::class, 'verify']);
    Route::patch('/sellers/{seller}/verify', [SellerController::class, 'verify']);
    Route::get('/lto-compliance/pending', [LTOComplianceController::class, 'listpending']);
    Route::patch('/lto-compliance/{lto_compliance}/verify', [LTOComplianceController::class, 'verify']);

    
    // User & Content Moderation
    Route::apiResource('reviews', ReviewController::class)->only(['index', 'show', 'destroy']);
    Route::apiResource('users', UserController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::patch('/users/{user}/ban', [UserController::class, 'ban']);
    Route::patch('/users/{user}/unban', [UserController::class, 'unban']);
});