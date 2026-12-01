<?php


use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\MechanicController;
use App\Http\Controllers\ReviewController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MotorcycleController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\SellerController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ConsultationController;
use App\Http\Controllers\UserMotorcycleController;
use App\Http\Controllers\ConsultationMediaController;
use App\Http\Controllers\LTOComplianceController;
use App\Http\Controllers\DiagnosticReportController;
use App\Http\Controllers\MaintenanceLogController;
use App\Http\Controllers\ConsultationQrController;
use App\Http\Controllers\PersonalMaintenanceEntryController;



/*  
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum'); */
// --- Public Routes (Walay Login) ---
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Mao ni ang "Clean Way" para sa mga listahan nga pwedeng makita sa tanan
Route::apiResource('motorcycles', MotorcycleController::class)->only(['index', 'show']);
Route::apiResource('parts', PartController::class)->only(['index', 'show']);
Route::apiResource('mechanics', MechanicController::class)->only(['index', 'show']);
Route::apiResource('sellers', SellerController::class)->only(['index', 'show']);
Route::apiResource('categories', CategoryController::class)->only(['index']);
Route::apiResource('brands', BrandController::class)->only(['index']);
Route::apiResource('reviews', controller: ReviewController::class)->only(['index', 'show']);

// --- Protected Routes (Kinahanglan Login) ---
// 'not.banned' goes AFTER 'auth:sanctum' because it needs to know who the user is.
// A middleware only protects the routes written INSIDE its group.
Route::group(['middleware' => ['auth:sanctum', 'not.banned']], function () {

    Route::post('/logout', [AuthController::class, 'logout']);

    // Ang apiResource automatic na maghimo sa store, update (PUT/PATCH), ug destroy
    // Route::apiResource('motorcycles', MotorcycleController::class)->except(['index', 'show']);
    // Route::apiResource('parts', PartController::class)->except(['index', 'show']);
    Route::apiResource('mechanics', MechanicController::class)->except(['index', 'show']);
    Route::apiResource('sellers', SellerController::class)->except(['index', 'show']);
    Route::apiResource('reviews', ReviewController::class)->except(['index', 'show']);
    // Archived motorcycles (read-only)
    Route::get(
        'user-motorcycles/archived',
        [UserMotorcycleController::class, 'archived']
    );

    Route::get(
        'user-motorcycles/archived/{id}',
        [UserMotorcycleController::class, 'showArchived']
    );

    // Active motorcycle CRUD
    Route::apiResource('user-motorcycles', UserMotorcycleController::class);
    Route::apiResource('consultations', ConsultationController::class);
    Route::patch(
        'consultations/{consultation}/location',
        [ConsultationController::class, 'updateLocation']
    );
    Route::post(
        'consultations/{consultation}/qr-challenge',
        [ConsultationQrController::class, 'store']
    );
    Route::post(
        'consultations/{consultation}/qr-challenge/scan',
        [ConsultationQrController::class, 'scan']
    );
    Route::get(
        'consultations/{consultation}/qr-challenge/pending',
        [ConsultationQrController::class, 'pendingScan']
    );
    Route::post(
        'consultations/{consultation}/qr-challenge/confirm',
        [ConsultationQrController::class, 'confirmArrival']
    );
    Route::post(
        'consultations/{consultation}/complete',
        [ConsultationController::class, 'complete']
    );
    Route::get('mechanic/consultations', [ConsultationController::class, 'mechanicRequests']);
    // Para sa pag-delete o pag-manage og tagsa-tagsa nga file
    Route::apiResource('consultation-media', ConsultationMediaController::class)->only(['destroy']);
    // Diagnostic Reports (Shallow Nested Resource)
    Route::apiResource('consultations.diagnostic-reports', DiagnosticReportController::class)->shallow();
    Route::apiResource('maintenance-logs', MaintenanceLogController::class)
        ->only(['index', 'store', 'show']);
    // Personal Maintenance Entries (Rider-owned records)
    Route::apiResource(
        'personal-maintenance-entries',
        PersonalMaintenanceEntryController::class
    )->only(['index', 'store', 'show', 'update', 'destroy']);


    // --- RIDER ROUTES ---
    // Mag-submit og documents para sa iyang motor, ug i-check ang status sa iyang compliance
    Route::post('/lto-compliance/{user_motorcycle}', [LTOComplianceController::class, 'store']);
    Route::get('/lto-compliance', [LTOComplianceController::class, 'index']);
    Route::get('/lto-compliance/{lto_compliance}', [LTOComplianceController::class, 'show']);
    Route::get('/lto-compliance/{lto_compliance}/image', [LTOComplianceController::class, 'showImage']);

    Route::get('/mechanic-profile', [
        MechanicController::class,
        'myProfile',
    ]);
});



//SUPER DUPER ADMIN
Route::middleware(['auth:sanctum', 'not.banned', 'admin'])->prefix('admin')->group(function () {

    // 1. Dashboard Stats (Kani ang una para dili ma-intercept sa resource)
    Route::get('/stats', [AdminDashboardController::class, 'index']);
    Route::apiResource('brands', BrandController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('parts', PartController::class);
    // 2. Admin Reviews (Kini mo-generate og /api/admin/reviews)
    // Direkta na ni tanan: index, show, store, update, destroy para sa Admin
    Route::apiResource('reviews', ReviewController::class)->only(['index', 'show', 'destroy']);
    // Verification Routes
    Route::patch('/mechanics/{mechanic}/verify', [MechanicController::class, 'verify']);
    Route::patch('/sellers/{seller}/verify', [SellerController::class, 'verify']);
    // User Management CRUD
    Route::apiResource('users', UserController::class)->only(['index', 'show', 'update', 'destroy']);
    // 4. Verification Actions (Real-life Rider Buddy features)
    // Listahan sa tanang pending para ma-review sa admin
    Route::get('/lto-compliance/pending', [LTOComplianceController::class, 'listpending']);
    //Admin Verification (Approve/Reject)
    Route::patch('/lto-compliance/{lto_compliance}/verify', [LTOComplianceController::class, 'verify']);
    Route::patch('/users/{user}/ban', [UserController::class, 'ban']);
    Route::patch('/users/{user}/unban', [UserController::class, 'unban']);
});