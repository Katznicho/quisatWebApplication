<?php

namespace App\Http\Controllers\SchoolManagement;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\ParentGuardian;
use App\Models\ClassRoom;
use App\Rules\AcceptsMail;
use App\Support\SafePublicUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class StudentController extends Controller
{
    /**
     * Show the form for creating a new student.
     */
    public function create()
    {
        $business = Auth::user()->business;
        $businessId = $business->id ?? null;

        // Include parents linked by Quisat code (memberships), not only legacy business_id.
        $parentGuardians = ParentGuardian::optionsForBusiness((int) $businessId);

        // Get classrooms for dropdown
        $classRooms = ClassRoom::where('business_id', $businessId)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function ($classRoom) {
                return [$classRoom->id => $classRoom->name];
            });

        return view('school-management.students.create', compact('parentGuardians', 'classRooms'));
    }

    /**
     * Store a newly created student in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => ['required', 'email', 'unique:students,email', 'max:255', new AcceptsMail],
            'phone' => 'nullable|string|max:255',
            'date_of_birth' => 'required|date',
            'gender' => 'required|in:male,female,other',
            'school_attended' => 'nullable|string|max:255',
            'student_id' => 'required|string|unique:students,student_id|max:255',
            'admission_date' => 'required|date',
            'parent_guardian_id' => 'required|exists:parent_guardians,id',
            'class_room_id' => 'nullable|exists:class_rooms,id',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive,graduated,transferred',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'allergies' => 'nullable|string|max:2000',
            'medical_notes' => 'nullable|string|max:2000',
            'dietary_restrictions' => 'nullable|string|max:2000',
        ]);

        $business = Auth::user()->business;
        $validated['business_id'] = $business->id ?? null;
        $validated['status'] = $validated['status'] ?? 'active';

        // Handle photo upload
        if ($request->hasFile('photo')) {
            $validated['photo'] = SafePublicUpload::storePublic($request->file('photo'), 'students', SafePublicUpload::IMAGES);
        }

        $validated['school_attended'] = $validated['school_attended'] ?? null;
        Student::create($validated);

        return $this->redirectToStudentsIndex()
            ->with('success', $business?->isChurch() ? 'Child created successfully!' : 'Student created successfully!');
    }

    /**
     * Show the form for editing the specified student.
     */
    public function edit(Student $student)
    {
        $business = Auth::user()->business;
        $businessId = $business->id ?? null;

        if (! $student || ! $student->business_id) {
            abort(404);
        }

        // Staff can only edit students in their business (non-admin).
        if ((int) $businessId !== 1 && (int) $student->business_id !== (int) $businessId) {
            abort(403, 'Unauthorized');
        }

        $parentGuardians = ParentGuardian::optionsForBusiness((int) $student->business_id);

        $classRooms = ClassRoom::where('business_id', $student->business_id)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function ($classRoom) {
                return [$classRoom->id => $classRoom->name];
            });

        return view('school-management.students.edit', compact('student', 'parentGuardians', 'classRooms'));
    }

    /**
     * Update the specified student in storage.
     */
    public function update(Request $request, Student $student)
    {
        $business = Auth::user()->business;
        $businessId = $business->id ?? null;

        if ((int) $businessId !== 1 && (int) $student->business_id !== (int) $businessId) {
            abort(403, 'Unauthorized');
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => ['required', 'email', 'unique:students,email,'.$student->id, 'max:255', new AcceptsMail],
            'phone' => 'nullable|string|max:255',
            'date_of_birth' => 'required|date',
            'gender' => 'required|in:male,female,other',
            'school_attended' => 'nullable|string|max:255',
            'student_id' => 'required|string|unique:students,student_id,' . $student->id . '|max:255',
            'admission_date' => 'required|date',
            'parent_guardian_id' => 'required|exists:parent_guardians,id',
            'class_room_id' => 'nullable|exists:class_rooms,id',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive,graduated,transferred',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'allergies' => 'nullable|string|max:2000',
            'medical_notes' => 'nullable|string|max:2000',
            'dietary_restrictions' => 'nullable|string|max:2000',
        ]);

        // Handle photo upload (replace existing file if a new one is provided).
        $photoPath = $student->photo;
        if ($request->hasFile('photo')) {
            if (!empty($photoPath) && Storage::disk('public')->exists($photoPath)) {
                Storage::disk('public')->delete($photoPath);
            }
            $photoPath = SafePublicUpload::storePublic($request->file('photo'), 'students', SafePublicUpload::IMAGES);
        }

        $data = [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'date_of_birth' => $validated['date_of_birth'],
            'gender' => $validated['gender'],
            'school_attended' => $validated['school_attended'] ?? null,
            'student_id' => $validated['student_id'],
            'admission_date' => $validated['admission_date'],
            'parent_guardian_id' => $validated['parent_guardian_id'],
            'class_room_id' => $validated['class_room_id'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'country' => $validated['country'] ?? null,
            'status' => $validated['status'],
            'photo' => $photoPath,
            'allergies' => $validated['allergies'] ?? null,
            'medical_notes' => $validated['medical_notes'] ?? null,
            'dietary_restrictions' => $validated['dietary_restrictions'] ?? null,
        ];

        // Keep student's original business unless admin changed it (we don't expose business_id in UI).
        $data['business_id'] = $student->business_id;

        $student->update($data);

        $business = Auth::user()?->business;

        return $this->redirectToStudentsIndex()
            ->with('success', $business?->isChurch() ? 'Child updated successfully!' : 'Student updated successfully!');
    }

    /**
     * Show the bulk upload page.
     */
    public function bulkUploadPage()
    {
        return view('school-management.students.bulk-upload');
    }

    /**
     * Download CSV template for bulk upload.
     */
    public function downloadTemplate()
    {
        // Create CSV content with headers and example rows
        $csvData = "first_name,last_name,email,phone,date_of_birth,gender,student_id,admission_date,parent_email,class,address,city,country,status\n";
        $csvData .= "John,Doe,student@your-school.invalid,+256700000000,2010-05-15,male,STU001,2024-01-15,parent@your-school.invalid,P.1,123 Main Street,Kampala,Uganda,active\n";
        $csvData .= "Jane,Smith,learner@your-school.invalid,+256700000001,2011-08-20,female,STU002,2024-01-15,guardian@your-school.invalid,P.2,456 Oak Avenue,Entebbe,Uganda,active\n";

        $filename = 'student_template_' . now()->format('Y-m-d') . '.csv';

        return response($csvData)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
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
                    'date_of_birth' => 'date_of_birth',
                    'dob' => 'date_of_birth',
                    'birthdate' => 'date_of_birth',
                    'gender' => 'gender',
                    'student_id' => 'student_id',
                    'admission_date' => 'admission_date',
                    'admission' => 'admission_date',
                    'parent_email' => 'parent_email',
                    'parent_guardian_email' => 'parent_email',
                    'class' => 'class',
                    'class_name' => 'class',
                    'classroom' => 'class',
                    'class_room' => 'class',
                    'class_code' => 'class',
                    'address' => 'address',
                    'city' => 'city',
                    'country' => 'country',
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
                'date_of_birth' => 'required|date',
                'gender' => 'required|in:male,female,other',
                'student_id' => 'required|string|max:255',
                'admission_date' => 'required|date',
                'parent_email' => ['required', 'email', 'max:255', new AcceptsMail],
                'status' => 'nullable|in:active,inactive,graduated,transferred',
            ]);

            if ($validator->fails()) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: " . implode(', ', $validator->errors()->all());
                continue;
            }

            // Check if email already exists
            if (Student::where('email', $data['email'])->exists()) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: Email already exists: {$data['email']}";
                continue;
            }

            // Check if student_id already exists
            if (Student::where('student_id', $data['student_id'])->exists()) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: Student ID already exists: {$data['student_id']}";
                continue;
            }

            // Find parent/guardian by email
            $parentGuardian = ParentGuardian::where('email', $data['parent_email'])
                ->where('business_id', $businessId)
                ->first();

            if (!$parentGuardian) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: Parent/Guardian not found with email: {$data['parent_email']}. Please create the parent/guardian first.";
                continue;
            }

            $classValue = $data['class'] ?? null;
            unset($data['class']);

            if ($classValue !== null && trim((string) $classValue) !== '') {
                $classRoomId = $this->resolveClassRoomId((string) $classValue, (int) $businessId);

                if (! $classRoomId) {
                    $errorCount++;
                    $errors[] = "Row {$rowNumber}: Class not found: {$classValue}. Use the class name or code from your Classes list.";
                    continue;
                }

                $data['class_room_id'] = $classRoomId;
            }

            // Set defaults
            $data['business_id'] = $businessId;
            $data['parent_guardian_id'] = $parentGuardian->id;
            $data['status'] = $data['status'] ?? 'active';
            
            // Remove parent_email from data as it's not a database field
            unset($data['parent_email']);

            try {
                Student::create($data);
                $successCount++;
            } catch (\Exception $e) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: " . $e->getMessage();
            }
        }

        $message = "Bulk upload completed. Success: {$successCount}, Errors: {$errorCount}";
        if (!empty($errors)) {
            $message .= "\n\nErrors:\n" . implode("\n", array_slice($errors, 0, 10)); // Show first 10 errors
            if (count($errors) > 10) {
                $message .= "\n... and " . (count($errors) - 10) . " more errors.";
            }
        }

        return $this->redirectToStudentsIndex()
            ->with('success', $message)
            ->with('bulk_upload_errors', $errors);
    }

    protected function redirectToStudentsIndex()
    {
        $business = Auth::user()?->business;
        if ($business?->usesKidsChurchHub()) {
            return redirect()->route('kids-church.index', ['tab' => 'children']);
        }

        return redirect()->route('school-management.students');
    }

    protected function resolveClassRoomId(string $classValue, int $businessId): ?int
    {
        $classValue = trim($classValue);

        if ($classValue === '') {
            return null;
        }

        $classRoom = ClassRoom::query()
            ->where('business_id', $businessId)
            ->where(function ($query) use ($classValue) {
                $query->whereRaw('LOWER(name) = ?', [strtolower($classValue)])
                    ->orWhereRaw('LOWER(code) = ?', [strtolower($classValue)]);
            })
            ->first();

        return $classRoom?->id;
    }
}
