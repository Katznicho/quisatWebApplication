<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Fee;
use App\Models\ParentGuardian;
use App\Services\MarzPayCheckoutService;
use App\Support\SafePublicUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ParentFeeController extends Controller
{
    public function index(Request $request)
    {
        $parent = $this->parent($request);

        if (! $parent) {
            return $this->forbidden();
        }

        $business = $request->get('business');
        if (! $business) {
            return response()->json([
                'success' => false,
                'message' => 'Business not found. Please contact support.',
            ], 403);
        }

        [$childIds, $patientIds] = $this->billableIds($parent, (int) $business->id);

        if ($request->filled('student_id')) {
            $studentId = (int) $request->student_id;
            if (! $childIds->contains($studentId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not authorized to view fees for this student.',
                ], 403);
            }
        }

        if ($request->filled('clinic_patient_id')) {
            $patientId = (int) $request->clinic_patient_id;
            if (! $patientIds->contains($patientId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not authorized to view fees for this patient.',
                ], 403);
            }
        }

        $context = $request->filled('context') && in_array($request->context, ['school', 'clinic'], true)
            ? $request->context
            : null;

        $wantsSchool = $context !== 'clinic';
        $wantsClinic = $context !== 'school';
        $scopedChildIds = $request->filled('student_id') ? collect([(int) $request->student_id]) : $childIds;
        $scopedPatientIds = $request->filled('clinic_patient_id') ? collect([(int) $request->clinic_patient_id]) : $patientIds;
        $canQuerySchool = $wantsSchool && $scopedChildIds->isNotEmpty();
        $canQueryClinic = $wantsClinic && $scopedPatientIds->isNotEmpty();

        // An empty WHERE group would return every fee in the system.
        if (! $canQuerySchool && ! $canQueryClinic) {
            return $this->emptyFeesResponse($business);
        }

        $query = Fee::query()
            ->with([
                'business:id,currency_code',
                'student:id,first_name,last_name,student_id,parent_guardian_id',
                'clinicPatient:id,first_name,last_name,patient_number,parent_guardian_id',
                'term:id,name,academic_year',
                'invoiceDocument',
                'clinicInvoiceDocument',
                'payments',
            ])
            ->where(function ($q) use ($business, $scopedChildIds, $scopedPatientIds, $canQuerySchool, $canQueryClinic) {
                if ($canQuerySchool) {
                    $q->orWhere(function ($school) use ($business, $scopedChildIds) {
                        $school->where('business_id', $business->id)
                            ->whereIn('student_id', $scopedChildIds)
                            ->whereNull('clinic_patient_id');
                    });
                }

                if ($canQueryClinic) {
                    $q->orWhereIn('clinic_patient_id', $scopedPatientIds);
                }
            })
            ->where(function ($q) use ($parent) {
                $q->whereHas('student', fn ($student) => $student->where('parent_guardian_id', $parent->id))
                    ->orWhereHas('clinicPatient', fn ($patient) => $patient->where('parent_guardian_id', $parent->id));
            })
            ->orderByRaw("CASE payment_status WHEN 'overdue' THEN 1 WHEN 'pending' THEN 2 WHEN 'partial' THEN 3 WHEN 'paid' THEN 4 ELSE 5 END")
            ->orderBy('due_date');

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('payment_status', $request->status);
        }

        $fees = $query->get();
        $fees->each(fn (Fee $fee) => $fee->markOverdueIfNeeded());
        $payload = $fees->map(fn (Fee $fee) => $this->transform($fee))->values();

        $outstanding = $payload
            ->filter(fn (array $fee) => $fee['is_payable'])
            ->sum(fn (array $fee) => $fee['balance']);

        return response()->json([
            'success' => true,
            'message' => 'Fees loaded successfully.',
            'data' => [
                'fees' => $payload,
                'summary' => [
                    'currency' => $business->displayCurrency(),
                    'outstanding_balance' => (float) $outstanding,
                    'pending_count' => $payload->where('is_payable', true)->count(),
                    'paid_count' => $payload->where('payment_status', 'paid')->count(),
                    'arrears' => (float) $payload->sum(fn (array $fee) => $fee['arrears']),
                    'credits' => (float) $payload->sum(fn (array $fee) => $fee['credit']),
                ],
            ],
        ]);
    }

    public function pay(Request $request, string $fee)
    {
        $parent = $this->parent($request);

        if (! $parent) {
            return $this->forbidden();
        }

        $business = $request->get('business');
        $record = $this->findAuthorizedFee($parent, $business->id, $fee);

        if (! $record) {
            return response()->json([
                'success' => false,
                'message' => 'Fee not found.',
            ], 404);
        }

        if (! $record->isPayable()) {
            return response()->json([
                'success' => false,
                'message' => $record->payment_status === 'paid'
                    ? 'This fee is already paid.'
                    : 'This fee cannot be paid right now.',
                'data' => [
                    'fee' => $this->transform($record->load([
                        'student',
                        'clinicPatient',
                        'term',
                        'invoiceDocument',
                        'clinicInvoiceDocument',
                        'payments',
                    ])),
                ],
            ], 422);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:mtn_mobile_money,airtel_money,card,cash,other,school_pay,sure_pay',
            'phone_number' => 'nullable|string|max:30',
            'amount' => 'nullable|numeric|min:1',
            'notes' => 'nullable|string|max:1000',
            'proof' => 'nullable|array',
            'proof.name' => 'required_with:proof|string|max:255',
            'proof.base64' => 'required_with:proof|string',
            'proof.mime_type' => 'nullable|string|max:255',
        ]);

        $requested = (float) ($validated['amount'] ?? $record->remainingBalance());
        $payAmount = min($requested, max($record->remainingBalance(), 0));

        if ($payAmount < 1) {
            return response()->json([
                'success' => false,
                'message' => 'Enter an amount to pay.',
            ], 422);
        }

        $method = $validated['payment_method'];
        $configuredMethod = $record->collection_method ?: $record->external_payment_system;

        if ($configuredMethod && $method !== $record->collectionMethod()) {
            return response()->json([
                'success' => false,
                'message' => 'This bill can only be paid with '.$record->collectionMethodLabel().'.',
            ], 422);
        }

        if (in_array($method, ['cash', 'other', 'school_pay', 'sure_pay'], true)) {
            if ($record->payments()->where('status', 'pending_verification')->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your receipt is already being verified. The school will confirm it before this bill is marked paid.',
                    'data' => [
                        'fee' => $this->transform($record),
                    ],
                ], 422);
            }

            if (empty($validated['proof']['base64'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attach a receipt photo. Uploading a receipt does not confirm payment until the school verifies it.',
                ], 422);
            }

            $proof = $this->storeProof($record, $validated['proof'] ?? null);

            if (empty($proof['path'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not read the receipt photo. Try another image.',
                ], 422);
            }

            $record->recordPendingProof($payAmount, $method, [
                'parent_guardian_id' => $parent->id,
                'notes' => $validated['notes'] ?? 'Receipt uploaded for school verification. Payment is not confirmed yet.',
                'proof_path' => $proof['path'] ?? null,
                'proof_url' => $proof['url'] ?? null,
                'proof_mime_type' => $proof['mime'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Receipt submitted. This bill stays unpaid until the school confirms the payment.',
                'payment_initiated' => false,
                'data' => [
                    'fee' => $this->transform($record->fresh([
                        'student',
                        'clinicPatient',
                        'term',
                        'invoiceDocument',
                        'clinicInvoiceDocument',
                        'payments',
                    ])),
                    'payment' => null,
                ],
            ]);
        }

        if (in_array($method, ['mtn_mobile_money', 'airtel_money'], true)
            && empty($validated['phone_number'])
            && empty($record->marzPayPhoneNumber())
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Phone number is required for mobile money payments.',
            ], 422);
        }

        $record->marzPayChargeAmount = (int) round($payAmount);
        $checkout = app(MarzPayCheckoutService::class);
        $promptLabel = $record->isClinicFee() ? 'clinic fee' : 'school fee';

        try {
            $paymentResult = $checkout->maybeInitiate(
                $record,
                $method,
                $validated['phone_number'] ?? null,
                (int) round($payAmount),
            );
        } catch (\Throwable $e) {
            Log::error('Fee payment initiation failed', [
                'fee_id' => $record->id,
                'context' => $record->billingContext(),
                'message' => $e->getMessage(),
            ]);
            $paymentResult = [
                'success' => false,
                'message' => 'Unable to initiate payment right now.',
            ];
        }

        $paymentMeta = $checkout->registrationPaymentMeta(
            $paymentResult,
            $method,
            "Approve the MarzPay prompt to complete this {$promptLabel}.",
            'Fee recorded.'
        );

        $status = $paymentMeta['payment_initiated'] ? 200 : 422;

        return response()->json([
            'success' => $paymentMeta['payment_initiated'],
            'message' => $paymentMeta['message'],
            'payment_initiated' => $paymentMeta['payment_initiated'],
            'payment_error' => $paymentMeta['payment_error'],
            'data' => [
                'fee' => $this->transform($record->fresh([
                    'student',
                    'clinicPatient',
                    'term',
                    'invoiceDocument',
                    'clinicInvoiceDocument',
                    'payments',
                ])),
                'payment' => $paymentMeta['payment'],
            ],
        ], $status);
    }

    protected function storeProof(Fee $fee, ?array $proof): array
    {
        if (! $proof || empty($proof['base64'])) {
            return [];
        }

        [$binary, $extension] = SafePublicUpload::fromBase64(
            $proof['base64'],
            (string) ($proof['name'] ?? 'proof.jpg'),
            array_merge(SafePublicUpload::IMAGES, SafePublicUpload::PDF)
        );
        $path = 'fee-proofs/'.$fee->business_id.'/'.$fee->id.'-'.Str::uuid().'.'.$extension;
        Storage::disk('public')->put($path, $binary);

        return [
            'path' => $path,
            'url' => asset('storage/'.$path),
            'mime' => $proof['mime_type'] ?? 'image/jpeg',
        ];
    }

    protected function parent(Request $request): ?ParentGuardian
    {
        $user = $request->get('authenticated_user');

        return $user instanceof ParentGuardian ? $user : null;
    }

    protected function forbidden()
    {
        return response()->json([
            'success' => false,
            'message' => 'Only parents/guardians can access this resource.',
        ], 403);
    }

    protected function findAuthorizedFee(ParentGuardian $parent, int $businessId, string $identifier): ?Fee
    {
        [$childIds, $patientIds] = $this->billableIds($parent, $businessId);

        if ($childIds->isEmpty() && $patientIds->isEmpty()) {
            return null;
        }

        return Fee::query()
            ->with([
                'business:id,currency_code',
                'student.parentGuardian',
                'clinicPatient.parentGuardian',
                'term',
                'invoiceDocument',
                'clinicInvoiceDocument',
                'payments',
            ])
            ->where(function ($query) use ($businessId, $childIds, $patientIds) {
                // School fees stay on the business in session. Clinic bills follow the
                // patient, so a parent signed into school can still pay a clinic bill.
                if ($childIds->isNotEmpty()) {
                    $query->where(function ($school) use ($businessId, $childIds) {
                        $school->where('business_id', $businessId)
                            ->whereIn('student_id', $childIds)
                            ->whereNull('clinic_patient_id');
                    });
                }

                if ($patientIds->isNotEmpty()) {
                    $query->orWhereIn('clinic_patient_id', $patientIds);
                }
            })
            ->where(function ($query) use ($identifier) {
                $query->where('uuid', $identifier);
                if (ctype_digit($identifier)) {
                    $query->orWhere('id', (int) $identifier);
                }
            })
            ->first();
    }

    /**
     * @return array{0: \Illuminate\Support\Collection<int, int>, 1: \Illuminate\Support\Collection<int, int>}
     */
    protected function billableIds(ParentGuardian $parent, int $businessId): array
    {
        $childIds = $parent->students()
            ->where('business_id', $businessId)
            ->pluck('id');

        // Clinic bills follow the child, not the school currently in session.
        $patientIds = $parent->clinicPatients()->pluck('id');

        return [$childIds, $patientIds];
    }

    protected function emptyFeesResponse($business)
    {
        return response()->json([
            'success' => true,
            'message' => 'Fees loaded successfully.',
            'data' => [
                'fees' => [],
                'summary' => [
                    'currency' => $business->displayCurrency(),
                    'outstanding_balance' => 0,
                    'pending_count' => 0,
                    'paid_count' => 0,
                    'arrears' => 0,
                    'credits' => 0,
                ],
            ],
        ]);
    }

    public function transform(Fee $fee): array
    {
        $invoice = $fee->resolvedInvoiceDocument();

        return [
            'id' => $fee->id,
            'uuid' => $fee->uuid,
            'billing_context' => $fee->billingContext(),
            'currency' => $fee->business?->displayCurrency() ?? 'UGX',
            'fee_type' => $fee->fee_type,
            'amount' => (float) $fee->amount,
            'amount_paid' => (float) $fee->amount_paid,
            'balance' => max($fee->remainingBalance(), 0),
            'arrears' => $fee->arrears(),
            'credit' => $fee->credit(),
            'due_date' => optional($fee->due_date)->toDateString(),
            'payment_status' => $fee->payment_status,
            'payment_method' => $fee->payment_method,
            'payment_date' => optional($fee->payment_date)->toDateString(),
            'receipt_number' => $fee->receipt_number,
            'notes' => $fee->notes,
            'term_label' => $fee->displayTerm() ?: null,
            'external_payment_system' => $fee->external_payment_system,
            'external_student_code' => $fee->external_student_code,
            'collection_method' => $fee->collectionMethod(),
            'collection_method_label' => $fee->collectionMethodLabel(),
            'payment_instructions' => $fee->payment_instructions,
            'student_payment_number' => $fee->studentPaymentNumber(),
            'requires_receipt' => in_array($fee->collectionMethod(), ['cash', 'other', 'school_pay', 'sure_pay'], true),
            'pending_verification' => $fee->payments->contains(
                fn ($payment) => $payment->status === 'pending_verification'
            ),
            'is_payable' => $fee->isPayable(),
            'student' => $fee->student ? [
                'id' => $fee->student->id,
                'full_name' => $fee->student->full_name,
                'student_id' => $fee->student->student_id,
            ] : null,
            'clinic_patient' => $fee->clinicPatient ? [
                'id' => $fee->clinicPatient->id,
                'full_name' => $fee->clinicPatient->full_name,
                'patient_number' => $fee->clinicPatient->patient_number,
            ] : null,
            'term' => $fee->term ? [
                'id' => $fee->term->id,
                'name' => $fee->term->name,
                'academic_year' => $fee->term->academic_year,
            ] : null,
            'invoice' => $invoice ? [
                'id' => $invoice->id,
                'title' => $invoice->title,
                'url' => $invoice->file_url ?? ($invoice->file_path ? asset('storage/'.$invoice->file_path) : null),
                'mime_type' => $invoice->mime_type,
            ] : null,
            'payments' => $fee->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount' => (float) $payment->amount,
                'method' => $payment->method,
                'method_label' => $payment->methodLabel(),
                'status' => $payment->status,
                'receipt_number' => $payment->receipt_number,
                'proof_url' => $payment->proof_url,
                'paid_at' => optional($payment->paid_at)->toIso8601String(),
                'notes' => $payment->notes,
            ])->values(),
        ];
    }
}
