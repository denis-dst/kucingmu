<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\AppSettingController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\StrayCatSurveyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PtmaCatCensusController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\Admin\AdminContactController;
use App\Http\Controllers\MasterWilayahController;
use App\Http\Controllers\ActivityAlbumController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\RepresentativeRegistrationController;
use App\Http\Controllers\Admin\AdminRepresentativeController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Cache;

Route::get('/', function () {
    $stats = Cache::remember('landing.public_stats', 300, function () {
        $mappedQuery = \App\Models\PetaAnabul::query()
            ->where('status', '!=', 'arsip');

        return [
            'total_cats' => \App\Models\Cat::count(),
            'ktam_issued' => \App\Models\KtamCard::count(),
            'medical_records' => \App\Models\MedicalRecord::count(),
            'census_count' => \App\Models\PtmaCatCensus::count() + \App\Models\StrayCatSurvey::count(),
            'total_users' => \App\Models\User::count(),
            'approved_representatives' => \App\Models\RepresentativeRegistration::where('status', 'approved')->count(),
            'mapped_cats_guest' => (clone $mappedQuery)->where('ownership_type', 'stray')->count(),
            'mapped_cats_all' => (clone $mappedQuery)->count(),
        ];
    });

    $stats['mapped_cats'] = Auth::check() ? $stats['mapped_cats_all'] : $stats['mapped_cats_guest'];

    $safeCacheCollection = function (string $key, int $ttl, callable $callback, string $modelClass) {
        $value = Cache::get($key);

        $isValid = $value instanceof \Illuminate\Database\Eloquent\Collection
            && ! $value->contains(fn ($item) => ! ($item instanceof $modelClass));

        if (! $isValid) {
            Cache::forget($key);
            $value = Cache::remember($key, $ttl, $callback);
        }

        return $value;
    };

    $events = $safeCacheCollection(
        'landing.active_events.v2',
        300,
        fn () => \App\Models\Event::where('status', 'active')->orderBy('date', 'asc')->get(),
        \App\Models\Event::class
    );
    $activityAlbums = $safeCacheCollection(
        'landing.activity_albums.v2',
        300,
        fn () => \App\Models\ActivityAlbum::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('activity_date', 'desc')
            ->orderBy('id', 'desc')
            ->get(),
        \App\Models\ActivityAlbum::class
    );

    return view('welcome', compact('events', 'activityAlbums', 'stats'));
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Workspace Role Switcher
    Route::post('/switch-workspace', [DashboardController::class, 'switchWorkspace'])->name('workspace.switch');
    Route::get('/switch-workspace/{role}', [DashboardController::class, 'switchWorkspace'])->name('workspace.switch.get');
});

// Member Routes
Route::middleware(['auth', 'role:member'])->group(function () {
    Route::post('/cat', [DashboardController::class, 'storeCat'])->name('cat.store');
    Route::post('/appointment', [DashboardController::class, 'storeAppointment'])->name('appointment.store');
    Route::get('/member/medical-records/{record}/summary', [\App\Http\Controllers\VetMedicalRecordController::class, 'memberSummary'])->name('member.medical-records.summary');
    Route::get('/member/medical-records/{record}/pdf', [\App\Http\Controllers\VetMedicalRecordController::class, 'memberPdf'])->name('member.medical-records.pdf');
});

use App\Http\Controllers\VetMedicalRecordController;

