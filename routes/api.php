<?php

use App\Http\Controllers\API\AcademicCalendarController;
use App\Http\Controllers\API\AnnouncementController;
use App\Http\Controllers\API\AppVersionController;
use App\Http\Controllers\API\AssignmentSubmissionController;
use App\Http\Controllers\API\AttendanceController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\BusinessReviewController;
use App\Http\Controllers\API\CalendarEventRegistrationController;
use App\Http\Controllers\API\ChurchFeedbackController;
use App\Http\Controllers\API\ChurchVisitorController;
use App\Http\Controllers\API\WalkInVisitorController;
use App\Http\Controllers\API\ClassAssignmentController;
use App\Http\Controllers\API\ClinicController;
use App\Http\Controllers\API\ConversationController;
use App\Http\Controllers\API\DocumentController;
use App\Http\Controllers\API\KidsIncidentController;
use App\Http\Controllers\API\KidsLessonController;
use App\Http\Controllers\API\LoginAdvertController;
use App\Http\Controllers\API\KidsProgramController;
use App\Http\Controllers\API\MarzPayPaymentController;
use App\Http\Controllers\API\MarzPayWebhookController;
use App\Http\Controllers\API\OrderController;
use App\Http\Controllers\API\ParentDashboardController;
use App\Http\Controllers\API\ParentFeeController;
use App\Http\Controllers\API\ParentGuardianController;
use App\Http\Controllers\API\ParentUniversalAccountController;
use App\Http\Controllers\API\ProductController;
use App\Http\Controllers\API\ProductReviewController;
use App\Http\Controllers\API\ProgramRegistrationController;
use App\Http\Controllers\API\PrayerRequestController;
use App\Http\Controllers\API\MemoryWallController;
use App\Http\Controllers\API\QuisatAlbumController;
use App\Http\Controllers\API\PublicAdvertisementsController;
use App\Http\Controllers\API\PublicCountryController;
use App\Http\Controllers\API\PublicKidsEventsController;
use App\Http\Controllers\API\PublicKidsFunVenuesController;
use App\Http\Controllers\API\PublicParentCornersController;
use App\Http\Controllers\API\PublicProgramsController;
use App\Http\Controllers\API\PublicStatsController;
use App\Http\Controllers\API\SmallGroupController;
use App\Http\Controllers\API\StaffAttendanceController;
use App\Http\Controllers\API\StaffDashboardController;
use App\Http\Controllers\API\StudentAcademicEntryController;
use App\Http\Controllers\API\StudentCharacterController;
use App\Http\Controllers\API\StudentController;
use App\Http\Controllers\API\StudentDocumentController;
use App\Http\Controllers\API\StudentProgressController;
use App\Http\Controllers\API\SupportChildController;
use App\Http\Controllers\API\TimetableController;
use App\Http\Controllers\API\PocketPay\AttendantAuthController;
use App\Http\Controllers\API\PocketPay\AttendantController;
use App\Http\Controllers\API\PocketPay\ParentPocketPayController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

