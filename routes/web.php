<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminPromoCodeController;
use App\Http\Controllers\AppointmentBookingController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OwnerAiController;
use App\Http\Controllers\OwnerCarePlanController;
use App\Http\Controllers\OwnerFavoriteController;
use App\Http\Controllers\OwnerPetController;
use App\Http\Controllers\OwnerPreventiveRecordController;
use App\Http\Controllers\PrescriptionController;
use App\Http\Controllers\VetConsultationController;
use App\Http\Controllers\VetListingController;
use App\Http\Controllers\VetProfileController;
use Illuminate\Support\Facades\Route;

// Public Discovery & Profiles
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/vets', fn () => redirect('/#directory'))->name('vets.index');
Route::get('/vets/{vet}', [HomeController::class, 'showVet'])->name('vets.show');
Route::get('/vets/{vet}/availability', [AppointmentBookingController::class, 'availability'])->name('vets.availability');

// Real Email / Password Authentication (zero demo-login bypasses)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->name('register.store');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Pet Parent Portal (Phase 0 active + Phase 1 sidebar roadmap placeholders)
Route::middleware(['auth', 'role:owner'])
    ->prefix('owner')
    ->name('owner.')
    ->group(function (): void {
        Route::get('/dashboard', [OwnerPetController::class, 'dashboard'])->name('dashboard');
        Route::get('/pets', [OwnerPetController::class, 'index'])->name('pets.index');
        Route::post('/pets', [OwnerPetController::class, 'store'])->name('pets.store');
        Route::get('/pets/{pet}', [OwnerPetController::class, 'show'])->name('pets.show');
        Route::put('/pets/{pet}', [OwnerPetController::class, 'update'])->name('pets.update');
        Route::delete('/pets/{pet}', [OwnerPetController::class, 'destroy'])->name('pets.destroy');
        Route::post('/pets/{pet}/restore', [OwnerPetController::class, 'restore'])->name('pets.restore');
        Route::post('/pets/{pet}/preventive-records', [OwnerPreventiveRecordController::class, 'store'])->name('pets.preventive-records.store');
        Route::put('/preventive-records/{record}', [OwnerPreventiveRecordController::class, 'update'])->name('preventive-records.update');
        Route::delete('/preventive-records/{record}', [OwnerPreventiveRecordController::class, 'destroy'])->name('preventive-records.destroy');
        Route::post('/favorites/{vet}/toggle', [OwnerFavoriteController::class, 'toggle'])->name('favorites.toggle');
        Route::post('/promo/validate', [AppointmentBookingController::class, 'validatePromo'])->name('promo.validate');
        Route::post('/ai/triage', [OwnerAiController::class, 'triage'])->name('ai.triage');
        Route::post('/pets/{pet}/ai-advisor', [OwnerAiController::class, 'safetyAdvisor'])->name('pets.ai-advisor');

        Route::get('/book/{vet}', [AppointmentBookingController::class, 'create'])->name('book');
        Route::post('/book/{vet}', [AppointmentBookingController::class, 'store'])->name('book.store');
        Route::get('/appointments', [AppointmentBookingController::class, 'index'])->name('appointments.index');
        Route::post('/appointments/{appointment}/review', [AppointmentBookingController::class, 'submitReview'])->name('appointments.review');

        Route::get('/care-plans', [OwnerCarePlanController::class, 'index'])->name('care-plans.index');
        Route::post('/care-tasks/{task}/checkoff', [OwnerCarePlanController::class, 'toggleCheckoff'])->name('care-tasks.checkoff');

        Route::get('/tickets', fn () => view('portal.coming_soon', [
            'portalTitle' => 'Pet Parent Portal',
            'pageTitle' => 'Support Desk',
            'phaseNote' => 'Scheduled for Phase 1 (Ticket 11): Submit booking disputes, refund inquiries, and clinic tickets directly to Admin.',
        ]))->name('tickets.index');
    });

// Shared Authenticated Documents (strict ownership authorization in controllers)
Route::middleware('auth')->group(function (): void {
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/prescriptions/{record}', [PrescriptionController::class, 'show'])->name('prescriptions.show');
});

// Veterinarian Portal (Phase 0 active + Phase 1 sidebar roadmap placeholders)
Route::middleware(['auth', 'role:vet'])
    ->prefix('vet')
    ->name('vet.')
    ->group(function (): void {
        Route::get('/dashboard', [VetProfileController::class, 'dashboard'])->name('dashboard');
        Route::get('/appointments/{appointment}', [VetConsultationController::class, 'show'])->name('appointments.show');
        Route::post('/appointments/{appointment}/start', [VetConsultationController::class, 'start'])->name('appointments.start');
        Route::post('/appointments/{appointment}/reschedule', [VetConsultationController::class, 'reschedule'])->name('appointments.reschedule');
        Route::post('/appointments/{appointment}/cancel', [VetConsultationController::class, 'cancel'])->name('appointments.cancel');
        Route::post('/appointments/{appointment}/no-show', [VetConsultationController::class, 'markNoShow'])->name('appointments.no-show');
        Route::post('/appointments/{appointment}/complete', [VetConsultationController::class, 'complete'])->name('appointments.complete');
        Route::post('/appointments/{appointment}/ai-soap', [VetConsultationController::class, 'draftAiSoap'])->name('appointments.ai-soap');
        Route::put('/prescriptions/{record}', [VetConsultationController::class, 'amend'])->name('prescriptions.amend');
        Route::get('/settings', [VetProfileController::class, 'editSettings'])->name('settings');
        Route::put('/settings', [VetProfileController::class, 'updateSettings'])->name('settings.update');

        Route::get('/listing', [VetListingController::class, 'show'])->name('listing');
        Route::post('/listing/renew', [VetListingController::class, 'renew'])->name('listing.renew');

        Route::get('/tickets', fn () => view('portal.coming_soon', [
            'portalTitle' => 'Veterinarian Portal',
            'pageTitle' => 'Support Desk',
            'phaseNote' => 'Scheduled for Phase 1 (Ticket 11): Submit clinic or booking support tickets directly to Admin.',
        ]))->name('tickets.index');
    });

// Admin Portal (Phase 0 active + Phase 1 sidebar roadmap placeholders)
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/dashboard', [AdminDashboardController::class, 'dashboard'])->name('dashboard');

        Route::get('/vets', fn () => view('portal.coming_soon', [
            'portalTitle' => 'Admin Portal',
            'pageTitle' => 'Veterinarians & Listing Moderation',
            'phaseNote' => 'Scheduled for Phase 1 (Ticket 11): Active / Suspended visibility toggle and +30 Days Manual Listing Grant.',
        ]))->name('vets.index');

        Route::get('/promos', [AdminPromoCodeController::class, 'index'])->name('promos.index');
        Route::post('/promos', [AdminPromoCodeController::class, 'store'])->name('promos.store');
        Route::post('/promos/{promo}/toggle', [AdminPromoCodeController::class, 'toggle'])->name('promos.toggle');
        Route::delete('/promos/{promo}', [AdminPromoCodeController::class, 'destroy'])->name('promos.destroy');

        Route::get('/tickets', fn () => view('portal.coming_soon', [
            'portalTitle' => 'Admin Portal',
            'pageTitle' => 'Dispute Desk & Direct Intervention',
            'phaseNote' => 'Scheduled for Phase 1 (Ticket 11): Support Ticket resolution with Reassign Vet, Force-Reschedule, and Cancel & Refund Deposit.',
        ]))->name('tickets.index');
    });