// Dokter & Verifikator Routes (KucingMu Veterinary Medical Record & SOAP)
Route::middleware(['auth', 'role:dokter,verifikator,admin,superadmin'])->prefix('dokter')->name('dokter.')->group(function () {
    Route::get('/medical-records', [VetMedicalRecordController::class, 'index'])->name('medical-records.index');
    Route::get('/medical-records/create', [VetMedicalRecordController::class, 'create'])->name('medical-records.create');
    Route::post('/medical-records', [VetMedicalRecordController::class, 'store'])->name('medical-records.store');
    Route::get('/medical-records/{record}', [VetMedicalRecordController::class, 'show'])->name('medical-records.show');
    Route::get('/medical-records/{record}/examine', [VetMedicalRecordController::class, 'stepper'])->name('medical-records.examine');
    Route::post('/medical-records/{record}/step/{step}', [VetMedicalRecordController::class, 'saveStep'])->name('medical-records.save-step');
    Route::post('/medical-records/{record}/touch-step', [VetMedicalRecordController::class, 'touchStep'])->name('medical-records.touch-step');
    Route::post('/medical-records/{record}/prescriptions', [VetMedicalRecordController::class, 'addPrescriptionItem'])->name('medical-records.prescription.add');
    Route::post('/medical-records/{record}/prescription-mode', [VetMedicalRecordController::class, 'setPrescriptionMode'])->name('medical-records.prescription.mode');
    Route::post('/medical-records/{record}/prescriptions/copy', [VetMedicalRecordController::class, 'copyPrescription'])->name('medical-records.prescription.copy');
    Route::delete('/prescription-items/{item}', [VetMedicalRecordController::class, 'deletePrescriptionItem'])->name('medical-records.prescription.delete');
    Route::post('/medical-records/{record}/finalize', [VetMedicalRecordController::class, 'finalize'])->name('medical-records.finalize');
    Route::post('/medical-records/{record}/amend', [VetMedicalRecordController::class, 'amend'])->name('medical-records.amend');
    Route::get('/medical-records/{record}/print', [VetMedicalRecordController::class, 'printSheet'])->name('medical-records.print');
    Route::delete('/medical-records/{record}', [VetMedicalRecordController::class, 'destroy'])->name('medical-records.destroy');
    Route::delete('/appointments/{appointment}', [VetMedicalRecordController::class, 'cancelAppointment'])->name('appointments.cancel');
    Route::get('/medicines/lookup', [VetMedicalRecordController::class, 'lookupMedicines'])->name('medicines.lookup');
    Route::get('/cats/{cat}/history', [VetMedicalRecordController::class, 'catMedicalHistory'])->name('cats.history');
});

// Dokter Legacy Quick Checkup Route
Route::middleware(['auth', 'role:dokter'])->group(function () {
    Route::post('/checkup/{appointment}', [DashboardController::class, 'storeCheckup'])->name('checkup.store');
});

// Volunteer Routes
Route::middleware(['auth', 'role:volunteer'])->group(function () {
    Route::get('/surveillance-kucing', [StrayCatSurveyController::class, 'index'])->name('volunteer.surveillance.index');
    Route::post('/surveillance-kucing', [StrayCatSurveyController::class, 'store'])->name('volunteer.surveillance.store');
    Route::get('/surveillance-kucing/{survey}/pdf', [StrayCatSurveyController::class, 'pdf'])->name('volunteer.surveillance.pdf');
    Route::post('/appointment/{appointment}/checkin', [DashboardController::class, 'checkInAppointment'])->name('appointment.checkin');
    Route::post('/quick-register', [DashboardController::class, 'quickRegister'])->name('quick-register');
    Route::post('/sync-offline', [DashboardController::class, 'syncOffline'])->name('volunteer.sync-offline');
    Route::post('/sync-offline-legacy', [DashboardController::class, 'syncOffline'])->name('sync-offline');

    // Sensus Kucing PTMA
    Route::get('/sensus-kucing/scan', [PtmaCatCensusController::class, 'scan'])->name('volunteer.census.scan');
    Route::post('/sensus-kucing/match', [PtmaCatCensusController::class, 'match'])->name('volunteer.census.match');
    Route::get('/sensus-kucing/missing-embeddings', [PtmaCatCensusController::class, 'getMissingEmbeddings'])->name('volunteer.census.missing-embeddings');
    Route::post('/sensus-kucing/sync-embeddings', [PtmaCatCensusController::class, 'syncEmbeddings'])->name('volunteer.census.sync-embeddings');
    Route::get('/sensus-kucing/next-id', [PtmaCatCensusController::class, 'nextId'])->name('volunteer.census.next-id');
    Route::get('/sensus-kucing/export-csv', [PtmaCatCensusController::class, 'exportCsv'])->name('volunteer.census.export');
    Route::resource('/sensus-kucing', PtmaCatCensusController::class, [
        'names' => 'volunteer.census',
        'parameters' => [
            'sensus-kucing' => 'census'
        ]
    ]);
});

