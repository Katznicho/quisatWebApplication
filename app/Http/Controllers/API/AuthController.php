<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetCodeMail;
use App\Models\Business;
use App\Models\Country;
use App\Models\ParentChild;
use App\Models\ParentGuardian;
use App\Models\User;
use App\Rules\AcceptsMail;
use App\Services\ParentUniversalCodeService;
use App\Services\TwoFactorGuard;
use App\Support\SafeHash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Support\OrganisationPackage;

class AuthController extends Controller
{
    /**
     * User Login
     * POST /api/v1/auth/login
     */
    public function login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required|string|min:6',
                'device_name' => 'nullable|string|max:255',
                'code' => 'nullable|string',
                'otp' => 'nullable|string',
                'recovery_code' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $credentials = $request->only('email', 'password');

            // Check the password without signing in, so the "new sign-in"
            // email only goes out once every check below has passed.
            if (! Auth::validate($credentials)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

            $user = Auth::getLastAttempted();

            // Check if user is active
            if ($user->status !== 'active') {
                return response()->json([
                    'success' => false,
                    'message' => 'Account is not active. Please contact support.',
                ], 403);
            }

            if ($user->mustVerifyEmailBeforeAccess()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please verify your email before continuing.',
                ], 403);
            }

            if ($user->mustUseTwoFactor() && ! $user->hasEnabledTwoFactorAuthentication()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Enable two-factor authentication in Settings before signing in as an administrator.',
                    'two_factor_setup_required' => true,
                ], 403);
            }

            if ($user->hasEnabledTwoFactorAuthentication()) {
                $valid = app(TwoFactorGuard::class)->validCode(
                    $user,
                    $request->input('code', $request->input('otp')),
                    $request->input('recovery_code')
                );

                if (! $valid) {
                    $sentCode = filled($request->input('code', $request->input('otp')))
                        || filled($request->input('recovery_code'));

                    return response()->json([
                        'success' => false,
                        'message' => $sentCode
                            ? 'That code is not right. Enter the current code from your authenticator app.'
                            : 'Enter the 6-digit code from your authenticator app.',
                        'two_factor' => true,
                    ], 403);
                }
            }

            Auth::login($user);

            // Create token
            $token = $user->createToken($request->device_name ?? 'mobile-app')->plainTextToken;

            // Load user relationships with business context
            $user->load(['business', 'role', 'branch']);

            // Ensure user has a business association
            if (! $user->business) {
                Auth::logout();

                return response()->json([
                    'success' => false,
                    'message' => 'User is not associated with any business. Please contact support.',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'status' => $user->status,
                        'business_id' => $user->business_id,
                        'profile_photo_url' => $user->profile_photo_url,
                        'business' => [
                            'id' => $user->business->id,
                            'uuid' => $user->business->uuid,
                            'name' => $user->business->name,
                            'email' => $user->business->email,
                            'phone' => $user->business->phone,
                            'address' => $user->business->address,
                            'city' => $user->business->city,
                            'country' => $user->business->country,
                            'country_id' => $user->business->country_id,
                            'logo' => $user->business->logo,
                            'type' => $user->business->type,
                            'mode' => $user->business->mode,
                            'enabled_features' => $user->business->enabled_feature_ids,
                            'enabled_feature_names' => $user->business->enabledFeatureNames(),
                            'is_school' => $user->business->isSchool(),
                            'is_church' => $user->business->isChurch(),
                            'is_clinic' => $user->business->isClinic(),
                            ...$user->business->packagePayload(),
                        ],
                        'role' => $user->role ? [
                            'id' => $user->role->id,
                            'name' => $user->role->name,
                            'permissions' => is_array($user->role->permissions) ? $user->role->permissions : json_decode($user->role->permissions, true),
                        ] : null,
                        'branch' => $user->branch ? [
                            'id' => $user->branch->id,
                            'name' => $user->branch->name,
                            'code' => $user->branch->code,
                        ] : null,
                        'user_type' => $this->getUserType($user),
                    ],
                    'token' => $token,
                    'token_type' => 'Bearer',
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Login API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred during login',
            ], 500);
        }
    }

    /**
     * User Logout
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request)
    {
        try {
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Logout successful',
            ], 200);

        } catch (\Exception $e) {
            Log::error('Logout API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred during logout',
            ], 500);
        }
    }

    /**
     * Get User Profile
     * GET /api/v1/auth/profile
     */
    public function profile(Request $request)
    {
        try {
            $user = $request->user();
            $user->load(['business', 'role', 'branch']);

            // Ensure user has a business association
            if (! $user->business) {
                return response()->json([
                    'success' => false,
                    'message' => 'User is not associated with any business. Please contact support.',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'status' => $user->status,
                        'business_id' => $user->business_id,
                        'profile_photo_url' => $user->profile_photo_url,
                        'business' => [
                            'id' => $user->business->id,
                            'uuid' => $user->business->uuid,
                            'name' => $user->business->name,
                            'email' => $user->business->email,
                            'phone' => $user->business->phone,
                            'address' => $user->business->address,
                            'city' => $user->business->city,
                            'country' => $user->business->country,
                            'country_id' => $user->business->country_id,
                            'logo' => $user->business->logo,
                            'type' => $user->business->type,
                            'mode' => $user->business->mode,
                            'enabled_features' => $user->business->enabled_feature_ids,
                            'enabled_feature_names' => $user->business->enabledFeatureNames(),
                            'is_school' => $user->business->isSchool(),
                            'is_church' => $user->business->isChurch(),
                            'is_clinic' => $user->business->isClinic(),
                            ...$user->business->packagePayload(),
                        ],
                        'role' => $user->role ? [
                            'id' => $user->role->id,
                            'name' => $user->role->name,
                            'permissions' => is_array($user->role->permissions) ? $user->role->permissions : json_decode($user->role->permissions, true),
                        ] : null,
                        'branch' => $user->branch ? [
                            'id' => $user->branch->id,
                            'name' => $user->branch->name,
                            'code' => $user->branch->code,
                        ] : null,
                        'user_type' => $this->getUserType($user),
                    ],
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Profile API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while fetching profile',
            ], 500);
        }
    }

    /**
     * Update User Profile
     * PUT /api/v1/auth/profile
     */
    public function updateProfile(Request $request)
    {
        try {
            $user = $request->user();

            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|required|string|max:255',
                'phone' => 'sometimes|required|string|max:20',
                'email' => 'sometimes|required|email|unique:users,email,'.$user->id,
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $user->update($request->only(['name', 'phone', 'email']));

            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'status' => $user->status,
                    ],
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Update Profile API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while updating profile',
            ], 500);
        }
    }

    /**
     * Delete the authenticated account (parent or staff).
     * POST /api/v1/auth/delete-account
     */
    public function deleteAccount(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'password' => 'required|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $account = $request->user();

            if (! $account || ! SafeHash::check($request->password, $account->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Password is incorrect',
                ], 400);
            }

            $account->tokens()->delete();

            if ($account instanceof ParentGuardian) {
                $account->update([
                    'email' => 'deleted_'.$account->id.'_'.time().'@deleted.quisat.local',
                    'phone' => null,
                    'password' => Hash::make(Str::random(40)),
                    'status' => 'inactive',
                    'first_name' => 'Deleted',
                    'last_name' => 'Account',
                ]);
                $account->delete();
            } elseif ($account instanceof User) {
                if (method_exists($account, 'deleteProfilePhoto')) {
                    $account->deleteProfilePhoto();
                }

                $account->update([
                    'email' => 'deleted_'.$account->id.'_'.time().'@deleted.quisat.local',
                    'phone' => null,
                    'password' => Hash::make(Str::random(40)),
                    'status' => 'inactive',
                    'name' => 'Deleted User',
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'This account type cannot be deleted from the app.',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'message' => 'Your account has been deleted successfully.',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Delete Account API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while deleting your account',
            ], 500);
        }
    }

    /**
     * Change Password
     * POST /api/v1/auth/change-password
     */
    public function changePassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'current_password' => 'required|string',
                'new_password' => 'required|string|min:8|confirmed',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $user = $request->user();

            // Check current password
            if (! SafeHash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Current password is incorrect',
                ], 400);
            }

            // Update password
            $user->update([
                'password' => Hash::make($request->new_password),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Password changed successfully',
            ], 200);

        } catch (\Exception $e) {
            Log::error('Change Password API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while changing password',
            ], 500);
        }
    }

    /**
     * Forgot Password - Send Email Code
     * POST /api/v1/auth/forgot-password
     */
    public function forgotPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email|exists:users,email',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $user = User::where('email', $request->email)->first();

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email address not found',
                ], 404);
            }

            // Generate 6-digit code
            $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            // Store code in cache for 10 minutes
            cache()->put("password_reset_code_{$user->id}", $code, 600);

            // Send email with code
            try {
                Mail::to($user->email)->send(new PasswordResetCodeMail($code, $user->name));
            } catch (\Exception $e) {
                Log::error('Failed to send password reset email: '.$e->getMessage());

                return response()->json([
                    'success' => false,
                    'message' => 'Failed to send reset code. Please try again.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'Password reset code sent to your email',
                'data' => [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'expires_in' => 600, // 10 minutes
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Forgot Password API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while processing forgot password',
            ], 500);
        }
    }

    /**
     * Reset Password with SMS Code
     * POST /api/v1/auth/reset-password
     */
    public function resetPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_id' => 'required|integer|exists:users,id',
                'code' => 'required|string|size:6',
                'password' => 'required|string|min:8|confirmed',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $user = User::find($request->user_id);

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found',
                ], 404);
            }

            // Verify the code
            $storedCode = cache()->get("password_reset_code_{$user->id}");

            if (! $storedCode) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reset code has expired or is invalid',
                ], 400);
            }

            if ($storedCode !== $request->code) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid reset code',
                ], 400);
            }

            // Update password
            $user->update([
                'password' => Hash::make($request->password),
            ]);

            // Clear the reset code
            cache()->forget("password_reset_code_{$user->id}");

            return response()->json([
                'success' => true,
                'message' => 'Password reset successfully',
            ], 200);

        } catch (\Exception $e) {
            Log::error('Reset Password API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while resetting password',
            ], 500);
        }
    }

    /**
     * Guest Parent Register
     * POST /api/v1/auth/parent-register
     */
    public function parentRegister(Request $request, ParentUniversalCodeService $codes)
    {
        try {
            $validator = Validator::make($request->all(), [
                'first_name' => 'required|string|max:255',
                'last_name' => 'required|string|max:255',
                'email' => ['required', 'email', 'max:255', new AcceptsMail],
                'phone' => 'required|string|max:255',
                'password' => 'required|string|min:8|confirmed',
                'relationship' => 'nullable|in:father,mother,guardian,other',
                'occupation' => 'nullable|string|max:255',
                'address' => 'nullable|string|max:2000',
                'city' => 'nullable|string|max:255',
                'emergency_contact' => 'nullable|string|max:255',
                'country_id' => 'required|exists:countries,id',
                'device_name' => 'nullable|string|max:255',
                'children' => 'nullable|array|max:10',
                'children.*.first_name' => 'required_with:children|string|max:255',
                'children.*.last_name' => 'required_with:children|string|max:255',
                'children.*.date_of_birth' => 'required_with:children|date|before:today',
                'children.*.gender' => 'required_with:children|in:male,female,other',
                'children.*.school_attended' => 'nullable|string|max:255',
                'children.*.phone' => 'nullable|string|max:255',
                'children.*.address' => 'nullable|string|max:2000',
                'children.*.city' => 'nullable|string|max:255',
                'children.*.medical_notes' => 'nullable|string|max:2000',
                'children.*.allergies' => 'nullable|string|max:2000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $email = $codes->normalizeEmail($request->email);
            $phone = $request->phone;
            $country = Country::findOrFail((int) $request->country_id);

            $existingByEmail = $codes->findByNormalizedEmail($email, true);
            if ($existingByEmail) {
                if ($existingByEmail->trashed() && empty($existingByEmail->password)) {
                    $existingByEmail->restore();
                    $existingByEmail->forceFill([
                        'first_name' => $request->first_name,
                        'last_name' => $request->last_name,
                        'email' => $email,
                        'phone' => $phone,
                        'password' => Hash::make($request->password),
                        'relationship' => $request->relationship ?? $existingByEmail->relationship ?? 'guardian',
                        'occupation' => $request->occupation ?? $existingByEmail->occupation,
                        'address' => $request->address ?? $existingByEmail->address,
                        'city' => $request->city ?? $existingByEmail->city,
                        'emergency_contact' => $request->emergency_contact ?? $existingByEmail->emergency_contact,
                        'country' => $country->name,
                        'status' => 'active',
                        'account_type' => $existingByEmail->business_id || $existingByEmail->memberships()->exists()
                            ? 'linked'
                            : 'guest',
                        'business_id' => $existingByEmail->business_id,
                    ])->save();
                    $codes->ensureCode($existingByEmail);
                    $this->syncParentChildren($existingByEmail, $request->input('children', []));

                    $token = $existingByEmail->createToken($request->device_name ?? 'mobile-app')->plainTextToken;
                    $existingByEmail->load(['business', 'students.classRoom', 'memberships.business', 'children']);

                    return response()->json([
                        'success' => true,
                        'message' => 'Account restored successfully',
                        'data' => [
                            'parent' => $this->formatParentAuthPayload($existingByEmail, $codes),
                            'token' => $token,
                            'token_type' => 'Bearer',
                        ],
                    ], 201);
                }

                return response()->json([
                    'success' => false,
                    'code' => 'ACCOUNT_EXISTS',
                    'message' => 'An account with this email already exists. Please log in or reset your password.',
                ], 409);
            }

            $existingByPhone = $codes->findByNormalizedPhone($phone, true);
            if ($existingByPhone) {
                return response()->json([
                    'success' => false,
                    'code' => 'PHONE_IN_USE',
                    'message' => 'This phone number is already linked to another parent account. Please log in with that account or contact support.',
                ], 409);
            }

            $parent = ParentGuardian::create([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'email' => $email,
                'phone' => $phone,
                'password' => Hash::make($request->password),
                'relationship' => $request->relationship ?? 'guardian',
                'occupation' => $request->occupation,
                'address' => $request->address,
                'city' => $request->city,
                'emergency_contact' => $request->emergency_contact,
                'country' => $country->name,
                'business_id' => null,
                'account_type' => 'guest',
                'status' => 'active',
            ]);

            $codes->ensureCode($parent);
            $this->syncParentChildren($parent, $request->input('children', []));
            $token = $parent->createToken($request->device_name ?? 'mobile-app')->plainTextToken;
            $parent->load(['business', 'students.classRoom', 'memberships.business', 'children']);

            return response()->json([
                'success' => true,
                'message' => 'Parent account created successfully',
                'data' => [
                    'parent' => $this->formatParentAuthPayload($parent, $codes),
                    'token' => $token,
                    'token_type' => 'Bearer',
                ],
            ], 201);
        } catch (\Exception $e) {
            Log::error('Parent Register API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred during parent registration',
            ], 500);
        }
    }

    /**
     * Parent/Guardian Login
     * POST /api/v1/auth/parent-login
     */
    public function parentLogin(Request $request, ParentUniversalCodeService $codes)
    {
        try {
            Log::info('===== PARENT LOGIN START =====');
            Log::info('Email: '.$request->email);

            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required|string',
                'device_name' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $email = $codes->normalizeEmail($request->email);

            $parent = ParentGuardian::whereRaw('LOWER(TRIM(email)) = ?', [$email])->first();

            if (! $parent) {
                Log::info('Parent login failed - not found with email: '.$email);

                return response()->json([
                    'success' => false,
                    'message' => 'Parent/Guardian not found',
                ], 404);
            }

            Log::info('Parent found: ID='.$parent->id.', Email='.$parent->email);
            Log::info('Has password: '.($parent->password ? 'YES' : 'NO'));

            // Check if parent has a password set
            if (! $parent->password) {
                Log::warning('Parent has no password set: '.$parent->email);

                return response()->json([
                    'success' => false,
                    'message' => 'No password set. Please use the forgot password feature to set your password, or contact your school administrator.',
                ], 400);
            }

            // Check password
            if (! SafeHash::check($request->password, $parent->password)) {
                Log::warning('Password mismatch for parent: '.$parent->email);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

            Log::info('Password verified for parent: '.$parent->email);

            // Check if parent is active
            if ($parent->status !== 'active') {
                return response()->json([
                    'success' => false,
                    'message' => 'Account is not active. Please contact support.',
                ], 403);
            }

            $codes->ensureCode($parent);

            // Create token for parent
            $token = $parent->createToken($request->device_name ?? 'mobile-app')->plainTextToken;

            // Load parent relationships (business may be null for guest parents)
            $parent->load(['business', 'students.classRoom', 'memberships.business']);

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'parent' => $this->formatParentAuthPayload($parent, $codes),
                    'token' => $token,
                    'token_type' => 'Bearer',
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Parent Login API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred during parent login',
            ], 500);
        }
    }

    /**
     * Parent Forgot Password - Send Email Code
     * POST /api/v1/auth/parent-forgot-password
     */
    public function parentForgotPassword(Request $request)
    {
        try {
            // Log everything
            Log::info('===== PARENT FORGOT PASSWORD START =====');
            Log::info('Request all: ', $request->all());
            Log::info('Request email: '.$request->input('email', 'NOT SET'));

            // Simple validation - just check if email exists
            if (! $request->has('email') || empty($request->email)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email is required',
                ], 422);
            }

            // Normalize email (trim and lowercase)
            $email = strtolower(trim($request->email));

            Log::info('Normalized email: '.$email);

            // Try to find parent with case-insensitive search
            $parent = ParentGuardian::whereRaw('LOWER(TRIM(email)) = ?', [$email])->first();

            Log::info('Parent query result: '.($parent ? 'FOUND' : 'NOT FOUND'));

            if (! $parent) {
                Log::info('Parent not found with email: '.$email);
                // Check if any parent exists
                $count = ParentGuardian::count();
                Log::info('Total parents in database: '.$count);

                return response()->json([
                    'success' => false,
                    'message' => 'Email address not found in parent records',
                ], 404);
            }

            Log::info('Parent found: '.$parent->id.' - '.$parent->email);

            // Generate 6-digit code
            $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            // Store code in cache for 10 minutes
            cache()->put("parent_password_reset_code_{$parent->id}", $code, 600);

            Log::info('Code generated and cached for parent: '.$parent->id);

            // Send email with code
            try {
                Mail::to($parent->email)->send(new PasswordResetCodeMail($code, $parent->full_name));
                Log::info('Password reset email sent successfully to: '.$parent->email);
            } catch (\Exception $e) {
                Log::error('Failed to send parent password reset email: '.$e->getMessage());

                return response()->json([
                    'success' => false,
                    'message' => 'Failed to send reset code. Please try again.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'Password reset code sent to your email',
                'data' => [
                    'parent_id' => $parent->id,
                    'email' => $parent->email,
                    'expires_in' => 600,
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Parent Forgot Password API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while processing forgot password',
            ], 500);
        }
    }

    /**
     * Parent Reset Password with SMS Code
     * POST /api/v1/auth/parent-reset-password
     */
    public function parentResetPassword(Request $request)
    {
        try {
            Log::info('Parent Reset Password Request: ', $request->all());

            $validator = Validator::make($request->all(), [
                'parent_id' => 'required|integer|exists:parent_guardians,id',
                'code' => 'required|string|size:6',
                'password' => 'required|string|min:8|confirmed',
            ]);

            if ($validator->fails()) {
                Log::error('Validation failed: ', $validator->errors()->toArray());

                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $parent = ParentGuardian::find($request->parent_id);

            if (! $parent) {
                Log::error('Parent not found with ID: '.$request->parent_id);

                return response()->json([
                    'success' => false,
                    'message' => 'Parent/Guardian not found',
                ], 404);
            }

            // Verify the code
            $storedCode = cache()->get("parent_password_reset_code_{$parent->id}");

            Log::info('Stored code: '.$storedCode.' | Received code: '.$request->code);

            if (! $storedCode) {
                Log::error('No code found in cache for parent: '.$parent->id);

                return response()->json([
                    'success' => false,
                    'message' => 'Reset code has expired or is invalid',
                ], 400);
            }

            if ($storedCode !== $request->code) {
                Log::error('Code mismatch. Stored: '.$storedCode.' | Received: '.$request->code);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid reset code',
                ], 400);
            }

            // Update password
            $parent->update([
                'password' => Hash::make($request->password),
            ]);

            Log::info('Password updated successfully for parent: '.$parent->id);

            // Clear the reset code
            cache()->forget("parent_password_reset_code_{$parent->id}");

            return response()->json([
                'success' => true,
                'message' => 'Password reset successfully',
            ], 200);

        } catch (\Exception $e) {
            Log::error('Parent Reset Password API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while resetting password',
            ], 500);
        }
    }

    /**
     * Refresh Token
     * POST /api/v1/auth/refresh
     */
    public function refresh(Request $request)
    {
        try {
            $user = $request->user();

            // Delete current token
            $request->user()->currentAccessToken()->delete();

            // Create new token
            $token = $user->createToken('mobile-app')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Token refreshed successfully',
                'data' => [
                    'token' => $token,
                    'token_type' => 'Bearer',
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Refresh Token API Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while refreshing token',
            ], 500);
        }
    }

    /**
     * Check if parent exists (for debugging)
     * POST /api/v1/auth/check-parent-email
     */
    public function checkParentEmail(Request $request)
    {
        try {
            $email = strtolower(trim($request->email));
            $parent = ParentGuardian::whereRaw('LOWER(email) = ?', [$email])->first();

            if ($parent) {
                return response()->json([
                    'success' => true,
                    'message' => 'Parent found',
                    'data' => [
                        'parent_id' => $parent->id,
                        'email' => $parent->email,
                        'name' => $parent->full_name,
                        'has_password' => ! empty($parent->password),
                    ],
                ], 200);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Parent not found with this email',
                    'data' => [
                        'searched_email' => $email,
                        'total_parents' => ParentGuardian::count(),
                    ],
                ], 404);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get user type based on business and role
     */
    private function getUserType($user)
    {
        if ($user->isAdmin()) {
            return 'super_admin';
        } elseif ($user->isBusinessAdmin()) {
            return 'business_admin';
        } elseif ($user->isStaff()) {
            return 'staff';
        } else {
            return 'user';
        }
    }

    private function resolvePhotoUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/'));
    }

    private function formatParentAuthPayload(ParentGuardian $parent, ParentUniversalCodeService $codes): array
    {
        if (! $parent->relationLoaded('memberships')) {
            $parent->load('memberships.business');
        }

        $businesses = $parent->memberships
            ->filter(fn ($m) => $m->status === 'active' && $m->business)
            ->map(function ($membership) use ($parent) {
                $business = $membership->business;

                return [
                    'id' => $business->id,
                    'uuid' => $business->uuid,
                    'name' => $business->name,
                    'email' => $business->email,
                    'phone' => $business->phone,
                    'address' => $business->address,
                    'city' => $business->city,
                    'country' => $business->country,
                    'country_id' => $business->country_id,
                    'logo' => $business->logo,
                    'type' => $business->type,
                    'mode' => $business->mode,
                    'enabled_features' => $business->enabled_feature_ids,
                    'enabled_feature_names' => $business->enabledFeatureNames(),
                    'is_school' => $business->isSchool(),
                    'is_church' => $business->isChurch(),
                    'is_clinic' => $business->isClinic(),
                    ...$business->packagePayload($parent),
                    'joined_via' => $membership->joined_via,
                    'joined_at' => optional($membership->joined_at)->toIso8601String(),
                    'membership_status' => $membership->status,
                ];
            })
            ->values();

        $primaryBusiness = $businesses->first();
        if (! $primaryBusiness && $parent->business) {
            $b = $parent->business;
            $primaryBusiness = [
                'id' => $b->id,
                'uuid' => $b->uuid,
                'name' => $b->name,
                'email' => $b->email,
                'phone' => $b->phone,
                'address' => $b->address,
                'city' => $b->city,
                'country' => $b->country,
                'country_id' => $b->country_id,
                'logo' => $b->logo,
                'type' => $b->type,
                'mode' => $b->mode,
                'enabled_features' => $b->enabled_feature_ids,
                'enabled_feature_names' => $b->enabledFeatureNames(),
                'is_school' => $b->isSchool(),
                'is_church' => $b->isChurch(),
                'is_clinic' => $b->isClinic(),
                ...$b->packagePayload($parent),
            ];
        }

        return [
            'id' => $parent->id,
            'first_name' => $parent->first_name,
            'last_name' => $parent->last_name,
            'full_name' => $parent->full_name,
            'email' => $parent->email,
            'phone' => $parent->phone,
            'relationship' => $parent->relationship,
            'occupation' => $parent->occupation,
            'address' => $parent->address,
            'city' => $parent->city,
            'emergency_contact' => $parent->emergency_contact,
            'status' => $parent->status,
            'account_type' => $parent->account_type ?? ($parent->business_id ? 'linked' : 'guest'),
            'universal_code' => $parent->universal_code,
            'universal_link' => $codes->universalLink($parent->universal_code),
            'business_id' => $primaryBusiness['id'] ?? $parent->business_id,
            'country' => $parent->country,
            'country_id' => filled($parent->country)
                ? Country::query()->whereRaw('LOWER(name) = ?', [strtolower((string) $parent->country)])->value('id')
                : null,
            'photo_url' => $this->resolvePhotoUrl($parent->photo),
            'business' => $primaryBusiness,
            'businesses' => $businesses->all(),
            ...OrganisationPackage::parentServicesPayload($parent),
            'students' => $parent->students->map(function ($student) {
                return [
                    'id' => $student->id,
                    'first_name' => $student->first_name,
                    'last_name' => $student->last_name,
                    'full_name' => $student->full_name,
                    'student_id' => $student->student_id,
                    'school_attended' => $student->school_attended,
                    'business_id' => $student->business_id,
                    'class' => $student->classRoom?->name,
                    'class_room_id' => $student->class_room_id,
                    'class_room' => $student->classRoom ? [
                        'id' => $student->classRoom->id,
                        'name' => $student->classRoom->name,
                        'code' => $student->classRoom->code,
                    ] : null,
                    'status' => $student->status,
                    'photo_url' => $this->resolvePhotoUrl($student->photo),
                ];
            }),
            'children' => ($parent->relationLoaded('children') ? $parent->children : $parent->children()->get())->map(function (ParentChild $child) {
                return [
                    'id' => $child->id,
                    'uuid' => $child->uuid,
                    'first_name' => $child->first_name,
                    'last_name' => $child->last_name,
                    'full_name' => $child->full_name,
                    'date_of_birth' => optional($child->date_of_birth)->toDateString(),
                    'gender' => $child->gender,
                    'school_attended' => $child->school_attended,
                    'phone' => $child->phone,
                    'address' => $child->address,
                    'city' => $child->city,
                    'country' => $child->country,
                    'medical_notes' => $child->medical_notes,
                    'allergies' => $child->allergies,
                ];
            })->values(),
            'user_type' => 'parent_guardian',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     */
    private function syncParentChildren(ParentGuardian $parent, array $children): void
    {
        if ($children === []) {
            return;
        }

        foreach ($children as $childData) {
            $first = trim((string) ($childData['first_name'] ?? ''));
            $last = trim((string) ($childData['last_name'] ?? ''));
            $dob = $childData['date_of_birth'] ?? null;
            $gender = $childData['gender'] ?? null;

            if ($first === '' || $last === '' || ! $dob || ! $gender) {
                continue;
            }

            $existing = ParentChild::query()
                ->where('parent_guardian_id', $parent->id)
                ->where('first_name', $first)
                ->where('last_name', $last)
                ->whereDate('date_of_birth', $dob)
                ->first();

            $payload = [
                'first_name' => $first,
                'last_name' => $last,
                'date_of_birth' => $dob,
                'gender' => $gender,
                'school_attended' => array_key_exists('school_attended', $childData)
                    ? (trim((string) $childData['school_attended']) ?: null)
                    : $existing?->school_attended,
                'phone' => $childData['phone'] ?? null,
                'address' => $childData['address'] ?? $parent->address,
                'city' => $childData['city'] ?? $parent->city,
                'country' => $childData['country'] ?? $parent->country,
                'medical_notes' => $childData['medical_notes'] ?? null,
                'allergies' => $childData['allergies'] ?? null,
            ];

            if ($existing) {
                $existing->update($payload);
            } else {
                $parent->children()->create($payload);
            }
        }
    }
}
