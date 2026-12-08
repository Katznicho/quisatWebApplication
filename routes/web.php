<?php

use App\Http\Controllers\AdminManagementController;
use App\Http\Controllers\AdvertisementController;
use App\Http\Controllers\BusinessAccountStatementController;
use App\Http\Controllers\BusinessCategoryController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessRegistrationController;
use App\Http\Controllers\BusinessRegistrationDocumentController;
use App\Http\Controllers\BusinessWalletController;
use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ClinicPatientController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentTypeController;
use App\Http\Controllers\FeatureController;
use App\Http\Controllers\KidsEventController;
use App\Http\Controllers\KidsFunVenueController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ParentCornerController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SchoolManagement\ParentGuardianController;
use App\Http\Controllers\SchoolManagement\StudentController;
use App\Http\Controllers\SupportChildController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TermController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WithdrawalSettingsController;

// Test route for chat functionality (no auth required)
Route::get('/chat-test', function () {
    return view('chat.test');
})->name('chat.test');

// Test route with real contacts (no auth required)
Route::get('/chat-demo', function () {
    $contacts = \App\Models\User::whereNotNull('business_id')->take(5)->get();

    return view('chat.demo', compact('contacts'));
})->name('chat.demo');

// Test route that mimics the main chat page (no auth required)
Route::get('/chat-test-main', function () {
    $user = \App\Models\User::first(); // Get first user for testing
    if (! $user) {
        return 'No users found in database';
    }

    // Get contacts for this user
    $contacts = \App\Models\User::where('business_id', $user->business_id)
        ->where('id', '!=', $user->id)
        ->with('role')
        ->get();

    // Get conversations (empty for testing)
    $conversations = collect();

    // Mock the authenticated user for the view
    auth()->login($user);

    return view('chat.index', compact('conversations', 'contacts'));
})->name('chat.test-main');

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/livewire/update', function () {
    $previous = url()->previous();
    if ($previous && ! str_contains($previous, '/livewire/update')) {
        return redirect()->to($previous);
    }

    return redirect()->to(auth()->check() ? route('dashboard') : url('/'));
})->name('livewire.update.fallback');

Route::redirect('/', 'login');