// Public Contact Form Routes
Route::get('/kontak', [ContactController::class, 'index'])->name('contact.index');
Route::post('/kontak', [ContactController::class, 'store'])->name('contact.store');

// Public Event / Agenda Detail Routes
Route::get('/agenda/{event}', [EventController::class, 'show'])->name('events.show');
Route::get('/events/{event}', function (\App\Models\Event $event) {
    return redirect()->route('events.show', $event);
});

use App\Http\Controllers\Admin\AdminMailboxController;

// Verification Routes (Accessible by Verifikator, Admin, Superadmin)
Route::middleware(['auth', 'role:verifikator,admin,superadmin'])->group(function () {
    Route::post('/admin/cats/{cat}/verify-ktam', [DashboardController::class, 'verifyAndIssueKtam'])->name('admin.verify-ktam');
    Route::post('/verifikator/cats/{cat}/verify-ktam', [DashboardController::class, 'verifyAndIssueKtam'])->name('verifikator.verify-ktam');
});

// Admin & Superadmin Routes
Route::middleware(['auth', 'role:admin,superadmin'])->group(function () {
    Route::get('/export-data', [DashboardController::class, 'exportData'])->name('export-data');
    Route::get('/settings', [AppSettingController::class, 'index'])->name('admin.settings');
    Route::put('/settings', [AppSettingController::class, 'update'])->name('admin.settings.update');
    Route::post('/settings/toggle-vetmu', [AppSettingController::class, 'toggleVetMu'])->name('admin.settings.toggle-vetmu');
    Route::resource('/events', EventController::class, ['names' => 'admin.events', 'except' => ['show']]);

    // Admin Mailbox (Inbox & Outbox) Management
    Route::get('/admin/mail/inbox', [AdminMailboxController::class, 'inbox'])->name('admin.mail.inbox');
    Route::get('/admin/mail/inbox/{contact}', [AdminMailboxController::class, 'showInbox'])->name('admin.mail.inbox.show');
    Route::post('/admin/mail/inbox/{contact}/reply', [AdminMailboxController::class, 'replyInbox'])->name('admin.mail.inbox.reply');
    Route::post('/admin/mail/inbox/{contact}/status', [AdminMailboxController::class, 'markInboxStatus'])->name('admin.mail.inbox.status');
    Route::delete('/admin/mail/inbox/{contact}', [AdminMailboxController::class, 'destroyInbox'])->name('admin.mail.inbox.destroy');

    Route::get('/admin/mail/outbox', [AdminMailboxController::class, 'outbox'])->name('admin.mail.outbox');
    Route::get('/admin/mail/outbox/{outbox}', [AdminMailboxController::class, 'showOutbox'])->name('admin.mail.outbox.show');
    Route::post('/admin/mail/compose', [AdminMailboxController::class, 'compose'])->name('admin.mail.compose');
    Route::get('/admin/mail/broadcast', fn() => redirect()->route('admin.mail.outbox'));
    Route::post('/admin/mail/broadcast', [AdminMailboxController::class, 'broadcastKtamUpdate'])->name('admin.mail.broadcast');
    Route::get('/admin/mail/broadcast-ktam', fn() => redirect()->route('admin.mail.outbox'));
    Route::post('/admin/mail/broadcast-ktam', [AdminMailboxController::class, 'broadcastKtamUpdate'])->name('admin.mail.broadcast-ktam');
    Route::post('/admin/mail/outbox/{outbox}/resend', [AdminMailboxController::class, 'resendOutbox'])->name('admin.mail.outbox.resend');
    Route::post('/admin/mail/outbox/resend-all-failed', [AdminMailboxController::class, 'resendAllFailed'])->name('admin.mail.outbox.resend-all-failed');
    Route::post('/admin/mail/queue/process', [AdminMailboxController::class, 'processQueue'])->name('admin.mail.queue.process');
    Route::post('/admin/mail/test-smtp', [AdminMailboxController::class, 'testSmtp'])->name('admin.mail.test-smtp');
    Route::delete('/admin/mail/outbox/{outbox}', [AdminMailboxController::class, 'destroyOutbox'])->name('admin.mail.outbox.destroy');

    // Backward compatibility aliases
    Route::get('/admin/contacts', [AdminMailboxController::class, 'inbox'])->name('admin.contacts.index');
    Route::get('/admin/contacts/{contact}', [AdminMailboxController::class, 'showInbox'])->name('admin.contacts.show');
    Route::post('/admin/contacts/{contact}/respond', [AdminMailboxController::class, 'replyInbox'])->name('admin.contacts.respond');
    Route::post('/admin/contacts/{contact}/status', [AdminMailboxController::class, 'markInboxStatus'])->name('admin.contacts.status');
    Route::delete('/admin/contacts/{contact}', [AdminMailboxController::class, 'destroyInbox'])->name('admin.contacts.destroy');

    // Superadmin Master Wilayah Management
    Route::post('/superadmin/wilayah/seed-default', [MasterWilayahController::class, 'seedDefault'])->name('superadmin.wilayah.seed-default');
    Route::post('/superadmin/wilayah/{wilayah}/toggle-status', [MasterWilayahController::class, 'toggleStatus'])->name('superadmin.wilayah.toggle-status');
    Route::resource('/superadmin/wilayah', MasterWilayahController::class, ['names' => 'superadmin.wilayah']);

    // Superadmin Album Foto Kegiatan
    Route::post('/superadmin/albums/seed-default', [ActivityAlbumController::class, 'seedDefault'])->name('superadmin.albums.seed-default');
    Route::post('/superadmin/albums/{album}/toggle-status', [ActivityAlbumController::class, 'toggleStatus'])->name('superadmin.albums.toggle-status');
    Route::resource('/superadmin/albums', ActivityAlbumController::class, ['names' => 'superadmin.albums']);

    // Admin & Superadmin User Management & Impersonate
    Route::get('/admin/users', [AdminUserController::class, 'index'])->name('admin.users.index');
    Route::put('/admin/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('admin.users.update-role');
    Route::post('/admin/users/{user}/impersonate', [AdminUserController::class, 'impersonate'])->name('admin.users.impersonate');

    // Admin & Superadmin Penjaringan Representatif Management
    Route::get('/admin/representatives/export', [AdminRepresentativeController::class, 'export'])->name('admin.representatives.export');
    Route::get('/admin/representatives', [AdminRepresentativeController::class, 'index'])->name('admin.representatives.index');
    Route::get('/admin/representatives/{representative}', [AdminRepresentativeController::class, 'show'])->name('admin.representatives.show');
    Route::put('/admin/representatives/{representative}/status', [AdminRepresentativeController::class, 'updateStatus'])->name('admin.representatives.update-status');
    Route::delete('/admin/representatives/{representative}', [AdminRepresentativeController::class, 'destroy'])->name('admin.representatives.destroy');

    // Superadmin VetMu SaaS Management
    Route::prefix('admin/vetmu')->name('admin.vetmu.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'index'])->name('index');
        Route::get('/plans', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'plans'])->name('plans');
        Route::post('/plans', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'storePlan'])->name('plans.store');
        Route::put('/plans/{plan}', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'updatePlan'])->name('plans.update');
        Route::put('/clinics/{clinic}/subscription', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'updateClinicSubscription'])->name('clinics.subscription');
        Route::get('/payments', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'payments'])->name('payments');
        Route::post('/payments/{payment}/approve', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'approvePayment'])->name('payments.approve');
        Route::post('/payments/{payment}/reject', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'rejectPayment'])->name('payments.reject');
        Route::get('/settings', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'settings'])->name('settings');
        Route::put('/settings', [\App\Http\Controllers\Admin\AdminVetMuController::class, 'updateSettings'])->name('settings.update');
    });
});

