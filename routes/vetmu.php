<?php

use App\Http\Controllers\VetMu\VetMuBillingController;
use App\Http\Controllers\VetMu\VetMuCatalogController;
use App\Http\Controllers\VetMu\VetMuDashboardController;
use App\Http\Controllers\VetMu\VetMuMedicalRecordController;
use App\Http\Controllers\VetMu\VetMuPatientController;
use App\Http\Controllers\VetMu\VetMuPharmacyController;
use App\Http\Controllers\VetMu\VetMuPublicController;
use App\Http\Controllers\VetMu\VetMuSubscriptionController;
use App\Http\Controllers\VetMu\VetMuTeamController;
use Illuminate\Support\Facades\Route;

// Public VetMu Landing, Auth & Webhook
Route::prefix('vetmu')->name('vetmu.')->group(function () {
    Route::middleware('vetmu.enabled')->group(function () {
        Route::get('/', [VetMuPublicController::class, 'landing'])->name('landing');
        Route::get('/register', [VetMuPublicController::class, 'showRegister'])->name('register');
        Route::post('/register', [VetMuPublicController::class, 'register'])->name('register.store');
        Route::get('/login', [VetMuPublicController::class, 'showLogin'])->name('login');
        Route::post('/login', [VetMuPublicController::class, 'login'])->name('login.store');
    });
    Route::post('/webhooks/xendit', [VetMuPublicController::class, 'xenditWebhook'])->name('webhook.xendit');
});