// Business Registration Routes (Public)
Route::get('/business/register', [BusinessRegistrationController::class, 'showRegistrationForm'])->name('business.register');
Route::post('/business/register', [BusinessRegistrationController::class, 'register']);
Route::get('/business/register/categories/{categoryId}/documents', [BusinessRegistrationController::class, 'categoryDocuments'])->name('business.register.category-documents');
Route::get('/business/registration/success', [BusinessRegistrationController::class, 'registrationSuccess'])->name('business.registration.success');
Route::post('/business/resend-verification', [BusinessRegistrationController::class, 'resendVerification'])->name('business.resend.verification');
Route::get('/email/confirm/{id}/{hash}', \App\Http\Controllers\SignedEmailVerificationController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->name('quisat.verification.verify');

// Route::get("makePayment",[PaymentController::class,"makePayment"])->name("makePayment");

Route::middleware(['auth:sanctum', 'quisat.verified'])->group(function () {

    // Route for the getting the data feed
    // Route::get('/json-data-feed', [DataFeedController::class, 'getDataFeed'])->name('json_data_feed');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Push notifications (admin compose + web device registration)
    Route::get('push-notifications', [\App\Http\Controllers\PushBroadcastController::class, 'index'])->name('push-notifications.index');
    Route::get('push-notifications/devices', [\App\Http\Controllers\DeviceTokenAdminController::class, 'index'])->name('push-notifications.devices');
    Route::get('push-notifications/create', [\App\Http\Controllers\PushBroadcastController::class, 'create'])->name('push-notifications.create');
    Route::post('push-notifications', [\App\Http\Controllers\PushBroadcastController::class, 'store'])->name('push-notifications.store');
    Route::get('push-notifications/{pushNotification}', [\App\Http\Controllers\PushBroadcastController::class, 'show'])->name('push-notifications.show');
    Route::get('web-push/vapid-public-key', [\App\Http\Controllers\WebPushDeviceController::class, 'vapidPublicKey'])->name('web-push.vapid-key');
    Route::post('web-push/subscribe', [\App\Http\Controllers\WebPushDeviceController::class, 'store'])->name('web-push.subscribe');
    Route::delete('web-push/unsubscribe', [\App\Http\Controllers\WebPushDeviceController::class, 'destroy'])->name('web-push.unsubscribe');

    Route::impersonate();

    Route::resource('businesses', BusinessController::class);
    Route::patch('businesses/{business}/update-logo', [BusinessController::class, 'updateLogo'])->name('businesses.update-logo');
    Route::patch('businesses/{business}/update-social-media', [BusinessController::class, 'updateSocialMedia'])->name('businesses.update-social-media');
    Route::get('businesses/{business}/registration-documents/{document}', [BusinessRegistrationDocumentController::class, 'download'])
        ->name('businesses.registration-documents.download');
    Route::post('businesses/{business}/registration-documents', [BusinessRegistrationDocumentController::class, 'store'])
        ->name('businesses.registration-documents.store');

    Route::prefix('business/wallet')->name('business.wallet.')->group(function () {
        Route::get('/', [BusinessWalletController::class, 'index'])->name('index');
        Route::post('/setup-pin', [BusinessWalletController::class, 'setupPin'])->name('setup-pin');
        Route::post('/change-pin', [BusinessWalletController::class, 'changePin'])->name('change-pin');
        Route::post('/reset-pin', [BusinessWalletController::class, 'resetPin'])->name('reset-pin');
        Route::post('/withdraw', [BusinessWalletController::class, 'withdraw'])->name('withdraw');
        Route::post('/withdraw-bank', [BusinessWalletController::class, 'withdrawToBank'])->name('withdraw-bank');
        Route::post('/tiers', [BusinessWalletController::class, 'updateTiers'])->name('tiers');
        Route::get('/estimate-fee', [BusinessWalletController::class, 'estimateFee'])->name('estimate-fee');
    });

    Route::prefix('business/statement')->name('business.statement.')->group(function () {
        Route::get('/', [BusinessAccountStatementController::class, 'index'])->name('index');
        Route::get('/download', [BusinessAccountStatementController::class, 'download'])->name('download');
        Route::post('/email', [BusinessAccountStatementController::class, 'email'])->name('email');
    });
    Route::resource('support', SupportController::class);
    Route::resource('transactions', TransactionController::class);
    // User routes - custom routes must come before resource route to avoid conflicts
    Route::get('/users/bulk-upload', [UserController::class, 'bulkUploadPage'])->name('users.bulk-upload-page');
    Route::get('/users/download-template', [UserController::class, 'downloadTemplate'])->name('users.download-template');
    Route::post('/users/bulk-upload', [UserController::class, 'bulkUpload'])->name('users.bulk-upload');
    Route::resource('users', UserController::class);
    Route::resource('roles', RoleController::class);
    Route::middleware('super.admin')->group(function () {
        Route::resource('features', FeatureController::class);
        Route::resource('currency', CurrencyController::class);
        Route::resource('countries', CountryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('business-categories', BusinessCategoryController::class);
        Route::get('document-types', [DocumentTypeController::class, 'index'])->name('document-types.index');
        Route::get('marzpay/settings', [\App\Http\Controllers\MarzPaySettingsController::class, 'edit'])->name('marzpay.settings.edit');
        Route::put('marzpay/settings', [\App\Http\Controllers\MarzPaySettingsController::class, 'update'])->name('marzpay.settings.update');
        Route::get('mobile-app/settings', [\App\Http\Controllers\MobileAppSettingsController::class, 'edit'])->name('mobile-app.settings.edit');
        Route::put('mobile-app/settings', [\App\Http\Controllers\MobileAppSettingsController::class, 'update'])->name('mobile-app.settings.update');
        Route::get('marzpay/transactions', [\App\Http\Controllers\MarzPayTransactionController::class, 'index'])->name('marzpay.transactions.index');
        Route::get('marzsms', [\App\Http\Controllers\MarzSmsController::class, 'index'])->name('marzsms.index');
        Route::put('marzsms/settings', [\App\Http\Controllers\MarzSmsController::class, 'updateSettings'])->name('marzsms.settings.update');
        Route::post('marzsms/topups', [\App\Http\Controllers\MarzSmsController::class, 'topup'])->name('marzsms.topups.store');
        Route::post('marzsms/topups/{topup}/sync', [\App\Http\Controllers\MarzSmsController::class, 'syncTopup'])->name('marzsms.topups.sync');
        Route::post('marzsms/test', [\App\Http\Controllers\MarzSmsController::class, 'sendTest'])->name('marzsms.test');
        Route::get('withdrawal/settings', [WithdrawalSettingsController::class, 'edit'])->name('withdrawal.settings.edit');
        Route::get('login-adverts', function () {
            return view('login-adverts.index');
        })->name('login-adverts.index');
        Route::get('packages', function () {
            return view('settings.packages');
        })->name('packages.settings');
        Route::put('withdrawal/settings', [WithdrawalSettingsController::class, 'update'])->name('withdrawal.settings.update');
    });

    // Advertisement routes
    Route::resource('advertisements', AdvertisementController::class);
    Route::get('advertisements/{advertisement}/analytics', [AdvertisementController::class, 'analytics'])->name('advertisements.analytics');
    Route::post('advertisements/{advertisement}/track', [AdvertisementController::class, 'track'])->name('advertisements.track');
    Route::get('advertisements/export/report', [AdvertisementController::class, 'export'])->name('advertisements.export');
    Route::post('advertisements/publish-selected', [AdvertisementController::class, 'publishSelected'])->name('advertisements.publish-selected');

    // Kids Events routes
    Route::resource('kids-events', KidsEventController::class);
    Route::post('kids-events/{kidsEvent}/toggle-featured', [KidsEventController::class, 'toggleFeatured'])->name('kids-events.toggle-featured');
    Route::post('kids-events/{kidsEvent}/update-status', [KidsEventController::class, 'updateStatus'])->name('kids-events.update-status');

    // Kids Fun Venues routes
    Route::resource('kids-fun-venues', KidsFunVenueController::class);

    // Parent Corner routes
    Route::resource('parent-corners', ParentCornerController::class);
    Route::post('parent-corners/{id}/registrations', [ParentCornerController::class, 'storeRegistration'])->name('parent-corner-registrations.store');
    Route::delete('parent-corner-registrations/{uuid}', [ParentCornerController::class, 'destroyRegistration'])->name('parent-corner-registrations.destroy')->where('uuid', '[a-f0-9\-]+');

    Route::resource('programs', ProgramController::class);

    // Support Child management (web)
    Route::resource('support-children', SupportChildController::class)->except(['show']);
    Route::get('support-children/{support_child}', [SupportChildController::class, 'show'])->name('support-children.show');

    // Kids Clinics — patient management (web)
    Route::resource('clinic-patients', ClinicPatientController::class);
    Route::post('clinic-patients/{clinic_patient}/appointments', [\App\Http\Controllers\ClinicAppointmentController::class, 'store'])
        ->name('clinic-patients.appointments.store');
    Route::post('clinic-appointments/{clinic_appointment}/mark-paid', [\App\Http\Controllers\ClinicAppointmentController::class, 'markPaid'])
        ->name('clinic-appointments.mark-paid');
    Route::post('clinic-appointments/{clinic_appointment}/waive', [\App\Http\Controllers\ClinicAppointmentController::class, 'waive'])
        ->name('clinic-appointments.waive');
    Route::post('clinic-patients/link-by-quisat-code', [\App\Http\Controllers\SchoolManagement\ParentGuardianController::class, 'linkByQuisatCode'])
        ->name('clinic-patients.link-by-quisat-code');

    Route::get('kids-church', [\App\Http\Controllers\KidsChurchController::class, 'index'])->name('kids-church.index');
    Route::prefix('pocket-pay')->name('pocket-pay.')->group(function () {
        Route::get('/', [\App\Http\Controllers\PocketPayController::class, 'overview'])->name('overview');
        Route::get('schools/{business}', [\App\Http\Controllers\PocketPayController::class, 'school'])->name('schools.show');
        Route::get('reports', [\App\Http\Controllers\PocketPayController::class, 'reports'])->name('reports');
        Route::get('reports/{format}', [\App\Http\Controllers\PocketPayController::class, 'downloadReport'])->name('reports.download')->where('format', 'pdf|excel');
        Route::get('settings', [\App\Http\Controllers\PocketPayController::class, 'editSettings'])->name('settings.edit');
        Route::put('settings', [\App\Http\Controllers\PocketPayController::class, 'updateSettings'])->name('settings.update');
        Route::post('withdrawals', [\App\Http\Controllers\PocketPayController::class, 'withdraw'])->name('withdrawals.store');
        Route::post('withdrawals/bank', [\App\Http\Controllers\PocketPayController::class, 'withdrawToBank'])->name('withdrawals.bank');
        Route::get('canteens', [\App\Http\Controllers\PocketPayController::class, 'canteens'])->name('canteens.index');
        Route::get('canteens/{canteen}', [\App\Http\Controllers\PocketPayController::class, 'showCanteen'])->name('canteens.show');
        Route::get('float-topups/{topup}/proof', [\App\Http\Controllers\PocketPayController::class, 'floatTopupProof'])->name('float-topups.proof');
        Route::get('canteens/{canteen}/reports/{type}', [\App\Http\Controllers\PocketPayController::class, 'canteenReport'])->name('canteens.report');
        Route::get('cards', [\App\Http\Controllers\PocketPayController::class, 'cards'])->name('cards.index');
        Route::get('cards/{card}', [\App\Http\Controllers\PocketPayController::class, 'showCard'])->name('cards.show');
        Route::get('cards/{card}/statement', [\App\Http\Controllers\PocketPayController::class, 'cardStatement'])->name('cards.statement');
        Route::get('cards/{card}/qr', [\App\Http\Controllers\PocketPayController::class, 'cardQr'])->name('cards.qr');
        Route::get('card-numbers', [\App\Http\Controllers\PocketPayController::class, 'cardNumbers'])->name('card-numbers.index');
        Route::get('reversals', [\App\Http\Controllers\PocketPayController::class, 'reversals'])->name('reversals.index');
    });

    // Admin Management Routes
    Route::prefix('admin')->name('admin.')->middleware('super.admin')->group(function () {
        Route::get('/dashboard', [AdminManagementController::class, 'index'])->name('dashboard');
        Route::get('/create-admin', [AdminManagementController::class, 'createAdmin'])->name('create-admin');
        Route::post('/create-admin', [AdminManagementController::class, 'storeAdmin'])->name('store-admin');
        Route::get('/create-staff', [AdminManagementController::class, 'createStaff'])->name('create-staff');
        Route::post('/create-staff', [AdminManagementController::class, 'storeStaff'])->name('store-staff');
        Route::get('/edit-user/{user}', [AdminManagementController::class, 'editUser'])->name('edit-user');
        Route::put('/update-user/{user}', [AdminManagementController::class, 'updateUser'])->name('update-user');
        Route::delete('/delete-user/{user}', [AdminManagementController::class, 'destroyUser'])->name('delete-user');
        Route::post('/reset-password/{user}', [AdminManagementController::class, 'resetPassword'])->name('reset-password');
        Route::post('/toggle-status/{user}', [AdminManagementController::class, 'toggleStatus'])->name('toggle-status');
        Route::get('/users-by-business', [AdminManagementController::class, 'getUsersByBusiness'])->name('users-by-business');
        Route::get('/users-by-role', [AdminManagementController::class, 'getUsersByRole'])->name('users-by-role');
    });
    Route::post('/programs/{program}/events', [ProgramController::class, 'storeEvent'])->name('programs.events.store')->where('program', '[a-f0-9\-]+');
    Route::get('/programs/events/{eventUuid}', [ProgramController::class, 'showEvent'])->name('programs.events.show')->where('eventUuid', '[a-f0-9\-]+');
    Route::delete('/programs/events/{eventUuid}', [ProgramController::class, 'destroyEvent'])->name('programs.events.destroy')->where('eventUuid', '[a-f0-9\-]+');
    Route::post('/events/{event}/attendees', [ProgramController::class, 'storeAttendee'])->name('events.attendees.store')->where('event', '[a-f0-9\-]+');
    Route::delete('/attendees/{attendee}', [ProgramController::class, 'destroyAttendee'])->name('attendees.destroy')->where('attendee', '[a-f0-9\-]+');
    Route::post('/attendees/{attendee}/payments', [ProgramController::class, 'storePayment'])->name('attendees.payments.store')->where('attendee', '[a-f0-9\-]+');
    Route::get('/attendees/{attendee}/payments', [ProgramController::class, 'getAttendeePayments'])->name('attendees.payments.index')->where('attendee', '[a-f0-9\-]+');

    // Payment management routes
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/pending', [PaymentController::class, 'pending'])->name('payments.pending');
    Route::get('/payments/reports', [PaymentController::class, 'reports'])->name('payments.reports');

    Route::put('/users/{user}', [UserController::class, 'update']);
    // routes/web.php
    Route::get('/users/{user:uuid}', [UserController::class, 'show']);

    // Calendar & Events Routes
    Route::resource('calendar-events', CalendarEventController::class);
    Route::get('/calendar', [CalendarEventController::class, 'calendar'])->name('calendar-events.calendar');
    Route::get('/calendar-events/api/events', [CalendarEventController::class, 'apiEvents'])->name('calendar-events.api');
    Route::get('/calendar-events/upcoming', [CalendarEventController::class, 'upcoming'])->name('calendar-events.upcoming');

    // Term Management Routes
    Route::resource('terms', TermController::class);
    Route::get('/terms/current', [TermController::class, 'current'])->name('terms.current');
    Route::post('/terms/{term}/activate', [TermController::class, 'activate'])->name('terms.activate');
    Route::post('/terms/{term}/complete', [TermController::class, 'complete'])->name('terms.complete');
    Route::get('/terms/{term}/statistics', [TermController::class, 'statistics'])->name('terms.statistics');

    // School Management Routes
    Route::prefix('school-management')->name('school-management.')->group(function () {
        $kidsChurchHubOrView = function (string $tab, string $view) {
            return function () use ($tab, $view) {
                $business = auth()->user()?->business;
                if ($business?->usesKidsChurchHub()) {
                    return redirect()->route('kids-church.index', ['tab' => $tab]);
                }

                return view($view);
            };
        };

        Route::get('/students', $kidsChurchHubOrView('children', 'school-management.students'))->name('students');

        Route::get('/students/create', [StudentController::class, 'create'])->name('students.create');
        Route::post('/students', [StudentController::class, 'store'])->name('students.store');
        Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
        Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
        Route::get('/students/bulk-upload', [StudentController::class, 'bulkUploadPage'])->name('students.bulk-upload-page');
        Route::get('/students/download-template', [StudentController::class, 'downloadTemplate'])->name('students.download-template');
        Route::post('/students/bulk-upload', [StudentController::class, 'bulkUpload'])->name('students.bulk-upload');

        Route::get('/attendance', $kidsChurchHubOrView('check-in', 'school-management.attendance'))->name('attendance');
        Route::get('/staff-attendance', function () {
            return view('school-management.staff-attendance');
        })->name('staff-attendance');
        Route::get('/small-groups', function () {
            return view('school-management.small-groups');
        })->name('small-groups');

        Route::get('/calendar-events', $kidsChurchHubOrView('events', 'school-management.calendar-events'))->name('calendar-events');

        Route::get('/classrooms', $kidsChurchHubOrView('groups', 'school-management.classrooms'))->name('classrooms');

        Route::get('/subjects', function () {
            return view('school-management.subjects');
        })->name('subjects');

        Route::get('/grades', function () {
            return view('school-management.grades');
        })->name('grades');

        Route::get('/exams', function () {
            return view('school-management.exams');
        })->name('exams');

        Route::get('/fees', function () {
            $business = auth()->user()?->business;
            if (
                $business
                && $business->hasFeatureByName('Kids Clinics')
                && ! $business->hasFeatureByName('Student Management')
            ) {
                return redirect()->route('clinic-patients.index', ['tab' => 'fees']);
            }

            if ($business && $business->usesKidsChurchHub()) {
                return redirect()->route('kids-church.index', ['tab' => 'fees']);
            }

            return view('school-management.fees');
        })->name('fees');
        Route::get('/fees/report.csv', [\App\Http\Controllers\FeeReportController::class, 'csv'])->name('fees.report.csv');
        Route::get('/fees/report.pdf', [\App\Http\Controllers\FeeReportController::class, 'pdf'])->name('fees.report.pdf');

        Route::get('/timetable', function () {
            return view('school-management.timetable');
        })->name('timetable');

        Route::get('/parents', $kidsChurchHubOrView('parents', 'school-management.parents'))->name('parents');

        Route::get('/parents/create', [ParentGuardianController::class, 'create'])->name('parents.create');
        Route::post('/parents', [ParentGuardianController::class, 'store'])->name('parents.store');
        Route::get('/parents/{parent}/edit', [ParentGuardianController::class, 'edit'])->name('parents.edit');
        Route::put('/parents/{parent}', [ParentGuardianController::class, 'update'])->name('parents.update');
        Route::get('/parents/bulk-upload', [ParentGuardianController::class, 'bulkUploadPage'])->name('parents.bulk-upload-page');
        Route::get('/parents/download-template', [ParentGuardianController::class, 'downloadTemplate'])->name('parents.download-template');
        Route::post('/parents/bulk-upload', [ParentGuardianController::class, 'bulkUpload'])->name('parents.bulk-upload');
        Route::post('/parents/link-by-quisat-code', [ParentGuardianController::class, 'linkByQuisatCode'])->name('parents.link-by-quisat-code');

        Route::get('/terms', function () {
            return view('school-management.terms');
        })->name('terms');

        Route::get('/moments', $kidsChurchHubOrView('moments', 'school-management.moments'))->name('moments');

        Route::get('/prayer-requests', $kidsChurchHubOrView('prayer', 'school-management.prayer-requests'))->name('prayer-requests');

        Route::get('/feedback', $kidsChurchHubOrView('feedback', 'school-management.church-feedback'))->name('church-feedback');

        Route::get('/memory-wall', $kidsChurchHubOrView('memory-wall', 'school-management.memory-wall'))->name('memory-wall');
    });

    Route::get('/test-mail-view', function () {
        return view('mail.bot'); //
    });

    // Chat & Communications Routes
    Route::prefix('chat')->name('chat.')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('/broadcasts', [ChatController::class, 'broadcasts'])->name('broadcasts');
        Route::delete('/broadcasts/{broadcast}', [ChatController::class, 'destroyBroadcast'])->name('broadcasts.destroy');
        Route::get('/conversations', [ChatController::class, 'conversations'])->name('conversations');
        Route::get('/conversations/{conversation}', [ChatController::class, 'show'])->name('show');
        Route::post('/conversations', [ChatController::class, 'store'])->name('store');
        Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage'])->name('send-message');
        Route::get('/conversations/{conversation}/messages', [ChatController::class, 'getMessages'])->name('messages');
        Route::post('/conversations/{conversation}/mark-read', [ChatController::class, 'markAsRead'])->name('mark-read');
        Route::get('/contacts', [ChatController::class, 'getContacts'])->name('contacts');
        Route::post('/broadcast', [ChatController::class, 'sendBroadcast'])->name('broadcast');
        Route::post('/meetings', [ChatController::class, 'createMeeting'])->name('create-meeting');
    });

    // Kids Mart Products Routes
    Route::get('products/bulk-upload', [ProductController::class, 'bulkUploadPage'])->name('products.bulk-upload-page');
    Route::get('products/bulk-upload/template', [ProductController::class, 'downloadBulkTemplate'])->name('products.bulk-upload-template');
    Route::post('products/bulk-upload', [ProductController::class, 'bulkUpload'])->name('products.bulk-upload');
    Route::get('products/catalog', [\App\Http\Controllers\ProductCatalogController::class, 'index'])->name('products.catalog.index');
    Route::get('products/catalog/export', [\App\Http\Controllers\ProductCatalogController::class, 'export'])->name('products.catalog.export');
    Route::delete('products/{product}/images/{image}', [ProductController::class, 'destroyImage'])->name('products.images.destroy');
    Route::resource('products', ProductController::class);
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('reviews', [\App\Http\Controllers\ReviewController::class, 'index'])->name('reviews.index');
});