// Impersonation Exit Route (Accessible by any authenticated user who has an active impersonation session)
Route::post('/impersonate/leave', [AdminUserController::class, 'leaveImpersonation'])
    ->middleware('auth')
    ->name('impersonate.leave');


// Shared Cat Management, KTAM Download & Preview & Photo Routes
Route::middleware(['auth'])->group(function () {
    Route::get('/cat/{cat}/edit', [DashboardController::class, 'editCat'])->name('cat.edit');
    Route::put('/cat/{cat}', [DashboardController::class, 'updateCat'])->name('cat.update');
    Route::delete('/cat/{cat}', [DashboardController::class, 'destroyCat'])->name('cat.destroy');
    Route::post('/cat/{cat}/toggle-status', [DashboardController::class, 'toggleCatStatus'])->name('cat.toggle-status');
    Route::get('/cat/{cat}/download-ktam', [DashboardController::class, 'downloadKtam'])->name('ktam.download');
    Route::get('/cat/{cat}/preview-ktam', [DashboardController::class, 'previewKtam'])->name('ktam.preview');
    Route::post('/cat/{cat}/photos', [DashboardController::class, 'uploadCatPhoto'])->name('cat.photos.store');
    Route::post('/photos/{photo}/set-primary', [DashboardController::class, 'setPrimaryPhoto'])->name('photos.set-primary');
    Route::delete('/photos/{photo}', [DashboardController::class, 'deletePhoto'])->name('photos.destroy');
});