// Authenticated Clinic Workspace (/vetmu/app/...)
Route::middleware(['auth', 'vetmu.enabled', 'vetmu.clinic'])->prefix('vetmu/app')->name('vetmu.')->group(function () {
    Route::get('/dashboard', [VetMuDashboardController::class, 'index'])->name('dashboard');
    Route::post('/switch-clinic/{clinic}', [VetMuDashboardController::class, 'switchClinic'])->name('switch-clinic');

    // Walk-in & Multi-Species Patients
    Route::get('/patients', [VetMuPatientController::class, 'index'])->name('patients.index');
    Route::get('/patients/create', [VetMuPatientController::class, 'create'])->middleware('vetmu.active_sub')->name('patients.create');
    Route::post('/patients', [VetMuPatientController::class, 'store'])->middleware('vetmu.active_sub')->name('patients.store');
    Route::get('/patients/{patient}', [VetMuPatientController::class, 'show'])->name('patients.show');

    Route::middleware(['vetmu.active_sub', 'vetmu.feature:allow_ktakumu_linking'])->group(function () {
        Route::post('/patients/{patient}/link-ktakumu', [VetMuPatientController::class, 'linkKtakumu'])->name('patients.link-ktakumu');
        Route::delete('/patients/{patient}/unlink-ktakumu', [VetMuPatientController::class, 'unlinkKtakumu'])->name('patients.unlink-ktakumu');
    });

    // Clinical SOAP Medical Records (Identical 5-step workflow)
    Route::get('/medical-records', [VetMuMedicalRecordController::class, 'index'])->name('medical-records.index');
    Route::get('/medical-records/create', [VetMuMedicalRecordController::class, 'create'])->middleware('vetmu.active_sub')->name('medical-records.create');
    Route::post('/medical-records', [VetMuMedicalRecordController::class, 'store'])->middleware('vetmu.active_sub')->name('medical-records.store');
    Route::get('/medical-records/{record}', [VetMuMedicalRecordController::class, 'show'])->name('medical-records.show');
    Route::get('/medical-records/{record}/examine', [VetMuMedicalRecordController::class, 'stepper'])->name('medical-records.examine');
    Route::post('/medical-records/{record}/touch-step', [VetMuMedicalRecordController::class, 'touchStep'])->name('medical-records.touch-step');
    Route::get('/medical-records/{record}/print', [VetMuMedicalRecordController::class, 'printSheet'])->name('medical-records.print');

    Route::middleware('vetmu.active_sub')->group(function () {
        Route::post('/medical-records/{record}/step/{step}', [VetMuMedicalRecordController::class, 'saveStep'])->name('medical-records.save-step');
        Route::post('/medical-records/{record}/sync-services', [VetMuMedicalRecordController::class, 'syncServices'])->name('medical-records.sync-services');
        Route::post('/medical-records/{record}/prescriptions', [VetMuMedicalRecordController::class, 'addPrescriptionItem'])->name('medical-records.prescription.add');
        Route::post('/medical-records/{record}/prescription-mode', [VetMuMedicalRecordController::class, 'setPrescriptionMode'])->name('medical-records.prescription.mode');
        Route::post('/medical-records/{record}/prescriptions/copy', [VetMuMedicalRecordController::class, 'copyPrescription'])->name('medical-records.prescription.copy');
        Route::delete('/prescription-items/{item}', [VetMuMedicalRecordController::class, 'deletePrescriptionItem'])->name('medical-records.prescription.delete');
        Route::post('/medical-records/{record}/finalize', [VetMuMedicalRecordController::class, 'finalize'])->name('medical-records.finalize');
        Route::post('/medical-records/{record}/amend', [VetMuMedicalRecordController::class, 'amend'])->name('medical-records.amend');
        Route::delete('/medical-records/{record}', [VetMuMedicalRecordController::class, 'destroy'])->name('medical-records.destroy');
    });

    // Clinic Pharmacy Queue
    Route::get('/farmasi/prescriptions', [VetMuPharmacyController::class, 'index'])->name('farmasi.prescriptions.index');
    Route::get('/farmasi/prescriptions/{prescription}', [VetMuPharmacyController::class, 'show'])->name('farmasi.prescriptions.show');
    Route::post('/farmasi/prescriptions/{prescription}/dispense', [VetMuPharmacyController::class, 'dispense'])
        ->middleware('vetmu.active_sub')
        ->name('farmasi.prescriptions.dispense');

    // Clinic Owner Only Area
    Route::middleware('vetmu.owner')->group(function () {
        Route::get('/subscription', [VetMuSubscriptionController::class, 'index'])->name('subscription.index');
        Route::post('/subscription/checkout', [VetMuSubscriptionController::class, 'checkout'])->name('subscription.checkout');

        Route::get('/settings', [VetMuDashboardController::class, 'settings'])->name('settings');
        Route::put('/settings', [VetMuDashboardController::class, 'updateSettings'])->middleware('vetmu.active_sub')->name('settings.update');

        // Team Management (Dokter & Farmasi)
        Route::middleware('vetmu.feature:allow_team_management')->group(function () {
            Route::get('/team', [VetMuTeamController::class, 'index'])->name('team.index');
            Route::post('/team', [VetMuTeamController::class, 'store'])->middleware('vetmu.active_sub')->name('team.store');
            Route::post('/team/owner-capabilities', [VetMuTeamController::class, 'updateOwnerCapabilities'])->middleware('vetmu.active_sub')->name('team.owner-capabilities');
            Route::post('/team/{member}/toggle-status', [VetMuTeamController::class, 'toggleStatus'])->middleware('vetmu.active_sub')->name('team.toggle-status');
        });

        // Clinic Service Pricing
        Route::middleware('vetmu.feature:allow_service_pricing')->group(function () {
            Route::get('/services', [VetMuCatalogController::class, 'services'])->name('services.index');
            Route::post('/services', [VetMuCatalogController::class, 'storeService'])->middleware('vetmu.active_sub')->name('services.store');
            Route::put('/services/{service}', [VetMuCatalogController::class, 'updateService'])->middleware('vetmu.active_sub')->name('services.update');
            Route::delete('/services/{service}', [VetMuCatalogController::class, 'destroyService'])->middleware('vetmu.active_sub')->name('services.destroy');
        });

        // Clinic Medicines & Prescription Pricing
        Route::middleware('vetmu.feature:allow_medicine_inventory')->group(function () {
            Route::get('/medicines', [VetMuCatalogController::class, 'medicines'])->name('medicines.index');
            Route::post('/medicines', [VetMuCatalogController::class, 'storeMedicine'])->middleware('vetmu.active_sub')->name('medicines.store');
            Route::get('/medicines/import', fn () => redirect()->route('vetmu.medicines.index'))->name('medicines.import.redirect');
            Route::post('/medicines/import', [VetMuCatalogController::class, 'importBaseMedicine'])->middleware('vetmu.active_sub')->name('medicines.import');
            Route::put('/medicines/{medicine}', [VetMuCatalogController::class, 'updateMedicine'])->middleware('vetmu.active_sub')->name('medicines.update');
            Route::delete('/medicines/{medicine}', [VetMuCatalogController::class, 'destroyMedicine'])->middleware('vetmu.active_sub')->name('medicines.destroy');
        });

        // Clinic Cashier & Invoicing
        Route::middleware('vetmu.feature:allow_billing_invoice')->group(function () {
            Route::get('/billing', [VetMuBillingController::class, 'index'])->name('billing.index');
            Route::post('/billing/from-record/{record}', [VetMuBillingController::class, 'createFromRecord'])->middleware('vetmu.active_sub')->name('billing.from-record');
            Route::get('/billing/{invoice}', [VetMuBillingController::class, 'show'])->name('billing.show');
            Route::post('/billing/{invoice}/items', [VetMuBillingController::class, 'addItem'])->middleware('vetmu.active_sub')->name('billing.items.store');
            Route::put('/billing/{invoice}/items/{item}', [VetMuBillingController::class, 'updateItem'])->middleware('vetmu.active_sub')->name('billing.items.update');
            Route::delete('/billing/{invoice}/items/{item}', [VetMuBillingController::class, 'deleteItem'])->middleware('vetmu.active_sub')->name('billing.items.destroy');
            Route::put('/billing/{invoice}/discount', [VetMuBillingController::class, 'updateDiscount'])->middleware('vetmu.active_sub')->name('billing.discount');
            Route::post('/billing/{invoice}/pay', [VetMuBillingController::class, 'markPaid'])->middleware('vetmu.active_sub')->name('billing.pay');
            Route::get('/billing/{invoice}/receipt', [VetMuBillingController::class, 'receiptPdf'])->name('billing.receipt');
        });

        // Clinic Financial Reports
        Route::get('/reports', [VetMuBillingController::class, 'reports'])
            ->middleware('vetmu.feature:allow_financial_reports')
            ->name('reports.index');
    });
});
