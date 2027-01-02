<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\FeeInvoiceResource;
use App\Http\Resources\FeeStructureResource;
use App\Http\Resources\FeeWaiverResource;
use App\Models\Branch;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\FeeWaiver;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeeController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function structures(Request $request): JsonResponse
    {
        $query = FeeStructure::where('school_id', $this->schoolId($request));

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }
        if ($request->filled('isActive')) {
            $query->where('is_active', filter_var($request->query('isActive'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('academicYear')) {
            $query->where('academic_year', $request->query('academicYear'));
        }

        $structures = $query->orderByDesc('id')->get();

        return $this->success(FeeStructureResource::collection($structures)->resolve(), 'Fee structures retrieved');
    }

    public function storeStructure(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'frequency' => ['required', 'in:monthly,annual,per_term,one_time'],
            'academicYear' => ['nullable', 'string', 'max:20'],
            'classApplicability' => ['required', 'array'],
            'amount' => ['required', 'numeric', 'min:0'],
            'dueDayOfMonth' => ['nullable', 'integer', 'min:1', 'max:31'],
            'lateFineAmount' => ['nullable', 'numeric', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string'],
        ]);

        $structure = FeeStructure::create([
            'school_id' => $this->schoolId($request),
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'category' => (string) $validated['category'],
            'frequency' => $validated['frequency'],
            'academic_year' => $validated['academicYear'] ?? date('Y'),
            'class_applicability' => $validated['classApplicability'],
            'amount' => $validated['amount'],
            'due_day_of_month' => $validated['dueDayOfMonth'] ?? null,
            'late_fine_amount' => $validated['lateFineAmount'] ?? null,
            'is_active' => $validated['isActive'] ?? true,
            'description' => $validated['description'] ?? null,
        ]);

        return $this->success((new FeeStructureResource($structure))->resolve(), 'Fee structure created', 201);
    }

    public function bulkStoreStructures(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.nameBn' => ['nullable', 'string', 'max:255'],
            'items.*.category' => ['required', 'string', 'max:100'],
            'items.*.frequency' => ['required', 'in:monthly,annual,per_term,one_time'],
            'items.*.academicYear' => ['nullable', 'string', 'max:20'],
            'items.*.classApplicability' => ['required', 'array'],
            'items.*.amount' => ['required', 'numeric', 'min:0'],
            'items.*.dueDayOfMonth' => ['nullable', 'integer', 'min:1', 'max:31'],
            'items.*.lateFineAmount' => ['nullable', 'numeric', 'min:0'],
            'items.*.isActive' => ['nullable', 'boolean'],
            'items.*.description' => ['nullable', 'string'],
        ]);

        $created = DB::transaction(function () use ($schoolId, $validated): array {
            $rows = [];
            foreach ($validated['items'] as $item) {
                $rows[] = FeeStructure::create([
                    'school_id' => $schoolId,
                    'name' => $item['name'],
                    'name_bn' => $item['nameBn'] ?? null,
                    'category' => (string) $item['category'],
                    'frequency' => $item['frequency'],
                    'academic_year' => $item['academicYear'] ?? date('Y'),
                    'class_applicability' => $item['classApplicability'],
                    'amount' => $item['amount'],
                    'due_day_of_month' => $item['dueDayOfMonth'] ?? null,
                    'late_fine_amount' => $item['lateFineAmount'] ?? null,
                    'is_active' => $item['isActive'] ?? true,
                    'description' => $item['description'] ?? null,
                ]);
            }

            return $rows;
        });

        return $this->success(FeeStructureResource::collection($created)->resolve(), 'Fee structures created', 201);
    }

    public function updateStructure(Request $request, FeeStructure $feeStructure): JsonResponse
    {
        abort_if($feeStructure->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'string', 'max:100'],
            'frequency' => ['sometimes', 'in:monthly,annual,per_term,one_time'],
            'academicYear' => ['sometimes', 'nullable', 'string', 'max:20'],
            'classApplicability' => ['sometimes', 'array'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'dueDayOfMonth' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:31'],
            'lateFineAmount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'isActive' => ['sometimes', 'boolean'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]);

        $feeStructure->update([
            'name' => $validated['name'] ?? $feeStructure->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $feeStructure->name_bn,
            'category' => isset($validated['category']) ? (string) $validated['category'] : $feeStructure->category,
            'frequency' => $validated['frequency'] ?? $feeStructure->frequency,
            'academic_year' => array_key_exists('academicYear', $validated) ? $validated['academicYear'] : $feeStructure->academic_year,
            'class_applicability' => $validated['classApplicability'] ?? $feeStructure->class_applicability,
            'amount' => $validated['amount'] ?? $feeStructure->amount,
            'due_day_of_month' => array_key_exists('dueDayOfMonth', $validated) ? $validated['dueDayOfMonth'] : $feeStructure->due_day_of_month,
            'late_fine_amount' => array_key_exists('lateFineAmount', $validated) ? $validated['lateFineAmount'] : $feeStructure->late_fine_amount,
            'is_active' => $validated['isActive'] ?? $feeStructure->is_active,
            'description' => array_key_exists('description', $validated) ? $validated['description'] : $feeStructure->description,
        ]);

        return $this->success((new FeeStructureResource($feeStructure))->resolve(), 'Fee structure updated');
    }

    public function toggleStructureStatus(Request $request, FeeStructure $feeStructure): JsonResponse
    {
        abort_if($feeStructure->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'isActive' => ['sometimes', 'boolean'],
        ]);

        $feeStructure->update([
            'is_active' => $validated['isActive'] ?? ! $feeStructure->is_active,
        ]);

        return $this->success(
            (new FeeStructureResource($feeStructure))->resolve(),
            $feeStructure->is_active ? 'Fee structure activated' : 'Fee structure deactivated'
        );
    }

    public function destroyStructure(Request $request, FeeStructure $feeStructure): JsonResponse
    {
        abort_if($feeStructure->school_id !== $this->schoolId($request), 404);
        $feeStructure->delete();

        return $this->success(null, 'Fee structure deleted');
    }

    public function summary(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $fiscalYear = $request->query('fiscalYear', date('Y'));

        $invoices = FeeInvoice::where('school_id', $schoolId);
        if ($request->filled('fiscalYear')) {
            $invoices->where('academic_year', $request->query('fiscalYear'));
        }
        $projected = (float) (clone $invoices)->sum('net_payable');
        $collected = (float) (clone $invoices)->sum('paid_amount');
        $waivers = (float) (clone $invoices)->sum('waiver_discount');

        // Calculate real unpaid due across all active students vs configured FeeStructures
        $studentQuery = \App\Models\Student::with('academicClass')
            ->where('school_id', $schoolId)
            ->where('status', 'active');
        if ($request->filled('fiscalYear')) {
            $studentQuery->where('session_year', $request->query('fiscalYear'));
        }
        $studentsList = $studentQuery->get();

        $structureQuery = FeeStructure::where('school_id', $schoolId)->where('is_active', true);
        if ($request->filled('fiscalYear')) {
            $structureQuery->where('academic_year', $request->query('fiscalYear'));
        }
        $structuresList = $structureQuery->get();

        $sessionsByName = \App\Models\AcademicSession::where('school_id', $schoolId)
            ->get()
            ->keyBy('name');
        $nowMonth = now()->startOfMonth();
        $currentYearInt = (int) date('Y');
        $currentMonthInt = (int) date('n');

        $allInvoices = (clone $invoices)->get()->groupBy('student_id');
        $due = 0.0;
        $defaultersCount = 0;

        foreach ($studentsList as $stu) {
            $className = strtolower(trim((string) ($stu->academicClass?->name ?? '')));
            $stuYear = (string) ($stu->session_year ?? '');

            // Determine how many months have elapsed (due so far) for this student's session
            $sessionModel = $sessionsByName->get($stuYear);
            $sessionStarted = true;
            $elapsedMonths = $currentMonthInt;
            $admittedMonth = null;
            if ($stu->billing_start_month && preg_match('/^(\d{4})-(\d{2})$/', $stu->billing_start_month, $bm)) {
                $admittedMonth = \Illuminate\Support\Carbon::createFromDate((int) $bm[1], (int) $bm[2], 1)->startOfMonth();
            } elseif ($stu->admission_type === 'new_admission') {
                $admittedMonth = ($stu->admission_date ?? $stu->created_at)?->copy()->startOfMonth();
            }

            if ($sessionModel && $sessionModel->start_date) {
                $startMonth = $sessionModel->start_date->copy()->startOfMonth();
                if ($admittedMonth && $admittedMonth->gt($startMonth)) {
                    $startMonth = $admittedMonth;
                }
                $endMonth = $sessionModel->end_date
                    ? $sessionModel->end_date->copy()->startOfMonth()
                    : $sessionModel->start_date->copy()->startOfMonth()->addMonths(11);

                if ($nowMonth->lt($startMonth) || $startMonth->gt($endMonth)) {
                    $sessionStarted = false;
                    $elapsedMonths = 0;
                } elseif ($nowMonth->gt($endMonth)) {
                    $elapsedMonths = min(12, $startMonth->diffInMonths($endMonth) + 1);
                } else {
                    $elapsedMonths = min(12, $startMonth->diffInMonths($nowMonth) + 1);
                }
            } elseif (preg_match('/\d{4}/', $stuYear, $m)) {
                $yr = (int) $m[0];
                $startM = $stu->billingStartMonthForYear($yr);
                if ($yr > $currentYearInt || $startM > 12) {
                    $sessionStarted = false;
                    $elapsedMonths = 0;
                } elseif ($yr < $currentYearInt) {
                    $elapsedMonths = max(0, 12 - $startM + 1);
                } else {
                    $elapsedMonths = max(0, $currentMonthInt - $startM + 1);
                }
            }

            $expected = (float) ($stu->previous_session_due ?? 0);
            if ($sessionStarted) {
                foreach ($structuresList as $fs) {
                    if ($fs->academic_year && $stuYear && (string) $fs->academic_year !== $stuYear) {
                        continue;
                    }
                    $app = array_map(fn ($c) => strtolower(trim((string) $c)), $fs->class_applicability ?? []);
                    if (! in_array('all', $app, true) && ($className === '' || ! in_array($className, $app, true))) {
                        continue;
                    }
                    $amt = (float) $fs->amount;
                    $expected += $fs->frequency === 'monthly' ? ($amt * $elapsedMonths) : $amt;
                }
            }

            $stuInvoices = $allInvoices->get($stu->id, collect());
            $settled = (float) $stuInvoices->sum(fn ($inv) => max(0, (float) $inv->paid_amount + (float) $inv->waiver_discount - (float) $inv->late_fine));
            $stuDue = max(0.0, $expected - $settled);
            if ($stuDue > 0) {
                $due += $stuDue;
                $defaultersCount++;
            }
        }

        $rate = $projected > 0 ? round(($collected / $projected) * 100, 1) : 0.0;

        $channelLabels = [
            'bkash' => ['bKash', 'বিকাশ'],
            'nagad' => ['Nagad', 'নগদ'],
            'bank_transfer' => ['Bank Transfer', 'ব্যাংক ট্রান্সফার'],
            'cash_counter' => ['Cash Counter', 'ক্যাশ কাউন্টার'],
            'card' => ['Card', 'কার্ড'],
        ];

        $channelBreakdown = [];
        foreach ($channelLabels as $channel => [$label, $labelBn]) {
            $amount = (float) FeeInvoice::where('school_id', $schoolId)
                ->where('payment_method', $channel)
                ->sum('paid_amount');
            $channelBreakdown[] = [
                'channel' => $channel,
                'label' => $label,
                'labelBn' => $labelBn,
                'amount' => $amount,
                'percentage' => $collected > 0 ? round(($amount / $collected) * 100, 1) : 0.0,
            ];
        }

        $campusEfficiency = Branch::where('school_id', $schoolId)->get()->map(function (Branch $b) use ($schoolId): array {
            $proj = (float) FeeInvoice::where('school_id', $schoolId)->where('branch_id', $b->id)->sum('net_payable');
            $coll = (float) FeeInvoice::where('school_id', $schoolId)->where('branch_id', $b->id)->sum('paid_amount');

            return [
                'campus' => $b->name,
                'campusBn' => $b->name_bn ?? $b->name,
                'projected' => $proj,
                'collected' => $coll,
                'rate' => $proj > 0 ? round(($coll / $proj) * 100, 1) : 0.0,
            ];
        })->all();

        return $this->success([
            'fiscalYear' => (string) $fiscalYear,
            'totalProjectedRevenue' => $projected,
            'totalCollected' => $collected,
            'totalDue' => $due,
            'totalWaiversDisbursed' => $waivers,
            'collectionEfficiencyRate' => $rate,
            'defaultersCount' => $defaultersCount,
            'channelBreakdown' => $channelBreakdown,
            'campusEfficiency' => $campusEfficiency,
        ], 'Fee financial summary retrieved');
    }

    public function collections(Request $request): JsonResponse
    {
        $query = FeeInvoice::with(['student.academicClass', 'student.section', 'branch'])
            ->where('school_id', $this->schoolId($request));

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('paymentMethod')) {
            $method = (string) $request->query('paymentMethod');
            if ($method === 'mfs') {
                $query->whereIn('payment_method', ['bkash', 'nagad']);
            } else {
                $query->where('payment_method', $method);
            }
        }
        if ($request->filled('academicYear')) {
            $query->where('academic_year', $request->query('academicYear'));
        }
        if ($request->filled('studentId')) {
            $query->where('student_id', $request->query('studentId'));
        }
        if ($request->filled('fromDate')) {
            $query->whereDate('paid_at', '>=', $request->query('fromDate'));
        }
        if ($request->filled('toDate')) {
            $query->whereDate('paid_at', '<=', $request->query('toDate'));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('receipt_number', 'ilike', "%{$search}%")
                    ->orWhereHas('student', function ($sq) use ($search): void {
                        $sq->where('first_name', 'ilike', "%{$search}%")
                            ->orWhere('last_name', 'ilike', "%{$search}%")
                            ->orWhere('roll_number', 'ilike', "%{$search}%")
                            ->orWhere('admission_number', 'ilike', "%{$search}%");
                    });
            });
        }

        $paginator = $query->latest()->paginate((int) $request->query('perPage', 20));

        return $this->paginated($paginator, FeeInvoiceResource::class, 'Fee collections retrieved');
    }

    public function dues(Request $request): JsonResponse
    {
        $paginator = FeeInvoice::with(['student.academicClass', 'student.section', 'branch'])
            ->where('school_id', $this->schoolId($request))
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->orderBy('due_amount', 'desc')
            ->paginate((int) $request->query('perPage', 20));

        return $this->paginated($paginator, FeeInvoiceResource::class, 'Due balances retrieved');
    }

    public function storeInvoice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'studentId' => ['required', 'integer', 'exists:students,id'],
            'branchId' => ['nullable', 'integer', 'exists:branches,id'],
            'academicYear' => ['nullable', 'string', 'max:20'],
            'billingMonth' => ['required', 'string', 'max:255'],
            'billingMonthBn' => ['nullable', 'string', 'max:255'],
            'feeItems' => ['required', 'array', 'min:1'],
            'feeItems.*.title' => ['required', 'string'],
            'feeItems.*.amount' => ['required', 'numeric', 'min:0'],
            'waiverDiscount' => ['nullable', 'numeric', 'min:0'],
            'discountType' => ['nullable', 'in:waiver,reference'],
            'discountReference' => ['nullable', 'string', 'max:150'],
            'lateFine' => ['nullable', 'numeric', 'min:0'],
        ]);

        $totalBill = collect($validated['feeItems'])->sum('amount');
        $waiver = (float) ($validated['waiverDiscount'] ?? 0);
        $lateFine = (float) ($validated['lateFine'] ?? 0);
        $netPayable = max(0, $totalBill - $waiver + $lateFine);

        $invoice = FeeInvoice::create([
            'school_id' => $this->schoolId($request),
            'branch_id' => $validated['branchId'] ?? null,
            'receipt_number' => 'RCP-'.strtoupper(uniqid()),
            'student_id' => $validated['studentId'],
            'academic_year' => $validated['academicYear'] ?? date('Y'),
            'billing_month' => $validated['billingMonth'],
            'billing_month_bn' => $validated['billingMonthBn'] ?? null,
            'fee_items' => $validated['feeItems'],
            'total_bill' => $totalBill,
            'waiver_discount' => $waiver,
            'discount_type' => $waiver > 0 ? ($validated['discountType'] ?? 'waiver') : null,
            'discount_reference' => $waiver > 0 && ($validated['discountType'] ?? 'waiver') === 'reference'
                ? ($validated['discountReference'] ?? null)
                : null,
            'late_fine' => $lateFine,
            'net_payable' => $netPayable,
            'paid_amount' => 0,
            'due_amount' => $netPayable,
            'status' => 'unpaid',
        ]);

        $invoice->load(['student.academicClass', 'student.section', 'branch']);

        return $this->success((new FeeInvoiceResource($invoice))->resolve(), 'Fee invoice created', 201);
    }

    public function payInvoice(Request $request, FeeInvoice $invoice): JsonResponse
    {
        abort_if($invoice->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paymentMethod' => ['required', 'in:bkash,nagad,bank_transfer,cash_counter,card'],
            'bankTransactionId' => ['nullable', 'string', 'max:100'],
        ]);

        $newPaid = min($invoice->net_payable, $invoice->paid_amount + (float) $validated['amount']);
        $newDue = max(0, $invoice->net_payable - $newPaid);
        $status = $newDue <= 0 ? 'paid' : 'partial';

        $invoice->update([
            'paid_amount' => $newPaid,
            'due_amount' => $newDue,
            'status' => $status,
            'payment_method' => $validated['paymentMethod'],
            'bank_transaction_id' => $validated['bankTransactionId'] ?? $invoice->bank_transaction_id,
            'received_by' => $request->user()?->name ?? $invoice->received_by,
            'paid_at' => now(),
        ]);

        $invoice->load(['student.academicClass', 'student.section', 'branch']);

        return $this->success((new FeeInvoiceResource($invoice))->resolve(), 'Payment recorded');
    }

    public function waivers(Request $request): JsonResponse
    {
        $query = FeeWaiver::with(['student.academicClass', 'student.branch'])
            ->where('school_id', $this->schoolId($request));

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $waivers = $query->latest()->get();

        return $this->success(FeeWaiverResource::collection($waivers)->resolve(), 'Fee waivers retrieved');
    }

    public function storeWaiver(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'studentId' => ['required', 'integer', 'exists:students,id'],
            'waiverType' => ['required', 'in:merit,sibling,teacher_child,poor_fund,special'],
            'requestedPercentage' => ['required', 'numeric', 'min:1', 'max:100'],
            'monthlySavingsBDT' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string'],
            'applicantRelation' => ['required', 'string', 'max:100'],
        ]);

        $waiver = FeeWaiver::create([
            'school_id' => $this->schoolId($request),
            'student_id' => $validated['studentId'],
            'waiver_type' => $validated['waiverType'],
            'requested_percentage' => $validated['requestedPercentage'],
            'monthly_savings_bdt' => $validated['monthlySavingsBDT'] ?? 0,
            'reason' => $validated['reason'],
            'applicant_relation' => $validated['applicantRelation'],
            'status' => 'pending',
            'applied_date' => now()->toDateString(),
        ]);

        $waiver->load(['student.academicClass', 'student.branch']);

        return $this->success((new FeeWaiverResource($waiver))->resolve(), 'Waiver application submitted', 201);
    }

    public function reviewWaiver(Request $request, FeeWaiver $waiver): JsonResponse
    {
        abort_if($waiver->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ]);

        $waiver->update([
            'status' => $validated['status'],
            'reviewed_by' => $request->user()?->name ?? 'School Owner',
        ]);

        $waiver->load(['student.academicClass', 'student.branch']);

        return $this->success((new FeeWaiverResource($waiver))->resolve(), "Waiver {$validated['status']}");
    }
}