// Public Verification Page (No Auth)
Route::get('/verify/{number}', [DashboardController::class, 'verifyKtam'])->name('ktam.verify');

// Public Penjaringan Representatif KucingMu Routes
Route::get('/penjaringan-representatif', [RepresentativeRegistrationController::class, 'create'])->name('representative.register');
Route::post('/penjaringan-representatif', [RepresentativeRegistrationController::class, 'store'])->name('representative.store');
Route::get('/penjaringan-representatif/sukses/{number}', [RepresentativeRegistrationController::class, 'success'])->name('representative.success');
Route::get('/api/representatives/provinces', [RepresentativeRegistrationController::class, 'getProvincesApi'])->name('api.representatives.provinces');
Route::get('/api/representatives/regencies', [RepresentativeRegistrationController::class, 'getRegenciesApi'])->name('api.representatives.regencies');
Route::get('/api/representatives/districts', [RepresentativeRegistrationController::class, 'getDistrictsApi'])->name('api.representatives.districts');
Route::get('/api/representatives/villages', [RepresentativeRegistrationController::class, 'getVillagesApi'])->name('api.representatives.villages');
Route::get('/api/representatives/markers', [RepresentativeRegistrationController::class, 'getApprovedMarkersApi'])->name('api.representatives.markers');
Route::redirect('/representatif', '/penjaringan-representatif');
Route::redirect('/daftar-representatif', '/penjaringan-representatif');

// Public Privacy Policy Page (Standar Nasional UU PDP No. 27/2022)
Route::get('/kebijakan-privasi', function () {
    return view('privacy-policy');
})->name('privacy.policy');
Route::redirect('/privacy-policy', '/kebijakan-privasi');
Route::redirect('/privacy', '/kebijakan-privasi');

// Language Switcher Route
Route::get('/lang/{locale}', function ($locale) {
    if (in_array($locale, ['id', 'en'])) {
        session(['locale' => $locale]);
    }
    return redirect()->back();
})->name('lang.switch');

// ── Peta Anabul Routes (GIS-based Cat Mapping) ──
use App\Http\Controllers\PetaAnabulController;

// Akses Publik: Bisa dilihat tanpa login
Route::get('/peta-anabul', [PetaAnabulController::class, 'index'])->name('peta-anabul.index');
Route::get('/peta-anabul/markers', [PetaAnabulController::class, 'markers'])->name('peta-anabul.markers');

// Akses Member: Wajib login sebagai member untuk menambah & memperbarui
Route::middleware(['auth', 'role:member'])->group(function () {
    Route::get('/peta-anabul/tambah', [PetaAnabulController::class, 'create'])->name('peta-anabul.create');
    Route::post('/peta-anabul', [PetaAnabulController::class, 'store'])->name('peta-anabul.store');
    Route::post('/peta-anabul/{petaAnabul}/update-info', [PetaAnabulController::class, 'storeUpdate'])->name('peta-anabul.update-info');
    Route::get('/peta-anabul/{petaAnabul}/edit', [PetaAnabulController::class, 'edit'])->name('peta-anabul.edit');
    Route::put('/peta-anabul/{petaAnabul}', [PetaAnabulController::class, 'update'])->name('peta-anabul.update');
    Route::delete('/peta-anabul/{petaAnabul}', [PetaAnabulController::class, 'destroy'])->name('peta-anabul.destroy');
});

