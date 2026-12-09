<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Country;
use App\Rules\AcceptsMail;
use App\Support\SafePublicUpload;
use App\Services\WithdrawalFeeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class BusinessController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $user = Auth::user();
        
        // For regular businesses, show a different view
        if ($user->business_id != 1) {
            $business = Business::with(['registrationDocuments.documentType', 'businessCategory'])
                ->findOrFail($user->business_id);
            $withdrawalTiers = app(WithdrawalFeeService::class)->tiersFor($business);

            return view('businesses.show', compact('business', 'withdrawalTiers'));
        }
        
        // For super business, show the table view plus own wallet summary
        $business = Business::findOrFail($user->business_id);
        $withdrawalTiers = app(WithdrawalFeeService::class)->tiersFor($business);

        return view('businesses.index', compact('business', 'withdrawalTiers'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'unique:businesses,email', new AcceptsMail],
            'phone' => 'required|string|max:20',
            'address' => 'required|string|max:255',
            'country_id' => 'required|exists:countries,id',
            'city' => 'required|string|max:255',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',

        ]);

        try {
            // Handle logo upload
            if ($request->hasFile('logo')) {
                $logoPath = SafePublicUpload::storePublic($request->file('logo'), 'logos', SafePublicUpload::IMAGES);
                $validated['logo'] = $logoPath;
            } else {
                $validated['logo'] = null;
            }

            // Generate time-based account number with prefix '25' and random 2-digit suffix
            $validated['account_number'] = 'KS' . time();

            $country = Country::find((int) $validated['country_id']);
            if ($country) {
                $validated['country'] = $country->name;
                $validated['currency_code'] = $country->currency_code;
                $validated['exchange_rate'] = $country->exchange_rate;
            }

            //dd($validated); // For debugging purposes, remove in production

            // Create business
            Business::create($validated);

            return redirect()->back()->with('success', 'Business created successfully!');

        // } catch (\Illuminate\Database\QueryException $e) {
            // if ($e->getCode() == 23000) { // Unique constraint violation
            //     return redirect()->back()->with('error', 'Account number already exists. Please try again.');
            // }

            // Log::error('DB error while creating business: ' . $e->getMessage());
            // return redirect()->back()->with('error', 'A database error occurred. Please contact support.');
        } catch (\Exception $e) {
            Log::error('General error while creating business: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An unexpected error occurred. Please try again.');
        }
    }



    /**
     * Display the specified resource.
     */
    public function show(Business $business)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Business $business)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Business $business)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Business $business)
    {
        //
    }

    /**
     * Update the business logo.
     */
    public function updateLogo(Request $request, Business $business)
    {
        // Check if user can update this business
        if (Auth::user()->business_id != 1 && Auth::user()->business_id != $business->id) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'logo' => 'required|image|mimes:jpeg,png,jpg,webp|max:1024',
        ]);

        try {
            // Handle logo upload
            if ($request->hasFile('logo')) {
                $logoPath = SafePublicUpload::storePublic($request->file('logo'), 'logos', SafePublicUpload::IMAGES);
                $business->update(['logo' => $logoPath]);
                
                Log::info('Logo updated successfully', [
                    'business_id' => $business->id,
                    'logo_path' => $logoPath,
                    'full_path' => public_path('storage/' . $logoPath)
                ]);
                
                return redirect()->back()->with('success', 'Business logo updated successfully!');
            }
        } catch (\Exception $e) {
            Log::error('Error updating business logo: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An error occurred while updating the logo. Please try again.');
        }
    }

    /**
     * Update business social media and website information.
     */
    public function updateSocialMedia(Request $request, Business $business)
    {
        // Check if user can update this business
        if (Auth::user()->business_id != 1 && Auth::user()->business_id != $business->id) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'website_link' => 'nullable|url|max:255',
            'social_facebook' => 'nullable|url|max:255',
            'social_instagram' => 'nullable|url|max:255',
            'social_twitter' => 'nullable|url|max:255',
            'social_whatsapp' => 'nullable|string|max:255',
        ]);

        try {
            // Prepare social media handles
            $socialMediaHandles = [];
            if (!empty($validated['social_facebook'])) {
                $socialMediaHandles['facebook'] = $validated['social_facebook'];
            }
            if (!empty($validated['social_instagram'])) {
                $socialMediaHandles['instagram'] = $validated['social_instagram'];
            }
            if (!empty($validated['social_twitter'])) {
                $socialMediaHandles['twitter'] = $validated['social_twitter'];
            }
            if (!empty($validated['social_whatsapp'])) {
                $socialMediaHandles['whatsapp'] = $validated['social_whatsapp'];
            }

            // Update business
            $business->update([
                'website_link' => $validated['website_link'] ?? null,
                'social_media_handles' => !empty($socialMediaHandles) ? $socialMediaHandles : null,
            ]);

            return redirect()->back()->with('success', 'Social media and website information updated successfully!');
        } catch (\Exception $e) {
            Log::error('Error updating business social media: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An error occurred while updating the information. Please try again.');
        }
    }
}
