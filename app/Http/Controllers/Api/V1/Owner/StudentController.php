<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\AcademicClass;
use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $query = Student::with(['academicClass', 'section'])
            ->where('school_id', $this->schoolId($request));

        if ($request->filled('sessionYear')) {
            $query->where('session_year', $request->query('sessionYear'));
        }
        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }
        if ($request->filled('sectionId')) {
            $query->where('section_id', $request->query('sectionId'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('first_name', 'ilike', "%{$search}%")
                    ->orWhere('last_name', 'ilike', "%{$search}%")
                    ->orWhere('admission_number', 'ilike', "%{$search}%")
                    ->orWhere('roll_number', 'ilike', "%{$search}%")
                    ->orWhere('guardian_phone', 'ilike', "%{$search}%");
            });
        }

        $perPage = (int) $request->query('perPage', 20);
        $paginator = $query->orderBy('class_id')->orderBy('roll_number')->paginate($perPage);

        if (filter_var($request->query('withPromotionMeta', false), FILTER_VALIDATE_BOOLEAN)) {
            $schoolId = $this->schoolId($request);
            $studentIds = $paginator->getCollection()->pluck('id');
            if ($studentIds->isNotEmpty()) {
                $results = ExamResult::where('school_id', $schoolId)
                    ->whereIn('student_id', $studentIds)
                    ->orderByDesc('id')
                    ->get()
                    ->groupBy('student_id');

                $examsById = Exam::where('school_id', $schoolId)
                    ->get()
                    ->keyBy('id');

                foreach ($paginator->getCollection() as $stu) {
                    $stuResults = $results->get($stu->id, collect());
                    $match = $stuResults->first(function (ExamResult $r) use ($examsById, $stu): bool {
                        $ex = $examsById->get($r->exam_id);
                        if (! $ex || ($stu->session_year && $ex->session !== $stu->session_year)) {
                            return false;
                        }
                        $term = strtolower((string) $ex->term);
                        return str_contains($term, 'annual') || str_contains($term, 'final');
                    }) ?? $stuResults->first(function (ExamResult $r) use ($examsById, $stu): bool {
                        $ex = $examsById->get($r->exam_id);
                        return $ex && (! $stu->session_year || $ex->session === $stu->session_year);
                    }) ?? $stuResults->first();

                    $stu->setAttribute('exam_total_marks', $match?->total_marks !== null ? (float) $match->total_marks : null);
                    $stu->setAttribute('exam_merit_rank', $match?->merit_rank);
                    $stu->setAttribute(
                        'suggested_new_roll',
                        ($match && $match->merit_rank)
                            ? str_pad((string) $match->merit_rank, 2, '0', STR_PAD_LEFT)
                            : $stu->roll_number
                    );
                }
            }
        }

        return $this->paginated($paginator, StudentResource::class, 'Students retrieved');
    }

    /**
     * Generate unique Student ID in format: STD + YY + 0001.
     */
    private function generateAdmissionNumber(int $schoolId): string
    {
        $prefix = 'STD'.now()->format('y');
        $sequence = Student::where('school_id', $schoolId)->count() + 1;

        do {
            $admissionNumber = $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $exists = Student::where('school_id', $schoolId)
                ->where('admission_number', $admissionNumber)
                ->exists();
            $sequence++;
        } while ($exists);

        return $admissionNumber;
    }

    /**
     * Generate next roll number for a new admission.
     * Reserves roll slots 1..N for unpromoted students in the feeder (previous) class
     * so new admissions start after expected promoted students, and fills gaps once
     * feeder promotion is complete.
     */
    private function generateNextRollNumber(int $schoolId, int $classId, int $sectionId, string $sessionYear): string
    {
        $existingRolls = Student::where('school_id', $schoolId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('session_year', $sessionYear)
            ->where('status', 'active')
            ->pluck('roll_number');

        $usedInts = [];
        $maxRoll = 0;
        foreach ($existingRolls as $roll) {
            if (is_numeric($roll)) {
                $val = (int) $roll;
                if ($val > 0) {
                    $usedInts[$val] = true;
                    $maxRoll = max($maxRoll, $val);
                }
            }
        }

        // Check expected unpromoted students from the feeder (previous) class
        $reservedCount = 0;
        $targetClass = AcademicClass::find($classId);
        $targetSection = ClassSection::find($sectionId);

        if ($targetClass) {
            $feederClass = AcademicClass::where('school_id', $schoolId)
                ->where('numeric_order', '<', $targetClass->numeric_order)
                ->orderByDesc('numeric_order')
                ->first();

            if ($feederClass) {
                $feederQuery = Student::where('school_id', $schoolId)
                    ->where('class_id', $feederClass->id)
                    ->where('session_year', '<', $sessionYear)
                    ->where('status', 'active');

                if ($targetSection) {
                    $matchingFeederSection = ClassSection::where('school_id', $schoolId)
                        ->where('class_id', $feederClass->id)
                        ->where('name', $targetSection->name)
                        ->first();
                    if ($matchingFeederSection) {
                        $feederQuery->where('section_id', $matchingFeederSection->id);
                    }
                }

                $reservedCount = $feederQuery->count();
            }
        }

        // If feeder students are still pending promotion, reserve 1..reservedCount
        if ($reservedCount > 0) {
            $next = max($reservedCount, $maxRoll) + 1;
            return str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        }

        // Otherwise (no pending feeder students), fill the lowest available roll gap
        $candidate = 1;
        while (isset($usedInts[$candidate])) {
            $candidate++;
        }

        return str_pad((string) $candidate, 2, '0', STR_PAD_LEFT);
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'admissionNumber' => ['nullable', 'string', 'max:50'],
            'rollNumber' => ['nullable', 'string', 'max:30'],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'fullNameBn' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', 'in:male,female,other'],
            'dateOfBirth' => ['required', 'date'],
            'religion' => ['nullable', 'string', 'max:50'],
            'bloodGroup' => ['nullable', 'string', 'max:10'],
            'birthRegistrationNumber' => ['nullable', 'string', 'max:100'],
            'photoUrl' => ['nullable', 'string'],
            'sessionYear' => ['nullable', 'string', 'max:20'],
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['required', 'integer', 'exists:class_sections,id'],
            'branchId' => ['nullable', 'integer', 'exists:branches,id'],
            'groupStream' => ['nullable', 'string', 'max:100'],
            'previousSchool' => ['nullable', 'string', 'max:255'],
            'previousSessionDue' => ['nullable', 'numeric', 'min:0'],
            'admissionType' => ['nullable', 'in:regular_promoted,new_admission'],
            'admissionDate' => ['nullable', 'date'],
            'billingStartMonth' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'parents' => ['nullable', 'array'],
            'guardianName' => ['required', 'string', 'max:255'],
            'guardianPhone' => ['required', 'string', 'max:30'],
            'presentAddress' => ['nullable', 'array'],
            'permanentAddress' => ['nullable', 'array'],
            'medicalNotes' => ['nullable', 'string'],
            'emergencyContactPhone' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'in:active,inactive,graduated,transferred'],
            'initialPayment' => ['nullable', 'array'],
            'initialPayment.includeAdmissionFee' => ['nullable', 'boolean'],
            'initialPayment.admissionFeeAmount' => ['nullable', 'numeric', 'min:0'],
            'initialPayment.includeCurrentMonthFee' => ['nullable', 'boolean'],
            'initialPayment.currentMonthFeeAmount' => ['nullable', 'numeric', 'min:0'],
            'initialPayment.waiverDiscount' => ['nullable', 'numeric', 'min:0'],
            'initialPayment.paymentMethod' => ['nullable', 'in:cash_counter,bkash,nagad,bank_transfer,card'],
            'initialPayment.bankTransactionId' => ['nullable', 'string', 'max:100'],
        ]);

        $sessionYear = $validated['sessionYear'] ?? date('Y');
        $rollNumber = ! empty($validated['rollNumber'])
            ? $validated['rollNumber']
            : $this->generateNextRollNumber($schoolId, (int) $validated['classId'], (int) $validated['sectionId'], $sessionYear);

        $admissionDateStr = $validated['admissionDate'] ?? now()->toDateString();

        [$student, $initialInvoice] = DB::transaction(function () use ($request, $validated, $schoolId, $sessionYear, $rollNumber, $admissionDateStr) {
            $student = Student::create([
                'school_id' => $schoolId,
                'branch_id' => $validated['branchId'] ?? null,
                'admission_number' => $this->generateAdmissionNumber($schoolId),
                'roll_number' => $rollNumber,
                'first_name' => $validated['firstName'],
                'last_name' => $validated['lastName'],
                'full_name_bn' => $validated['fullNameBn'] ?? null,
                'gender' => $validated['gender'],
                'date_of_birth' => $validated['dateOfBirth'],
                'religion' => $validated['religion'] ?? null,
                'blood_group' => $validated['bloodGroup'] ?? null,
                'birth_registration_number' => $validated['birthRegistrationNumber'] ?? null,
                'photo_url' => $validated['photoUrl'] ?? null,
                'session_year' => $sessionYear,
                'class_id' => $validated['classId'],
                'section_id' => $validated['sectionId'],
                'group_stream' => $validated['groupStream'] ?? null,
                'previous_school' => $validated['previousSchool'] ?? null,
                'previous_session_due' => $validated['previousSessionDue'] ?? 0,
                'admission_type' => $validated['admissionType'] ?? 'new_admission',
                'admission_date' => $admissionDateStr,
                'billing_start_month' => $validated['billingStartMonth'] ?? null,
                'parents' => $validated['parents'] ?? null,
                'guardian_name' => $validated['guardianName'],
                'guardian_phone' => $validated['guardianPhone'],
                'present_address' => $validated['presentAddress'] ?? null,
                'permanent_address' => $validated['permanentAddress'] ?? null,
                'medical_notes' => $validated['medicalNotes'] ?? null,
                'emergency_contact_phone' => $validated['emergencyContactPhone'] ?? null,
                'status' => $validated['status'] ?? 'active',
            ]);

            $invoice = null;
            $initPay = $validated['initialPayment'] ?? null;
            if (is_array($initPay)) {
                $feeItems = [];
                if (! empty($initPay['includeAdmissionFee']) && (float) ($initPay['admissionFeeAmount'] ?? 0) > 0) {
                    $feeItems[] = [
                        'title' => 'Admission Fee',
                        'amount' => (float) $initPay['admissionFeeAmount'],
                    ];
                }
                $admitCarbon = Carbon::parse($admissionDateStr);
                $monthEn = $admitCarbon->format('F');
                $includeMonth = ! empty($initPay['includeCurrentMonthFee']) && (float) ($initPay['currentMonthFeeAmount'] ?? 0) > 0;
                if ($includeMonth) {
                    $feeItems[] = [
                        'title' => "{$monthEn} {$sessionYear} Tuition Fee",
                        'amount' => (float) $initPay['currentMonthFeeAmount'],
                    ];
                }

                if ($feeItems !== []) {
                    $totalBill = collect($feeItems)->sum('amount');
                    $waiver = min($totalBill, (float) ($initPay['waiverDiscount'] ?? 0));
                    $netPayable = max(0, $totalBill - $waiver);

                    $invoice = FeeInvoice::create([
                        'school_id' => $schoolId,
                        'branch_id' => $validated['branchId'] ?? null,
                        'receipt_number' => 'RCP-' . strtoupper(uniqid()),
                        'student_id' => $student->id,
                        'academic_year' => $sessionYear,
                        'billing_month' => $includeMonth ? "{$monthEn} {$sessionYear}" : "Admission {$sessionYear}",
                        'fee_items' => $feeItems,
                        'total_bill' => $totalBill,
                        'waiver_discount' => $waiver,
                        'discount_type' => $waiver > 0 ? 'waiver' : null,
                        'late_fine' => 0,
                        'net_payable' => $netPayable,
                        'paid_amount' => $netPayable,
                        'due_amount' => 0,
                        'status' => 'paid',
                        'payment_method' => $initPay['paymentMethod'] ?? 'cash_counter',
                        'bank_transaction_id' => $initPay['bankTransactionId'] ?? null,
                        'received_by' => $request->user()?->name,
                        'paid_at' => now(),
                    ]);
                }
            }

            return [$student, $invoice];
        });

        $student->load(['academicClass', 'section', 'academicHistory']);
        $payload = (new StudentResource($student))->resolve();
        if ($initialInvoice) {
            $payload['initialInvoiceId'] = (string) $initialInvoice->id;
            $payload['initialReceiptNumber'] = $initialInvoice->receipt_number;
        }

        return $this->success($payload, 'Student created', 201);
    }

    public function show(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);
        $student->load(['academicClass', 'section', 'academicHistory']);

        return $this->success((new StudentResource($student))->resolve(), 'Student retrieved');
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'rollNumber' => ['sometimes', 'string', 'max:30'],
            'firstName' => ['sometimes', 'string', 'max:100'],
            'lastName' => ['sometimes', 'string', 'max:100'],
            'fullNameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gender' => ['sometimes', 'in:male,female,other'],
            'dateOfBirth' => ['sometimes', 'date'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:50'],
            'bloodGroup' => ['sometimes', 'nullable', 'string', 'max:10'],
            'birthRegistrationNumber' => ['sometimes', 'nullable', 'string', 'max:100'],
            'photoUrl' => ['sometimes', 'nullable', 'string'],
            'sessionYear' => ['sometimes', 'nullable', 'string', 'max:20'],
            'classId' => ['sometimes', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['sometimes', 'integer', 'exists:class_sections,id'],
            'branchId' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'groupStream' => ['sometimes', 'nullable', 'string', 'max:100'],
            'previousSchool' => ['sometimes', 'nullable', 'string', 'max:255'],
            'previousSessionDue' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'admissionType' => ['sometimes', 'nullable', 'in:regular_promoted,new_admission'],
            'admissionDate' => ['sometimes', 'nullable', 'date'],
            'billingStartMonth' => ['sometimes', 'nullable', 'regex:/^\d{4}-\d{2}$/'],
            'guardianName' => ['sometimes', 'string', 'max:255'],
            'guardianPhone' => ['sometimes', 'string', 'max:30'],
            'status' => ['sometimes', 'in:active,inactive,graduated,transferred'],
            'parents' => ['sometimes', 'nullable', 'array'],
            'presentAddress' => ['sometimes', 'nullable', 'array'],
            'permanentAddress' => ['sometimes', 'nullable', 'array'],
            'medicalNotes' => ['sometimes', 'nullable', 'string'],
            'emergencyContactPhone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        $student->update([
            'roll_number' => $validated['rollNumber'] ?? $student->roll_number,
            'first_name' => $validated['firstName'] ?? $student->first_name,
            'last_name' => $validated['lastName'] ?? $student->last_name,
            'full_name_bn' => array_key_exists('fullNameBn', $validated) ? $validated['fullNameBn'] : $student->full_name_bn,
            'gender' => $validated['gender'] ?? $student->gender,
            'date_of_birth' => $validated['dateOfBirth'] ?? $student->date_of_birth,
            'religion' => array_key_exists('religion', $validated) ? $validated['religion'] : $student->religion,
            'blood_group' => array_key_exists('bloodGroup', $validated) ? $validated['bloodGroup'] : $student->blood_group,
            'birth_registration_number' => array_key_exists('birthRegistrationNumber', $validated) ? $validated['birthRegistrationNumber'] : $student->birth_registration_number,
            'photo_url' => array_key_exists('photoUrl', $validated) ? $validated['photoUrl'] : $student->photo_url,
            'session_year' => $validated['sessionYear'] ?? $student->session_year,
            'class_id' => $validated['classId'] ?? $student->class_id,
            'section_id' => $validated['sectionId'] ?? $student->section_id,
            'branch_id' => array_key_exists('branchId', $validated) ? $validated['branchId'] : $student->branch_id,
            'group_stream' => array_key_exists('groupStream', $validated) ? $validated['groupStream'] : $student->group_stream,
            'previous_school' => array_key_exists('previousSchool', $validated) ? $validated['previousSchool'] : $student->previous_school,
            'previous_session_due' => $validated['previousSessionDue'] ?? $student->previous_session_due,
            'admission_type' => $validated['admissionType'] ?? $student->admission_type,
            'admission_date' => array_key_exists('admissionDate', $validated) ? $validated['admissionDate'] : $student->admission_date,
            'billing_start_month' => array_key_exists('billingStartMonth', $validated) ? $validated['billingStartMonth'] : $student->billing_start_month,
            'guardian_name' => $validated['guardianName'] ?? $student->guardian_name,
            'guardian_phone' => $validated['guardianPhone'] ?? $student->guardian_phone,
            'status' => $validated['status'] ?? $student->status,
            'parents' => array_key_exists('parents', $validated) ? $validated['parents'] : $student->parents,
            'present_address' => array_key_exists('presentAddress', $validated) ? $validated['presentAddress'] : $student->present_address,
            'permanent_address' => array_key_exists('permanentAddress', $validated) ? $validated['permanentAddress'] : $student->permanent_address,
            'medical_notes' => array_key_exists('medicalNotes', $validated) ? $validated['medicalNotes'] : $student->medical_notes,
            'emergency_contact_phone' => array_key_exists('emergencyContactPhone', $validated) ? $validated['emergencyContactPhone'] : $student->emergency_contact_phone,
        ]);

        $student->load(['academicClass', 'section', 'academicHistory']);

        return $this->success((new StudentResource($student))->resolve(), 'Student updated');
    }

    public function updateStatus(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'status' => ['sometimes', 'in:active,inactive,graduated,transferred'],
        ]);

        $nextStatus = $validated['status'] ?? ($student->status === 'active' ? 'inactive' : 'active');
        $student->update(['status' => $nextStatus]);

        $student->load(['academicClass', 'section', 'academicHistory']);

        return $this->success((new StudentResource($student))->resolve(), 'Student status updated');
    }

    public function destroy(Request $request, Student $student): JsonResponse
    {
        abort_if($student->school_id !== $this->schoolId($request), 404);
        $student->delete();

        return $this->success(null, 'Student deleted');
    }

    public function promote(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'targetSessionYear' => ['required', 'string', 'max:20'],
            'candidates' => ['required', 'array', 'min:1'],
            'candidates.*.studentId' => ['required', 'integer', 'exists:students,id'],
            'candidates.*.action' => ['required', 'in:promote,retain,graduate,transfer'],
            'candidates.*.targetClassId' => ['required_if:candidates.*.action,promote,retain', 'nullable', 'integer', 'exists:academic_classes,id'],
            'candidates.*.targetSectionId' => ['required_if:candidates.*.action,promote,retain', 'nullable', 'integer', 'exists:class_sections,id'],
            'candidates.*.targetRoll' => ['nullable', 'string', 'max:30'],
            'candidates.*.gpa' => ['nullable', 'numeric'],
            'candidates.*.annualMarks' => ['nullable', 'numeric'],
            'candidates.*.unpaidDues' => ['nullable', 'numeric'],
        ]);

        $affectedTargets = [];
        $processed = DB::transaction(function () use ($schoolId, $validated, &$affectedTargets): int {
            $count = 0;
            $statusMap = [
                'promote' => 'promoted',
                'retain' => 'retained',
                'graduate' => 'graduated',
                'transfer' => 'transferred',
            ];

            foreach ($validated['candidates'] as $candidate) {
                $student = Student::with(['academicClass', 'section'])
                    ->where('school_id', $schoolId)
                    ->findOrFail($candidate['studentId']);

                StudentAcademicRecord::create([
                    'student_id' => $student->id,
                    'academic_year' => $student->session_year ?? date('Y'),
                    'class_name' => $student->academicClass?->name ?? '',
                    'section_name' => $student->section?->name ?? '',
                    'roll_number' => $student->roll_number,
                    'gpa' => $candidate['gpa'] ?? null,
                    'total_marks' => $candidate['annualMarks'] ?? null,
                    'result_status' => $statusMap[$candidate['action']],
                    'previous_due' => $candidate['unpaidDues'] ?? 0,
                    'promoted_at' => now(),
                ]);

                if (in_array($candidate['action'], ['graduate', 'transfer'], true)) {
                    $student->update([
                        'status' => $statusMap[$candidate['action']],
                    ]);
                } else {
                    $targetClassId = (int) ($candidate['targetClassId'] ?? $student->class_id);
                    $targetSectionId = (int) ($candidate['targetSectionId'] ?? $student->section_id);
                    $targetRoll = $candidate['targetRoll'] ?? $student->roll_number;

                    $student->update([
                        'session_year' => $validated['targetSessionYear'],
                        'class_id' => $targetClassId,
                        'section_id' => $targetSectionId,
                        'roll_number' => $targetRoll,
                        'previous_session_due' => $candidate['unpaidDues'] ?? $student->previous_session_due,
                        'admission_type' => 'regular_promoted',
                    ]);

                    $key = "{$targetClassId}_{$targetSectionId}";
                    $affectedTargets[$key] = ['classId' => $targetClassId, 'sectionId' => $targetSectionId];
                }

                $count++;
            }

            // Ensure no new_admission student collides with promoted rolls in target sections
            foreach ($affectedTargets as $target) {
                $this->resequenceSectionRolls(
                    $schoolId,
                    $target['classId'],
                    $target['sectionId'],
                    $validated['targetSessionYear'],
                    false
                );
            }

            return $count;
        });

        return $this->success(['promotedCount' => $processed], 'Students promoted successfully');
    }

    /**
     * Return a single student's past-session unpaid dues and suggested next grade/section/roll.
     */
    public function promotionSummary(Request $request, Student $student): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($student->school_id !== $schoolId, 404);

        $student->load(['academicClass', 'section']);
        $targetSessionYear = (string) $request->query('targetSessionYear', (string) ((int) date('Y') + 1));

        // 1. Calculate unpaid dues for student's current session
        $stuYear = (string) ($student->session_year ?? date('Y'));
        $stuInvoices = FeeInvoice::where('school_id', $schoolId)
            ->where('student_id', $student->id)
            ->where('academic_year', $stuYear)
            ->get();

        $partialDue = (float) $stuInvoices
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->sum('due_amount');

        $unpaidDue = 0.0;
        $breakdown = [];
        if ($partialDue > 0) {
            $breakdown[] = [
                'label' => "Partial Invoice Balance ({$stuYear})",
                'amount' => $partialDue,
            ];
        }

        $currentYearInt = (int) date('Y');
        $currentMonthInt = (int) date('n');
        $stuYearInt = is_numeric($stuYear) ? (int) $stuYear : $currentYearInt;

        if ($stuYearInt <= $currentYearInt) {
            $maxMonth = ($stuYearInt === $currentYearInt) ? $currentMonthInt : 12;
            $monthNames = [
                1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
                5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
                9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
            ];
            $paidText = strtolower(
                $stuInvoices->map(function ($inv): string {
                    $itemTitles = collect($inv->fee_items ?? [])->pluck('title')->implode(' ');
                    return trim((string) ($inv->billing_month ?? '') . ' ' . $itemTitles);
                })->implode(' | ')
            );
            $className = strtolower(trim($student->academicClass?->name ?? ''));

            $structures = FeeStructure::where('school_id', $schoolId)
                ->where('is_active', true)
                ->where('academic_year', $stuYear)
                ->get();

            foreach ($structures as $fs) {
                $applicable = array_map(fn ($v) => strtolower(trim((string) $v)), $fs->class_applicability ?? []);
                if (! in_array('all', $applicable, true) && ! in_array($className, $applicable, true)) {
                    continue;
                }
                $freq = strtolower((string) ($fs->frequency ?? 'monthly'));
                $catName = strtolower(trim((string) ($fs->category ?? '')));
                $feeName = strtolower(trim((string) ($fs->name ?? '')));
                $amount = (float) $fs->amount;

                if ($freq === 'monthly') {
                    $unpaidMonths = [];
                    $startM = $student->billingStartMonthForYear($stuYearInt);
                    for ($m = $startM; $m <= $maxMonth; $m++) {
                        $mLower = strtolower($monthNames[$m]);
                        $isPaid = str_contains($paidText, "{$mLower} {$stuYear}")
                            || str_contains($paidText, $mLower);
                        if (! $isPaid) {
                            $unpaidDue += $amount;
                            $unpaidMonths[] = $monthNames[$m];
                        }
                    }
                    if (count($unpaidMonths) > 0) {
                        $breakdown[] = [
                            'label' => ($fs->name ?? 'Tuition Fee') . ' (' . count($unpaidMonths) . ' mo)',
                            'amount' => $amount * count($unpaidMonths),
                        ];
                    }
                } elseif (
                    ($feeName !== '' && ! str_contains($paidText, $feeName)) ||
                    ($feeName === '' && $catName !== '' && ! is_numeric($catName) && ! str_contains($paidText, $catName))
                ) {
                    $unpaidDue += $amount;
                    $breakdown[] = [
                        'label' => (string) ($fs->name ?? $fs->category),
                        'amount' => $amount,
                    ];
                }
            }
        }

        $totalPastDue = $partialDue + $unpaidDue + (float) ($student->previous_session_due ?? 0);
        if ((float) ($student->previous_session_due ?? 0) > 0) {
            $breakdown[] = [
                'label' => 'Carried Forward Arrears',
                'amount' => (float) $student->previous_session_due,
            ];
        }

        // 2. Suggest next class & section
        $currentOrder = (int) ($student->academicClass?->numeric_order ?? 0);
        $nextClass = AcademicClass::where('school_id', $schoolId)
            ->where('is_active', true)
            ->where('numeric_order', '>', $currentOrder)
            ->orderBy('numeric_order')
            ->first();

        $nextSection = null;
        if ($nextClass) {
            $nextSection = ClassSection::where('school_id', $schoolId)
                ->where('class_id', $nextClass->id)
                ->where('is_active', true)
                ->when($student->section?->name, fn ($q) => $q->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', [$student->section->name]))
                ->orderBy('name')
                ->first();
        }

        // 3. Suggest roll from latest exam merit rank in student's current session, or current roll
        $suggestedRoll = $student->roll_number;
        $sessionExams = Exam::where('school_id', $schoolId)
            ->where('session', $stuYear)
            ->orderByDesc('id')
            ->get();
        $preferredExam = $sessionExams->first(function (Exam $ex): bool {
            $term = strtolower((string) $ex->term);
            return str_contains($term, 'annual') || str_contains($term, 'final');
        }) ?? $sessionExams->first();

        $examResult = $preferredExam
            ? ExamResult::where('school_id', $schoolId)
                ->where('exam_id', $preferredExam->id)
                ->where('student_id', $student->id)
                ->first()
            : ExamResult::where('school_id', $schoolId)
                ->where('student_id', $student->id)
                ->latest('id')
                ->first();

        if ($examResult && $examResult->merit_rank) {
            $suggestedRoll = str_pad((string) $examResult->merit_rank, 2, '0', STR_PAD_LEFT);
        }

        // 4. Suggest session/admission fee for target class & target session
        $sessionFee = 0.0;
        if ($nextClass) {
            $nextClassName = strtolower(trim($nextClass->name));
            $targetStructures = FeeStructure::where('school_id', $schoolId)
                ->where('is_active', true)
                ->where('academic_year', $targetSessionYear)
                ->get();

            foreach ($targetStructures as $ts) {
                $applicable = array_map(fn ($v) => strtolower(trim((string) $v)), $ts->class_applicability ?? []);
                if (! in_array('all', $applicable, true) && ! in_array($nextClassName, $applicable, true)) {
                    continue;
                }
                $label = strtolower((string) ($ts->category ?? '') . ' ' . ($ts->name ?? ''));
                if (str_contains($label, 'session') || str_contains($label, 'admission')) {
                    $sessionFee += (float) $ts->amount;
                }
            }
            if ($sessionFee <= 0 && (float) ($nextClass->admission_fee_default ?? 0) > 0) {
                $sessionFee = (float) $nextClass->admission_fee_default;
            }
        }

        return $this->success([
            'studentId' => (string) $student->id,
            'totalPastDue' => $totalPastDue,
            'unpaidBreakdown' => $breakdown,
            'suggestedClassId' => $nextClass ? (string) $nextClass->id : null,
            'suggestedSectionId' => $nextSection ? (string) $nextSection->id : null,
            'suggestedRoll' => $suggestedRoll,
            'suggestedSessionFee' => $sessionFee,
        ], 'Student promotion summary retrieved');
    }

    /**
     * Return promotion candidates sorted by latest annual/final exam merit position.
     */
    public function promotionCandidates(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $validated = $request->validate([
            'sourceSessionYear' => ['required', 'string', 'max:20'],
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['nullable', 'integer', 'exists:class_sections,id'],
        ]);

        $students = Student::with(['academicClass', 'section'])
            ->where('school_id', $schoolId)
            ->where('session_year', $validated['sourceSessionYear'])
            ->where('class_id', $validated['classId'])
            ->where('status', 'active')
            ->when(! empty($validated['sectionId']), fn ($q) => $q->where('section_id', $validated['sectionId']))
            ->get();

        // Find latest exam in that session targeting this class
        $exams = Exam::where('school_id', $schoolId)
            ->where('session', $validated['sourceSessionYear'])
            ->orderByDesc('id')
            ->get();

        $selectedExam = $exams->first(function (Exam $ex) use ($validated): bool {
            $ids = array_map('strval', $ex->target_class_ids ?? []);
            if (! in_array((string) $validated['classId'], $ids, true)) {
                return false;
            }
            $term = strtolower((string) $ex->term);
            return str_contains($term, 'annual') || str_contains($term, 'final');
        }) ?? $exams->first(function (Exam $ex) use ($validated): bool {
            $ids = array_map('strval', $ex->target_class_ids ?? []);
            return in_array((string) $validated['classId'], $ids, true);
        });

        $resultsByStudent = $selectedExam
            ? ExamResult::where('exam_id', $selectedExam->id)
                ->whereIn('student_id', $students->pluck('id'))
                ->get()
                ->keyBy('student_id')
            : collect();

        $sorted = $students->sort(function (Student $a, Student $b) use ($resultsByStudent): int {
            $ra = $resultsByStudent->get($a->id);
            $rb = $resultsByStudent->get($b->id);

            $ma = $ra?->merit_rank ?? PHP_INT_MAX;
            $mb = $rb?->merit_rank ?? PHP_INT_MAX;
            if ($ma !== $mb) {
                return $ma <=> $mb;
            }

            $ga = (float) ($ra?->gpa ?? -1);
            $gb = (float) ($rb?->gpa ?? -1);
            if ($ga !== $gb) {
                return $gb <=> $ga;
            }

            $ta = (float) ($ra?->total_marks ?? -1);
            $tb = (float) ($rb?->total_marks ?? -1);
            if ($ta !== $tb) {
                return $tb <=> $ta;
            }

            return strnatcmp((string) $a->roll_number, (string) $b->roll_number);
        })->values();

        $candidates = $sorted->map(function (Student $s, int $idx) use ($resultsByStudent): array {
            $res = $resultsByStudent->get($s->id);
            return [
                'studentId' => (string) $s->id,
                'admissionNumber' => $s->admission_number,
                'name' => trim("{$s->first_name} {$s->last_name}"),
                'nameBn' => $s->full_name_bn,
                'currentRoll' => $s->roll_number,
                'classId' => (string) $s->class_id,
                'className' => $s->academicClass?->name ?? '',
                'sectionId' => (string) $s->section_id,
                'sectionName' => $s->section?->name ?? '',
                'meritPosition' => $res?->merit_rank,
                'gpa' => $res?->gpa !== null ? (float) $res->gpa : null,
                'totalMarks' => $res?->total_marks !== null ? (float) $res->total_marks : null,
                'grade' => $res?->grade,
                'resultStatus' => ($res && $res->is_passed !== null) ? ($res->is_passed ? 'passed' : 'failed') : 'pending',
                'suggestedRoll' => str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT),
            ];
        })->all();

        return $this->success([
            'examTitle' => $selectedExam?->title,
            'candidates' => $candidates,
        ], 'Promotion candidates retrieved');
    }

    /**
     * Re-sequence / fill empty roll gaps in a target class/section/session using new_admission students.
     */
    public function resequenceRolls(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $validated = $request->validate([
            'sessionYear' => ['required', 'string', 'max:20'],
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['nullable', 'integer', 'exists:class_sections,id'],
        ]);

        $sectionIds = ! empty($validated['sectionId'])
            ? [(int) $validated['sectionId']]
            : ClassSection::where('school_id', $schoolId)
                ->where('class_id', $validated['classId'])
                ->pluck('id')
                ->all();

        $updatedCount = DB::transaction(function () use ($schoolId, $validated, $sectionIds): int {
            $count = 0;
            foreach ($sectionIds as $secId) {
                $count += $this->resequenceSectionRolls(
                    $schoolId,
                    (int) $validated['classId'],
                    (int) $secId,
                    $validated['sessionYear'],
                    true
                );
            }
            return $count;
        });

        return $this->success(['updatedCount' => $updatedCount], 'Class rolls re-sequenced successfully');
    }

    private function resequenceSectionRolls(
        int $schoolId,
        int $classId,
        int $sectionId,
        string $sessionYear,
        bool $fillGaps
    ): int {
        $students = Student::where('school_id', $schoolId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('session_year', $sessionYear)
            ->where('status', 'active')
            ->orderBy('id')
            ->get();

        $promoted = $students->where('admission_type', 'regular_promoted');
        $newAdmissions = $students->where('admission_type', 'new_admission');

        $occupied = [];
        $maxPromotedRoll = 0;
        foreach ($promoted as $stu) {
            if (is_numeric($stu->roll_number)) {
                $val = (int) $stu->roll_number;
                if ($val > 0) {
                    $occupied[$val] = true;
                    $maxPromotedRoll = max($maxPromotedRoll, $val);
                }
            }
        }

        $updated = 0;
        if ($fillGaps) {
            // Fill any empty slots (1, 2, 3...) not occupied by promoted students
            $cursor = 1;
            foreach ($newAdmissions as $stu) {
                while (isset($occupied[$cursor])) {
                    $cursor++;
                }
                $newRoll = str_pad((string) $cursor, 2, '0', STR_PAD_LEFT);
                $occupied[$cursor] = true;
                if ($stu->roll_number !== $newRoll) {
                    $stu->update(['roll_number' => $newRoll]);
                    $updated++;
                }
                $cursor++;
            }
        } else {
            // Only shift new_admission students whose current roll collides with a promoted roll
            $nextAfter = max($maxPromotedRoll, 0) + 1;
            foreach ($newAdmissions as $stu) {
                $cur = is_numeric($stu->roll_number) ? (int) $stu->roll_number : 0;
                if ($cur > 0 && isset($occupied[$cur])) {
                    while (isset($occupied[$nextAfter])) {
                        $nextAfter++;
                    }
                    $newRoll = str_pad((string) $nextAfter, 2, '0', STR_PAD_LEFT);
                    $occupied[$nextAfter] = true;
                    $stu->update(['roll_number' => $newRoll]);
                    $updated++;
                    $nextAfter++;
                } elseif ($cur > 0) {
                    $occupied[$cur] = true;
                }
            }
        }

        return $updated;
    }
}