// Detail anabul dapat diakses publik tanpa login
Route::get('/peta-anabul/{petaAnabul}', [PetaAnabulController::class, 'show'])->name('peta-anabul.show');

// ── Temu Anabul Routes (Lost & Found Platform) ──
use App\Http\Controllers\TemuAnabulController;

// Akses Publik: Bisa dilihat & dicari tanpa login
Route::get('/temu-anabul', [TemuAnabulController::class, 'index'])->name('temu-anabul.index');
Route::get('/temu-anabul/peta', [TemuAnabulController::class, 'map'])->name('temu-anabul.map');
Route::get('/temu-anabul/markers', [TemuAnabulController::class, 'markers'])->name('temu-anabul.markers');

// Akses Member: Wajib login sebagai member untuk membuat laporan, jejak, dan reuni
Route::middleware(['auth', 'role:member'])->group(function () {
    Route::get('/temu-anabul/lapor', [TemuAnabulController::class, 'create'])->name('temu-anabul.create');
    Route::post('/temu-anabul', [TemuAnabulController::class, 'store'])->name('temu-anabul.store');
    Route::post('/temu-anabul/{temuAnabul}/sighting', [TemuAnabulController::class, 'storeSighting'])->name('temu-anabul.sighting');
    Route::post('/temu-anabul/{temuAnabul}/reunited', [TemuAnabulController::class, 'markReunited'])->name('temu-anabul.reunited');
    Route::get('/temu-anabul/{temuAnabul}/edit', [TemuAnabulController::class, 'edit'])->name('temu-anabul.edit');
    Route::put('/temu-anabul/{temuAnabul}', [TemuAnabulController::class, 'update'])->name('temu-anabul.update');
    Route::delete('/temu-anabul/{temuAnabul}', [TemuAnabulController::class, 'destroy'])->name('temu-anabul.destroy');
});

// Poster pencarian & detail laporan dapat dilihat publik tanpa login
Route::get('/temu-anabul/{temuAnabul}/poster', [TemuAnabulController::class, 'poster'])->name('temu-anabul.poster');
Route::get('/temu-anabul/{temuAnabul}', [TemuAnabulController::class, 'show'])->name('temu-anabul.show');

// ── Farmasi & Apotek Routes ──
use App\Http\Controllers\PharmacyController;

Route::middleware(['auth', 'role:farmasi,admin,superadmin'])->prefix('farmasi')->name('farmasi.')->group(function () {
    Route::get('/prescriptions', [PharmacyController::class, 'index'])->name('prescriptions.index');
    Route::get('/prescriptions/{prescription}', [PharmacyController::class, 'show'])->name('prescriptions.show');
    Route::post('/prescriptions/{prescription}/dispense', [PharmacyController::class, 'dispense'])->name('prescriptions.dispense');
});

// ── Belasungkawa & Memorial Kucing Routes ──
use App\Http\Controllers\CatCondolenceController;

Route::middleware(['auth'])->group(function () {
    Route::get('/cat/{cat}/memorial', [CatCondolenceController::class, 'show'])->name('cat.memorial');
    Route::post('/cat/{cat}/condolence', [CatCondolenceController::class, 'store'])->name('cat.memorial.store');
    Route::get('/cat/{cat}/memorial-poster', [CatCondolenceController::class, 'poster'])->name('cat.memorial.poster');
});

// ── Notifikasi Pengguna Routes ──
use App\Http\Controllers\NotificationController;

Route::middleware(['auth'])->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/mark-all-read', [NotificationController::class, 'markAllRead'])->name('mark-all-read');
    Route::match(['get', 'post'], '/{notification}/read', [NotificationController::class, 'markRead'])->name('read');
});

require __DIR__.'/auth.php';
require __DIR__.'/vetmu.php';
