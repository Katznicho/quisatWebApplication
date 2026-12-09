<?php

namespace App\Http\Controllers\SchoolManagement;

use App\Http\Controllers\Controller;
use App\Models\ParentGuardian;
use App\Rules\AcceptsMail;
use App\Support\SafePublicUpload;
use App\Services\ParentUniversalCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ParentGuardianController extends Controller
{
    public function __construct(
        protected ParentUniversalCodeService $codes
    ) {}

    /**
     * Show the form for creating a new parent/guardian.
     */
    public function create()
    {
        return view('school-management.parents.create');
    }

    /**
     * Show the bulk upload page.
     */
    public function bulkUploadPage()
    {
        return view('school-management.parents.bulk-upload');
    }

    /**
     * Store a newly created parent/guardian in storage.
     * Merges by normalized email or phone when the parent already exists.
     */
    public function store(Request $request)
    {
        $wantsJson = $request->expectsJson();

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', new AcceptsMail],
            'phone' => 'required|string|max:255',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'relationship' => 'required|in:father,mother,guardian,other',
            'occupation' => 'nullable|string|max:255',
            'emergency_contact' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $business = Auth::user()->business;
        $businessId = $business->id ?? null;

        if (! $businessId) {
            return $this->redirectToParentsIndex()
                ->with('error', 'No business associated with your account.');
        }

        $email = $this->codes->normalizeEmail($validated['email']);
        $existing = $this->codes->findByNormalizedEmail($email, true)
            ?? $this->codes->findByNormalizedPhone($validated['phone'], true);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = SafePublicUpload::storePublic($request->file('photo'), 'parent-guardians', SafePublicUpload::IMAGES);
        }

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            $updates = [
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $email,
                'phone' => $validated['phone'],
                'address' => $validated['address'] ?? $existing->address,
                'city' => $validated['city'] ?? $existing->city,
                'country' => $validated['country'] ?? $existing->country,
                'relationship' => $validated['relationship'],
                'occupation' => $validated['occupation'] ?? $existing->occupation,
                'emergency_contact' => $validated['emergency_contact'] ?? $existing->emergency_contact,
                'status' => $validated['status'] ?? 'active',
            ];

            if ($photoPath) {
                $updates['photo'] = $photoPath;
            }

            // Never overwrite an existing password.
            $existing->fill($updates)->save();

            $this->codes->attachToBusiness(
                $existing,
                (int) $businessId,
                'staff_create',
                $validated['relationship']
            );

            $message = 'Existing parent linked to this business successfully!';
            if ($wantsJson) {
                return response()->json([
                    'success' => true,
                    'message' => 'Parent saved and linked to this child.',
                    'parent' => ['id' => $existing->id, 'name' => $existing->full_name],
                ]);
            }

            return $this->redirectToParentsIndex()->with('success', $message);
        }

        $validated['email'] = $email;
        $validated['business_id'] = $businessId;
        $validated['account_type'] = 'linked';
        $validated['status'] = $validated['status'] ?? 'active';
        if ($photoPath) {
            $validated['photo'] = $photoPath;
        }

        $parent = ParentGuardian::create($validated);

        $this->codes->attachToBusiness(
            $parent,
            (int) $businessId,
            'staff_create',
            $validated['relationship']
        );

        if ($wantsJson) {
            return response()->json([
                'success' => true,
                'message' => 'Parent saved and linked to this child.',
                'parent' => ['id' => $parent->id, 'name' => $parent->full_name],
            ]);
        }

        return $this->redirectToParentsIndex()
            ->with('success', 'Parent/Guardian created successfully!');
    }

    /**
     * Show the form for editing the specified parent/guardian.
     */
    public function edit(ParentGuardian $parent)
    {
        $business = Auth::user()->business;
        $businessId = $business->id ?? null;

        if (! $parent) {
            abort(404);
        }

        if (! $this->canManageParent($parent, $businessId)) {
            abort(403, 'Unauthorized');
        }

        return view('school-management.parents.edit', compact('parent'));
    }

    /**
     * Update the specified parent/guardian in storage.
     */
    public function update(Request $request, ParentGuardian $parent)
    {
        $business = Auth::user()->business;
        $businessId = $business->id ?? null;

        if (! $this->canManageParent($parent, $businessId)) {
            abort(403, 'Unauthorized');
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => ['required', 'email', 'unique:parent_guardians,email,'.$parent->id, 'max:255', new AcceptsMail],
            'phone' => 'required|string|max:255',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'relationship' => 'required|in:father,mother,guardian,other',
            'occupation' => 'nullable|string|max:255',
            'emergency_contact' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $photoPath = $parent->photo;
        if ($request->hasFile('photo')) {
            if (! empty($photoPath) && Storage::disk('public')->exists($photoPath)) {
                Storage::disk('public')->delete($photoPath);
            }
            $photoPath = SafePublicUpload::storePublic($request->file('photo'), 'parent-guardians', SafePublicUpload::IMAGES);
        }

        $data = [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $this->codes->normalizeEmail($validated['email']),
            'phone' => $validated['phone'],
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'country' => $validated['country'] ?? null,
            'relationship' => $validated['relationship'],
            'occupation' => $validated['occupation'] ?? null,
            'emergency_contact' => $validated['emergency_contact'] ?? null,
            'status' => $validated['status'],
            'photo' => $photoPath,
            // Keep business_id unchanged; it is not exposed on the form.
            'business_id' => $parent->business_id,
        ];

        $parent->update($data);

        return $this->redirectToParentsIndex()
            ->with('success', 'Parent/Guardian updated successfully!');
    }

    /**
     * Download CSV template for bulk upload.
     */
    public function downloadTemplate()
    {
        // Create CSV content with headers and example rows
        $csvData = "first_name,last_name,email,phone,relationship,address,city,country,occupation,emergency_contact,status\n";
        $csvData .= "John,Doe,parent@your-school.invalid,+256700000000,father,123 Main Street,Kampala,Uganda,Engineer,+256700000001,active\n";
        $csvData .= "Jane,Smith,guardian@your-school.invalid,+256700000002,mother,456 Oak Avenue,Entebbe,Uganda,Teacher,+256700000003,active\n";

        $filename = 'parent_guardian_template_'.now()->format('Y-m-d').'.csv';

        return response($csvData)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    /**
     * Handle bulk upload via CSV file.
     */
    public function bulkUpload(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:10240',
        ]);

        $file = $request->file('csv_file');
        $business = Auth::user()->business;
        $businessId = $business->id ?? null;

        if (! $businessId) {
            return $this->redirectToParentsIndex()
                ->with('error', 'No business associated with your account.');
        }

        $csvData = array_map('str_getcsv', file($file->getRealPath()));
        $headers = array_shift($csvData); // Remove header row

        $successCount = 0;
        $errorCount = 0;
        $errors = [];

        foreach ($csvData as $index => $row) {
            $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

            // Skip empty rows
            if (empty(array_filter($row))) {
                continue;
            }

            // Map CSV columns to database fields
            $data = [];
            foreach ($headers as $key => $header) {
                $header = strtolower(trim($header));
                $value = isset($row[$key]) ? trim($row[$key]) : '';

                // Map common CSV column names to database fields
                $fieldMap = [
                    'first_name' => 'first_name',
                    'firstname' => 'first_name',
                    'fname' => 'first_name',
                    'last_name' => 'last_name',
                    'lastname' => 'last_name',
                    'lname' => 'last_name',
                    'email' => 'email',
                    'phone' => 'phone',
                    'telephone' => 'phone',
                    'mobile' => 'phone',
                    'address' => 'address',
                    'city' => 'city',
                    'country' => 'country',
                    'relationship' => 'relationship',
                    'occupation' => 'occupation',
                    'emergency_contact' => 'emergency_contact',
                    'status' => 'status',
                ];

                if (isset($fieldMap[$header])) {
                    $data[$fieldMap[$header]] = $value;
                }
            }

            // Validate required fields
            $validator = Validator::make($data, [
                'first_name' => 'required|string|max:255',
                'last_name' => 'required|string|max:255',
                'email' => ['required', 'email', 'max:255', new AcceptsMail],
                'phone' => 'required|string|max:255',
                'relationship' => 'required|in:father,mother,guardian,other',
                'status' => 'nullable|in:active,inactive',
            ]);

            if ($validator->fails()) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: ".implode(', ', $validator->errors()->all());

                continue;
            }

            $email = $this->codes->normalizeEmail($data['email']);
            $data['email'] = $email;
            $data['status'] = $data['status'] ?? 'active';

            try {
                $existing = $this->codes->findByNormalizedEmail($email, true)
                    ?? $this->codes->findByNormalizedPhone($data['phone'], true);

                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    // Preserve password; refresh profile fields from CSV.
                    $existing->fill([
                        'first_name' => $data['first_name'],
                        'last_name' => $data['last_name'],
                        'email' => $email,
                        'phone' => $data['phone'],
                        'address' => $data['address'] ?? $existing->address,
                        'city' => $data['city'] ?? $existing->city,
                        'country' => $data['country'] ?? $existing->country,
                        'relationship' => $data['relationship'],
                        'occupation' => $data['occupation'] ?? $existing->occupation,
                        'emergency_contact' => $data['emergency_contact'] ?? $existing->emergency_contact,
                        'status' => $data['status'],
                    ])->save();

                    $this->codes->attachToBusiness(
                        $existing,
                        (int) $businessId,
                        'staff_create',
                        $data['relationship']
                    );
                } else {
                    $data['business_id'] = $businessId;
                    $data['account_type'] = 'linked';
                    $parent = ParentGuardian::create($data);
                    $this->codes->attachToBusiness(
                        $parent,
                        (int) $businessId,
                        'staff_create',
                        $data['relationship']
                    );
                }

                $successCount++;
            } catch (\Exception $e) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: ".$e->getMessage();
            }
        }

        $message = "Bulk upload completed. Success: {$successCount}, Errors: {$errorCount}";
        if (! empty($errors)) {
            $message .= "\n\nErrors:\n".implode("\n", array_slice($errors, 0, 10)); // Show first 10 errors
            if (count($errors) > 10) {
                $message .= "\n... and ".(count($errors) - 10).' more errors.';
            }
        }

        return $this->redirectToParentsIndex()
            ->with('success', $message)
            ->with('bulk_upload_errors', $errors);
    }

    /**
     * Link an existing Quisat parent account to the logged-in business using QSP- code.
     */
    public function linkByQuisatCode(Request $request)
    {
        $validated = $request->validate([
            'universal_code' => 'required|string|max:32',
            'relationship' => 'nullable|in:father,mother,guardian,other',
            'redirect_to' => 'nullable|string|max:500',
        ]);

        $businessId = (int) Auth::user()->business_id;
        if ($businessId < 1) {
            return back()->withErrors(['universal_code' => 'Your account is not linked to a business.']);
        }

        $parent = $this->codes->findByCode((string) $validated['universal_code']);

        if (! $parent) {
            return back()
                ->withInput()
                ->withErrors(['universal_code' => 'Quisat code not found. Ask the parent to share their code from Profile in the app.']);
        }

        try {
            $this->codes->attachToBusiness(
                $parent,
                $businessId,
                'universal_code',
                $validated['relationship'] ?? null,
            );
        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->withErrors(['universal_code' => 'Unable to link this parent. '.$e->getMessage()]);
        }

        $parent->unsetRelation('children');
        $parent->unsetRelation('students');
        $childCount = $parent->children()->count();
        $studentCount = $parent->students()->where('business_id', $businessId)->count();
        $redirectTo = $validated['redirect_to']
            ?? (Auth::user()?->business?->kidsChurchOrRoute('school-management.parents', 'parents')
                ?? route('school-management.parents'));
        $message = $parent->full_name.' has been linked using their Quisat code.';
        if ($studentCount > 0) {
            $message .= " {$studentCount} child".($studentCount === 1 ? '' : 'ren').' imported from their profile.';
        } elseif ($childCount > 0) {
            $message .= ' Their children profiles are ready — refresh Students if they do not appear yet.';
        } else {
            $message .= ' No children were on their profile yet.';
        }

        return redirect()->to($redirectTo)->with('success', $message);
    }

    protected function redirectToParentsIndex()
    {
        $business = Auth::user()?->business;
        if ($business?->usesKidsChurchHub()) {
            return redirect()->route('kids-church.index', ['tab' => 'parents']);
        }

        return redirect()->route('school-management.parents');
    }

    protected function canManageParent(ParentGuardian $parent, ?int $businessId): bool
    {
        if (! $businessId) {
            return false;
        }

        // Super business may administer any parent.
        if ((int) $businessId === 1) {
            return true;
        }

        return $parent->belongsToBusiness((int) $businessId);
    }
}