// API Routes
Route::prefix('v1')->middleware(['community.package', 'attendant.isolate'])->group(function () {

    // Public Routes (No Authentication Required)
    // Exclude Sanctum middleware to allow public access
    Route::withoutMiddleware([
        \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
    ])->group(function () {
        // Test route
        Route::get('test', function () {
            return response()->json([
                'success' => true,
                'message' => 'Test route works!',
                'timestamp' => now()->toIso8601String(),
            ]);
        });

        // Diagnostic route
        Route::get('diagnostic', function () {
            try {
                $checks = [
                    'php_version' => PHP_VERSION,
                    'laravel_version' => app()->version(),
                    'database_connected' => false,
                    'advertisements_table_exists' => false,
                    'kids_events_table_exists' => false,
                    'programs_table_exists' => false,
                ];

                try {
                    DB::connection()->getPdo();
                    $checks['database_connected'] = true;
                } catch (\Exception $e) {
                    $checks['database_error'] = $e->getMessage();
                }

                try {
                    $checks['advertisements_table_exists'] = Schema::hasTable('advertisements');
                    $checks['kids_events_table_exists'] = Schema::hasTable('kids_events');
                    $checks['programs_table_exists'] = Schema::hasTable('programs');

                    // Check product tables structure
                    if (Schema::hasTable('products')) {
                        $checks['products_columns'] = Schema::getColumnListing('products');
                    }
                    if (Schema::hasTable('product_images')) {
                        $checks['product_images_columns'] = Schema::getColumnListing('product_images');
                        // Get a sample product image
                        $sampleImage = DB::table('product_images')->first();
                        if ($sampleImage) {
                            $checks['sample_product_image'] = $sampleImage;
                        }
                    }
                } catch (\Exception $e) {
                    $checks['schema_error'] = $e->getMessage();
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Diagnostic information',
                    'data' => $checks,
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error running diagnostic',
                    'error' => $e->getMessage(),
                ], 500);
            }
        });

        Route::get('countries', [PublicCountryController::class, 'index']);

        // Mobile force-update policy (public so outdated builds are blocked before login)
        Route::get('app/version', [AppVersionController::class, 'show']);

        // Kids Events
        Route::get('kids-events', [PublicKidsEventsController::class, 'index']);
        Route::get('kids-events/{id}', [PublicKidsEventsController::class, 'show']);

        // Kids Event Registration (public - supports guest registration)
        Route::post('kids-events/{eventId}/register', [\App\Http\Controllers\API\KidsEventRegistrationController::class, 'store']);

        // Parent Corner Events
        Route::get('parent-corners', [PublicParentCornersController::class, 'index']);
        Route::get('parent-corners/{id}', [PublicParentCornersController::class, 'show']);

        // Parent Corner Registration (public - supports guest registration)
        Route::post('parent-corners/{eventId}/register', [\App\Http\Controllers\API\ParentCornerRegistrationController::class, 'store']);

        
        // Kids Fun Venues
        Route::get('kids-fun-venues', [PublicKidsFunVenuesController::class, 'index']);
        Route::get('kids-fun-venues/{id}', [PublicKidsFunVenuesController::class, 'show']);
        

        // Business Advertisements
        Route::get('advertisements', [PublicAdvertisementsController::class, 'index']);
        Route::get('advertisements/{id}', [PublicAdvertisementsController::class, 'show']);

        // Christian Kids Hub Programs (public)
        Route::get('programmes', [PublicProgramsController::class, 'index']);
        Route::get('programmes/events/{id}', [PublicProgramsController::class, 'showEvent']);
        Route::get('programmes/{id}', [PublicProgramsController::class, 'show']);

        // Platform stats (businesses, schools, parents)
        Route::get('stats', [PublicStatsController::class, 'index']);

        // Program Event Registration (requires auth)
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('programmes/events/{eventId}/register', [ProgramRegistrationController::class, 'store']);
            Route::get('programmes/events/{eventId}/registrations', [ProgramRegistrationController::class, 'index']);
            Route::get('my-programmes', [ProgramRegistrationController::class, 'myPrograms']);

            // Kids Event Registrations (authenticated)
            Route::get('kids-events/{eventId}/registrations', [\App\Http\Controllers\API\KidsEventRegistrationController::class, 'index']);
            Route::get('my-kids-event-registrations', [\App\Http\Controllers\API\KidsEventRegistrationController::class, 'myRegistrations']);

            // Parent Corner Registrations (authenticated)
            Route::get('parent-corners/{eventId}/registrations', [\App\Http\Controllers\API\ParentCornerRegistrationController::class, 'index']);
            Route::get('my-parent-corner-registrations', [\App\Http\Controllers\API\ParentCornerRegistrationController::class, 'myRegistrations']);
        });

        // KidsMart Products (public)
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{id}', [ProductController::class, 'show']);
        Route::get('products/{id}/reviews', [ProductReviewController::class, 'index']);
        Route::get('businesses/{id}/reviews', [BusinessReviewController::class, 'index']);

        // KidsMart Orders - Allow guest ordering (public)
        Route::post('orders', [OrderController::class, 'store']);

        // MarzPay payments (public)
        Route::post('payments/marzpay/collect', [MarzPayPaymentController::class, 'collect']);
        Route::get('payments/marzpay/{reference}/status', [MarzPayPaymentController::class, 'status']);
        Route::match(['get', 'post'], 'webhooks/marzpay', [MarzPayWebhookController::class, 'handle']);

        // Support Child (public list & detail + enquiries)
        Route::get('support-children', [SupportChildController::class, 'index']);
        Route::get('support-children/{id}', [SupportChildController::class, 'show']);
        Route::post('support-children/{id}/enquiries', [SupportChildController::class, 'enquire']);

        Route::get('clinics', [ClinicController::class, 'index']);
        Route::get('clinics/{id}', [ClinicController::class, 'show']);
    });

    // Authentication Routes (Public)
    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
        Route::post('parent-register', [AuthController::class, 'parentRegister']);
        Route::post('parent-login', [AuthController::class, 'parentLogin']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);
        Route::post('parent-forgot-password', [AuthController::class, 'parentForgotPassword']);
        Route::post('parent-reset-password', [AuthController::class, 'parentResetPassword']);
        Route::post('check-parent-email', [AuthController::class, 'checkParentEmail']); // Debug endpoint
    });

    // Protected Routes (Require Authentication)
    Route::middleware('auth:sanctum')->group(function () {

        // Authentication Routes (Protected)
        Route::prefix('auth')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('profile', [AuthController::class, 'profile']);
            Route::put('profile', [AuthController::class, 'updateProfile']);
            Route::post('change-password', [AuthController::class, 'changePassword']);
            Route::post('delete-account', [AuthController::class, 'deleteAccount']);
            Route::post('refresh', [AuthController::class, 'refresh']);
        });

        // Parent universal account (outside business.scope — guests have no business yet)
        Route::prefix('parent')->group(function () {
            Route::get('me', [ParentUniversalAccountController::class, 'me']);
            Route::get('services', [ParentUniversalAccountController::class, 'services']);
            Route::put('services', [ParentUniversalAccountController::class, 'updateServices']);
            Route::get('universal-code', [ParentUniversalAccountController::class, 'universalCode']);
            Route::post('universal-code/regenerate', [ParentUniversalAccountController::class, 'regenerate']);
            Route::put('children/school-attended', [ParentUniversalAccountController::class, 'updateSchoolAttended']);
            Route::get('businesses', [ParentUniversalAccountController::class, 'businesses']);
            Route::post('join-business', [ParentUniversalAccountController::class, 'joinBusiness']);
        });

        // Staff: accept parent universal code (business scoping enforced in controller)
        Route::post(
            'businesses/{business}/parents/accept-universal-code',
            [ParentUniversalAccountController::class, 'acceptUniversalCode']
        );

        // Marketplace orders — auth only; OrderController enforces per-order access
        Route::prefix('orders')->group(function () {
            Route::get('/', [OrderController::class, 'index']);
            Route::get('{order}', [OrderController::class, 'show']);
            Route::patch('{order}/status', [OrderController::class, 'updateStatus']);
            Route::post('{order}/confirm-received', [OrderController::class, 'confirmReceived']);
        });

        Route::post('products/{id}/reviews', [ProductReviewController::class, 'store']);
        Route::post('businesses/{id}/reviews', [BusinessReviewController::class, 'store']);

        // Push notifications & device registration
        Route::get('login-advert', [LoginAdvertController::class, 'next']);

        Route::post('device-tokens', [\App\Http\Controllers\API\DeviceTokenController::class, 'store']);
        Route::delete('device-tokens', [\App\Http\Controllers\API\DeviceTokenController::class, 'destroy']);
        Route::get('notifications', [\App\Http\Controllers\API\UserNotificationController::class, 'index']);
        Route::post('notifications/read-all', [\App\Http\Controllers\API\UserNotificationController::class, 'markAllRead']);
        Route::delete('notifications', [\App\Http\Controllers\API\UserNotificationController::class, 'destroyAll']);
        Route::post('notifications/{uuid}/read', [\App\Http\Controllers\API\UserNotificationController::class, 'markRead']);
        Route::delete('notifications/{uuid}', [\App\Http\Controllers\API\UserNotificationController::class, 'destroy']);

        // Business-scoped Routes (Require Authentication + Business Association)
        Route::middleware('business.scope')->group(function () {
            Route::prefix('students')->group(function () {
                Route::get('classes', [StudentController::class, 'classes']);
                Route::get('/', [StudentController::class, 'index']);
                Route::get('{student}', [StudentController::class, 'show']);
                Route::get('{student}/progress', [StudentProgressController::class, 'show']);
                Route::get('{student}/character-reports', [StudentCharacterController::class, 'index']);
                Route::post('{student}/character-reports', [StudentCharacterController::class, 'store']);
                Route::delete('{student}/character-reports/{report}', [StudentCharacterController::class, 'destroy']);
                Route::get('{student}/attendance/history', [AttendanceController::class, 'studentHistory']);
                Route::get('{student}/attendance', [AttendanceController::class, 'studentAttendanceHistory']);
                Route::post('{student}/attendance', [AttendanceController::class, 'recordForStudent']);
                Route::get('{student}/academic-entries', [StudentAcademicEntryController::class, 'index']);
                Route::post('{student}/academic-entries', [StudentAcademicEntryController::class, 'store']);
                Route::get('{student}/documents', [StudentDocumentController::class, 'index']);
                Route::post('{student}/documents', [StudentDocumentController::class, 'store']);
                Route::delete('{student}/documents/{document}', [StudentDocumentController::class, 'destroy']);
            });

            Route::get('subjects', function (Request $request) {
                $businessId = $request->get('business_id');
                $query = \App\Models\Subject::where('business_id', $businessId);

                // For forms like assignment creation, callers can request all subjects.
                if ($request->boolean('only_active', true)) {
                    $query->where(function ($q) {
                        $q->whereNull('status')->orWhere('status', 'active');
                    });
                }

                $subjects = $query
                    ->orderBy('name')
                    ->get(['id', 'name', 'code']);

                return response()->json([
                    'success' => true,
                    'message' => 'Subjects retrieved successfully.',
                    'data' => ['subjects' => $subjects],
                ]);
            });

            Route::prefix('calendar')->group(function () {
                Route::get('events', [AcademicCalendarController::class, 'index']);
                Route::get('events/{event}', [AcademicCalendarController::class, 'show']);
                Route::post('events/{eventId}/register', [CalendarEventRegistrationController::class, 'store']);
            });

            Route::prefix('timetable')->group(function () {
                Route::get('/', [TimetableController::class, 'index']);
                Route::get('/today', [TimetableController::class, 'today']);
            });

            Route::prefix('parents')->group(function () {
                Route::get('/', [ParentGuardianController::class, 'index']);
                Route::get('{parent}', [ParentGuardianController::class, 'show']);
            });

            Route::prefix('programs')->group(function () {
                Route::get('/', [KidsProgramController::class, 'index']);
                Route::get('{program}', [KidsProgramController::class, 'show']);
            });

            Route::prefix('announcements')->group(function () {
                Route::get('/', [AnnouncementController::class, 'index']);
                Route::post('/', [AnnouncementController::class, 'store']);
                Route::get('{announcement}', [AnnouncementController::class, 'show']);
                Route::delete('{announcement}', [AnnouncementController::class, 'destroy']);
            });

            Route::prefix('assignments')->group(function () {
                Route::get('/', [ClassAssignmentController::class, 'index']);
                Route::get('hidden-for-parent', [ClassAssignmentController::class, 'hiddenForParent']);
                Route::post('/', [ClassAssignmentController::class, 'store']);
                Route::get('{assignment}', [ClassAssignmentController::class, 'show']);
                Route::delete('{assignment}', [ClassAssignmentController::class, 'destroy']);
                Route::post('{assignment}/restore-for-parent', [ClassAssignmentController::class, 'restoreForParent']);
                Route::get('{assignment}/submissions', [AssignmentSubmissionController::class, 'show']);
                Route::post('{assignment}/submissions', [AssignmentSubmissionController::class, 'store']);
                Route::get('{assignment}/submissions/{submission}', [AssignmentSubmissionController::class, 'show']);
            });

            Route::get('conversations/staff-for-messaging', [ConversationController::class, 'staffForMessaging']);
            Route::prefix('conversations')->group(function () {
                Route::get('/', [ConversationController::class, 'index']);
                Route::post('/', [ConversationController::class, 'store']);
                Route::get('{conversation}', [ConversationController::class, 'show']);
                Route::patch('{conversation}', [ConversationController::class, 'update']);
                Route::post('{conversation}/members', [ConversationController::class, 'addMembers']);
                Route::delete('{conversation}/members/{member}', [ConversationController::class, 'removeMember']);
                Route::post('{conversation}/leave', [ConversationController::class, 'leave']);
                Route::post('{conversation}/mute', [ConversationController::class, 'mute']);
                Route::get('{conversation}/messages', [ConversationController::class, 'messages']);
                Route::post('{conversation}/messages', [ConversationController::class, 'storeMessage']);
                Route::patch('{conversation}/messages/{message}', [ConversationController::class, 'updateMessage']);
                Route::post('{conversation}/messages/{message}/react', [ConversationController::class, 'react']);
                Route::post('{conversation}/messages/{message}/pin', [ConversationController::class, 'pin']);
                Route::post('{conversation}/read', [ConversationController::class, 'markAsRead']);
                Route::post('{conversation}/clear', [ConversationController::class, 'clear']);
                Route::delete('{conversation}/messages/{message}', [ConversationController::class, 'destroyMessage']);
            });

            Route::get('staff/dashboard', [StaffDashboardController::class, 'index']);
            Route::get('parent/dashboard', [ParentDashboardController::class, 'index']);
            Route::get('parent/fees', [ParentFeeController::class, 'index']);
            Route::post('parent/fees/{fee}/pay', [ParentFeeController::class, 'pay']);

            Route::prefix('parent/clinics')->group(function () {
                Route::get('child-access-codes', [ClinicController::class, 'childAccessCodes']);
                Route::get('my-links', [ClinicController::class, 'myLinks']);
                Route::get('{id}/overview', [ClinicController::class, 'overview']);
                Route::get('{id}/patients/{clinic_patient}', [ClinicController::class, 'patientProfile']);
                Route::post('{id}/patients/{clinic_patient}/appointments', [ClinicController::class, 'bookPatientAppointment']);
                Route::delete('{id}/patients/{clinic_patient}/documents/{document}', [ClinicController::class, 'deletePatientDocument']);
                Route::post('{id}/attach', [ClinicController::class, 'attach']);
            });
            Route::get('attendance/history', [AttendanceController::class, 'studentHistory']);
            Route::get('attendance/services', [AttendanceController::class, 'services']);
            Route::get('attendance/teacher-classes', [AttendanceController::class, 'teacherClasses']);
            Route::get('attendance/class-children', [AttendanceController::class, 'classChildren']);
            Route::get('attendance/by-pickup-code', [AttendanceController::class, 'childrenByPickupCode']);
            Route::get('attendance/family', [AttendanceController::class, 'family']);
            Route::post('attendance/check-in', [AttendanceController::class, 'checkIn']);
            Route::post('attendance/check-out', [AttendanceController::class, 'checkOut']);
            Route::post('attendance/ensure-pickup-codes', [AttendanceController::class, 'ensurePickupCodes']);
            Route::get('attendance/pickup-codes', [AttendanceController::class, 'pickupCodes']);

            Route::get('church-visitors', [ChurchVisitorController::class, 'index']);
            Route::post('church-visitors', [ChurchVisitorController::class, 'store']);
            Route::delete('church-visitors/{churchVisitor}', [ChurchVisitorController::class, 'destroy']);
            Route::post('church-visitors/registrations/{registration}/cancel', [ChurchVisitorController::class, 'cancel']);
            Route::post('church-visitors/registrations/{registration}/arrive', [ChurchVisitorController::class, 'arrive']);
            Route::post('church-visitors/registrations/{registration}/checkout', [ChurchVisitorController::class, 'checkout']);

            Route::get('walk-in-visitors', [WalkInVisitorController::class, 'index']);
            Route::get('walk-in-visitors/lookup', [WalkInVisitorController::class, 'lookup']);
            Route::post('walk-in-visitors', [WalkInVisitorController::class, 'store']);
            Route::post('walk-in-visitors/checkout', [WalkInVisitorController::class, 'checkout']);
            Route::get('walk-in-visitors/{visit}', [WalkInVisitorController::class, 'show']);

            Route::get('staff-attendance/today', [StaffAttendanceController::class, 'today']);
            Route::get('staff-attendance/history', [StaffAttendanceController::class, 'history']);
            Route::get('staff-attendance/colleagues', [StaffAttendanceController::class, 'colleagues']);
            Route::post('staff-attendance/check-in', [StaffAttendanceController::class, 'checkIn']);
            Route::post('staff-attendance/check-out', [StaffAttendanceController::class, 'checkOut']);

            Route::get('small-groups/leader', [SmallGroupController::class, 'leaderBoard']);
            Route::post('small-groups/leader/meetings', [SmallGroupController::class, 'storeLeaderMeeting']);
            Route::post('small-groups/leader/attendance', [SmallGroupController::class, 'storeLeaderAttendance']);
            Route::post('small-groups/leader/visitors', [SmallGroupController::class, 'storeLeaderVisitor']);
            Route::get('small-groups/mine', [SmallGroupController::class, 'mine']);
            Route::get('small-groups/meetings', [SmallGroupController::class, 'meetings']);
            Route::get('small-groups/attendance', [SmallGroupController::class, 'history']);
            Route::post('small-groups/attendance', [SmallGroupController::class, 'storeAttendance']);
            Route::get('small-groups', [SmallGroupController::class, 'index']);
            Route::get('small-groups/{smallGroup}', [SmallGroupController::class, 'show']);
            Route::post('small-groups/{smallGroup}/enrol', [SmallGroupController::class, 'enrol']);

            Route::prefix('moments')->group(function () {
                Route::get('/', [QuisatAlbumController::class, 'index']);
                Route::post('/', [QuisatAlbumController::class, 'store']);
                Route::get('{album}', [QuisatAlbumController::class, 'show']);
                Route::post('{album}/media', [QuisatAlbumController::class, 'addMedia']);
                Route::delete('{album}/media/{media}', [QuisatAlbumController::class, 'destroyMedia']);
                Route::post('{album}/like', [QuisatAlbumController::class, 'like']);
                Route::delete('{album}/like', [QuisatAlbumController::class, 'unlike']);
                Route::post('{album}/comments', [QuisatAlbumController::class, 'comment']);
            });

            Route::prefix('prayer-requests')->group(function () {
                Route::get('/', [PrayerRequestController::class, 'index']);
                Route::post('/', [PrayerRequestController::class, 'store']);
                Route::patch('{prayerRequest}', [PrayerRequestController::class, 'update']);
            });

            Route::prefix('church-feedback')->group(function () {
                Route::get('/', [ChurchFeedbackController::class, 'index']);
                Route::post('/', [ChurchFeedbackController::class, 'store']);
                Route::patch('{churchFeedback}', [ChurchFeedbackController::class, 'update']);
            });

            Route::prefix('memory-wall')->group(function () {
                Route::get('/', [MemoryWallController::class, 'index']);
                Route::post('/', [MemoryWallController::class, 'store']);
            });
            Route::prefix('kids-lessons')->group(function () {
                Route::get('/', [KidsLessonController::class, 'index']);
                Route::post('/', [KidsLessonController::class, 'store']);
            });
            Route::prefix('kids-incidents')->group(function () {
                Route::get('/', [KidsIncidentController::class, 'index']);
                Route::post('/', [KidsIncidentController::class, 'store']);
            });
            Route::get('documents', [DocumentController::class, 'index']);
            Route::post('documents', [DocumentController::class, 'store']);
            Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
        });

        // Quisat Pocket Pay: parent card controls
        Route::prefix('parent/pocket-pay')->group(function () {
            Route::get('cards', [ParentPocketPayController::class, 'index']);
            Route::get('cards/{card}', [ParentPocketPayController::class, 'show']);
            Route::post('cards/{card}/activate', [ParentPocketPayController::class, 'activate']);
            Route::post('cards/{card}/reset-pin', [ParentPocketPayController::class, 'resetPin']);
            Route::put('cards/{card}/limit', [ParentPocketPayController::class, 'updateLimit']);
            Route::get('cards/{card}/statement', [ParentPocketPayController::class, 'statement']);
            Route::post('cards/{card}/topups', [ParentPocketPayController::class, 'topup']);
            Route::get('topups/{topup}', [ParentPocketPayController::class, 'topupStatus']);
        });
    });

    // Quisat Attendant app (canteen attendants)
    Route::prefix('attendant')->group(function () {
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('auth/request-otp', [AttendantAuthController::class, 'requestOtp']);
            Route::post('auth/verify-otp', [AttendantAuthController::class, 'verifyOtp']);
            Route::post('auth/login', [AttendantAuthController::class, 'login']);
        });

        Route::middleware(['auth:sanctum', 'pocketpay.attendant'])->group(function () {
            Route::get('me', [AttendantAuthController::class, 'me']);
            Route::post('auth/change-pin', [AttendantAuthController::class, 'changePin']);
            Route::post('auth/logout', [AttendantAuthController::class, 'logout']);

            Route::get('dashboard', [AttendantController::class, 'dashboard']);
            Route::get('cards/{cardNumber}', [AttendantController::class, 'showCard']);
            Route::post('cards/{cardNumber}/activate', [AttendantController::class, 'activateCard']);
            Route::post('cards/{cardNumber}/reset-pin', [AttendantController::class, 'resetCardPin']);
            Route::post('cards/{cardNumber}/topups', [AttendantController::class, 'topupCard']);
            Route::get('topups/{topup}', [AttendantController::class, 'topupStatus']);

            Route::get('sales', [AttendantController::class, 'sales']);
            Route::post('sales', [AttendantController::class, 'makeSale'])->middleware('throttle:30,1');
            Route::get('sales/{sale}', [AttendantController::class, 'showSale']);
            Route::post('sales/{sale}/reversal', [AttendantController::class, 'requestReversal']);
            Route::get('float/statement', [AttendantController::class, 'floatStatement']);
            Route::get('withdrawals', [AttendantController::class, 'withdrawals']);
            Route::post('withdrawals', [AttendantController::class, 'withdraw'])->middleware('throttle:10,1');
        });
    });

    // Payment Routes
    include_once __DIR__.'/custom/airtel_routes.php';
    include_once __DIR__.'/custom/mtn_routes.php';
});
