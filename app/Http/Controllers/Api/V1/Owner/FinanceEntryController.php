<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\FinanceEntryResource;
use App\Models\FinanceEntry;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceEntryController extends Controller
{
    use ApiResponse, ResolvesSchool;

    private function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }
        if ($request->filled('academicYear')) {
            $query->where('academic_year', (string) $request->query('academicYear'));
        }
        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }
        if ($request->filled('paymentMethod')) {
            $method = (string) $request->query('paymentMethod');
            if ($method === 'mfs') {
                $query->whereIn('payment_method', ['bkash', 'nagad']);
            } else {
                $query->where('payment_method', $method);
            }
        }
        if ($request->filled('fromDate')) {
            $query->whereDate('entry_date', '>=', (string) $request->query('fromDate'));
        }
        if ($request->filled('toDate')) {
            $query->whereDate('entry_date', '<=', (string) $request->query('toDate'));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'ilike', "%{$search}%")
                    ->orWhere('category', 'ilike', "%{$search}%")
                    ->orWhere('party_name', 'ilike', "%{$search}%")
                    ->orWhere('reference_no', 'ilike', "%{$search}%");
            });
        }
    }

    public function index(Request $request): JsonResponse
    {
        $query = FinanceEntry::where('school_id', $this->schoolId($request));
        $this->applyFilters($query, $request);

        $perPage = min(500, max(1, (int) $request->query('perPage', 10)));
        $paginator = $query->orderByDesc('entry_date')->orderByDesc('id')->paginate($perPage);

        return $this->paginated($paginator, FinanceEntryResource::class, 'Finance entries retrieved');
    }

    public function summary(Request $request): JsonResponse
    {
        $query = FinanceEntry::where('school_id', $this->schoolId($request));
        $this->applyFilters($query, $request);

        $totalAmount = (float) (clone $query)->sum('amount');
        $cashAmount = (float) (clone $query)->where('payment_method', 'cash_counter')->sum('amount');
        $mfsAmount = (float) (clone $query)->whereIn('payment_method', ['bkash', 'nagad'])->sum('amount');
        $bankAmount = (float) (clone $query)->where('payment_method', 'bank_transfer')->sum('amount');
        $count = (int) (clone $query)->count();

        return $this->success([
            'totalAmount' => $totalAmount,
            'cashAmount' => $cashAmount,
            'mfsAmount' => $mfsAmount,
            'bankAmount' => $bankAmount,
            'count' => $count,
        ], 'Finance summary retrieved');
    }

    public function overview(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $academicYear = $request->query('academicYear');
        $today = now()->toDateString();

        $invoiceQuery = \App\Models\FeeInvoice::where('school_id', $schoolId);
        $entryQuery = FinanceEntry::where('school_id', $schoolId);
        if ($academicYear) {
            $invoiceQuery->where('academic_year', (string) $academicYear);
            $entryQuery->where('academic_year', (string) $academicYear);
        }

        // Today's collections (Fee Invoices paid today + Other Income today)
        $todayInvoices = (clone $invoiceQuery)->whereDate('paid_at', $today);
        $todayOtherIncome = (clone $entryQuery)->where('type', 'income')->whereDate('entry_date', $today);

        $todayFeeTotal = (float) (clone $todayInvoices)->sum('paid_amount');
        $todayOtherTotal = (float) (clone $todayOtherIncome)->sum('amount');
        $todayCash = (float) (clone $todayInvoices)->where('payment_method', 'cash_counter')->sum('paid_amount')
            + (float) (clone $todayOtherIncome)->where('payment_method', 'cash_counter')->sum('amount');
        $todayMfs = (float) (clone $todayInvoices)->whereIn('payment_method', ['bkash', 'nagad'])->sum('paid_amount')
            + (float) (clone $todayOtherIncome)->whereIn('payment_method', ['bkash', 'nagad'])->sum('amount');
        $todayCount = (int) (clone $todayInvoices)->count() + (int) (clone $todayOtherIncome)->count();

        // Session / Overall totals
        $feeCollected = (float) (clone $invoiceQuery)->sum('paid_amount');
        $otherIncome = (float) (clone $entryQuery)->where('type', 'income')->sum('amount');
        $totalRevenue = $feeCollected + $otherIncome;

        $expenseQuery = (clone $entryQuery)->where('type', 'expense');
        $totalExpenses = (float) (clone $expenseQuery)->sum('amount');
        $expenseCount = (int) (clone $expenseQuery)->count();
        $todayExpenseQuery = (clone $expenseQuery)->whereDate('entry_date', $today);
        $todayExpenses = (float) (clone $todayExpenseQuery)->sum('amount');
        $todayExpenseCount = (int) (clone $todayExpenseQuery)->count();

        return $this->success([
            'todayCollection' => [
                'total' => $todayFeeTotal + $todayOtherTotal,
                'feeTotal' => $todayFeeTotal,
                'otherIncomeTotal' => $todayOtherTotal,
                'cash' => $todayCash,
                'mfs' => $todayMfs,
                'count' => $todayCount,
            ],
            'feeCollected' => $feeCollected,
            'otherIncome' => $otherIncome,
            'totalRevenue' => $totalRevenue,
            'totalExpenses' => $totalExpenses,
            'expenseCount' => $expenseCount,
            'todayExpenses' => $todayExpenses,
            'todayExpenseCount' => $todayExpenseCount,
            'netBalance' => $totalRevenue - $totalExpenses,
        ], 'Accountant overview retrieved');
    }

    public function transactions(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $sourceType = (string) $request->query('sourceType', 'all');
        $academicYear = $request->query('academicYear');
        $paymentMethod = $request->query('paymentMethod');
        $fromDate = $request->query('fromDate');
        $toDate = $request->query('toDate');
        $search = trim((string) $request->query('search', ''));

        $rows = collect();

        // 1. Fee Collections
        if ($sourceType === 'all' || $sourceType === 'fee') {
            $invQuery = \App\Models\FeeInvoice::with(['student.academicClass'])
                ->where('school_id', $schoolId)
                ->where('paid_amount', '>', 0);

            if ($academicYear) {
                $invQuery->where('academic_year', (string) $academicYear);
            }
            if ($paymentMethod) {
                if ($paymentMethod === 'mfs') {
                    $invQuery->whereIn('payment_method', ['bkash', 'nagad']);
                } else {
                    $invQuery->where('payment_method', (string) $paymentMethod);
                }
            }
            if ($fromDate) {
                $invQuery->whereDate('paid_at', '>=', (string) $fromDate);
            }
            if ($toDate) {
                $invQuery->whereDate('paid_at', '<=', (string) $toDate);
            }
            if ($search !== '') {
                $invQuery->where(function ($q) use ($search): void {
                    $q->where('receipt_number', 'ilike', "%{$search}%")
                        ->orWhere('billing_month', 'ilike', "%{$search}%")
                        ->orWhereHas('student', function ($sq) use ($search): void {
                            $sq->where('first_name', 'ilike', "%{$search}%")
                                ->orWhere('last_name', 'ilike', "%{$search}%")
                                ->orWhere('roll_number', 'ilike', "%{$search}%");
                        });
                });
            }

            foreach ($invQuery->get() as $inv) {
                $stuName = $inv->student ? trim("{$inv->student->first_name} {$inv->student->last_name}") : 'Student';
                $className = $inv->student?->academicClass?->name ?? '';
                $rows->push([
                    'id' => "fee-{$inv->id}",
                    'sourceId' => (string) $inv->id,
                    'sourceType' => 'fee',
                    'direction' => 'credit',
                    'date' => $inv->paid_at?->format('Y-m-d') ?? $inv->created_at?->format('Y-m-d') ?? '',
                    'sortAt' => $inv->paid_at?->timestamp ?? $inv->created_at?->timestamp ?? 0,
                    'academicYear' => $inv->academic_year,
                    'referenceNo' => $inv->receipt_number,
                    'category' => 'Fee Collection',
                    'title' => $inv->billing_month ?: 'Student Fee Payment',
                    'partyName' => $className ? "{$stuName} ({$className})" : $stuName,
                    'paymentMethod' => $inv->payment_method ?: 'cash_counter',
                    'amount' => (float) $inv->paid_amount,
                    'recordedBy' => $inv->received_by,
                ]);
            }
        }

        // 2. Other Income & Expenses
        if ($sourceType === 'all' || $sourceType === 'income' || $sourceType === 'expense') {
            $entryQuery = FinanceEntry::where('school_id', $schoolId);
            if ($sourceType === 'income' || $sourceType === 'expense') {
                $entryQuery->where('type', $sourceType);
            }
            if ($academicYear) {
                $entryQuery->where('academic_year', (string) $academicYear);
            }
            if ($paymentMethod) {
                if ($paymentMethod === 'mfs') {
                    $entryQuery->whereIn('payment_method', ['bkash', 'nagad']);
                } else {
                    $entryQuery->where('payment_method', (string) $paymentMethod);
                }
            }
            if ($fromDate) {
                $entryQuery->whereDate('entry_date', '>=', (string) $fromDate);
            }
            if ($toDate) {
                $entryQuery->whereDate('entry_date', '<=', (string) $toDate);
            }
            if ($search !== '') {
                $entryQuery->where(function ($q) use ($search): void {
                    $q->where('title', 'ilike', "%{$search}%")
                        ->orWhere('category', 'ilike', "%{$search}%")
                        ->orWhere('party_name', 'ilike', "%{$search}%")
                        ->orWhere('reference_no', 'ilike', "%{$search}%");
                });
            }

            foreach ($entryQuery->get() as $entry) {
                $rows->push([
                    'id' => "{$entry->type}-{$entry->id}",
                    'sourceId' => (string) $entry->id,
                    'sourceType' => $entry->type,
                    'direction' => $entry->type === 'income' ? 'credit' : 'debit',
                    'date' => $entry->entry_date?->format('Y-m-d') ?? '',
                    'sortAt' => $entry->entry_date?->timestamp ?? $entry->created_at?->timestamp ?? 0,
                    'academicYear' => $entry->academic_year,
                    'referenceNo' => $entry->reference_no ?: "FIN-{$entry->id}",
                    'category' => $entry->category,
                    'title' => $entry->title,
                    'partyName' => $entry->party_name ?: '—',
                    'paymentMethod' => $entry->payment_method ?: 'cash_counter',
                    'amount' => (float) $entry->amount,
                    'recordedBy' => $entry->recorded_by,
                ]);
            }
        }

        $sorted = $rows->sortByDesc('sortAt')->values();
        $totalCredit = (float) $sorted->where('direction', 'credit')->sum('amount');
        $totalDebit = (float) $sorted->where('direction', 'debit')->sum('amount');

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(500, max(1, (int) $request->query('perPage', 15)));
        $total = $sorted->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        $items = $sorted->slice($offset, $perPage)->values()->all();

        return $this->success([
            'items' => $items,
            'summary' => [
                'totalCredit' => $totalCredit,
                'totalDebit' => $totalDebit,
                'netBalance' => $totalCredit - $totalDebit,
                'count' => $total,
            ],
            'meta' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'perPage' => $perPage,
                'total' => $total,
                'from' => $total > 0 ? $offset + 1 : 0,
                'to' => min($total, $offset + $perPage),
            ],
        ], 'Unified transactions retrieved');
    }

    public function reports(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $academicYear = $request->query('academicYear');
        $fromDate = $request->query('fromDate');
        $toDate = $request->query('toDate');

        $invQuery = \App\Models\FeeInvoice::where('school_id', $schoolId)->where('paid_amount', '>', 0);
        $entryQuery = FinanceEntry::where('school_id', $schoolId);

        if ($academicYear) {
            $invQuery->where('academic_year', (string) $academicYear);
            $entryQuery->where('academic_year', (string) $academicYear);
        }
        if ($fromDate) {
            $invQuery->whereDate('paid_at', '>=', (string) $fromDate);
            $entryQuery->whereDate('entry_date', '>=', (string) $fromDate);
        }
        if ($toDate) {
            $invQuery->whereDate('paid_at', '<=', (string) $toDate);
            $entryQuery->whereDate('entry_date', '<=', (string) $toDate);
        }

        $invoices = $invQuery->get();
        $entries = $entryQuery->get();

        $feeCollected = (float) $invoices->sum('paid_amount');
        $incomeEntries = $entries->where('type', 'income');
        $expenseEntries = $entries->where('type', 'expense');

        $otherIncome = (float) $incomeEntries->sum('amount');
        $totalIncome = $feeCollected + $otherIncome;
        $totalExpenses = (float) $expenseEntries->sum('amount');

        $incomeByCategory = [];
        if ($feeCollected > 0 || $invoices->count() > 0) {
            $incomeByCategory[] = [
                'category' => 'Student Fee Collections',
                'count' => $invoices->count(),
                'amount' => $feeCollected,
            ];
        }
        foreach ($incomeEntries->groupBy('category') as $cat => $group) {
            $incomeByCategory[] = [
                'category' => (string) $cat,
                'count' => $group->count(),
                'amount' => (float) $group->sum('amount'),
            ];
        }

        $expenseByCategory = [];
        foreach ($expenseEntries->groupBy('category') as $cat => $group) {
            $expenseByCategory[] = [
                'category' => (string) $cat,
                'count' => $group->count(),
                'amount' => (float) $group->sum('amount'),
            ];
        }

        $channels = [
            'cash_counter' => 'Cash',
            'mfs' => 'Mobile Banking (MFS)',
            'bank_transfer' => 'Bank Transfer',
        ];
        $channelSummary = [];
        foreach ($channels as $key => $label) {
            $matchMethod = fn ($m) => $key === 'mfs'
                ? in_array($m, ['bkash', 'nagad'], true)
                : $m === $key;

            $incAmt = (float) $invoices->filter(fn ($i) => $matchMethod($i->payment_method ?: 'cash_counter'))->sum('paid_amount')
                + (float) $incomeEntries->filter(fn ($e) => $matchMethod($e->payment_method ?: 'cash_counter'))->sum('amount');
            $expAmt = (float) $expenseEntries->filter(fn ($e) => $matchMethod($e->payment_method ?: 'cash_counter'))->sum('amount');

            $channelSummary[] = [
                'channel' => $key,
                'label' => $label,
                'incomeAmount' => $incAmt,
                'expenseAmount' => $expAmt,
                'netAmount' => $incAmt - $expAmt,
            ];
        }

        return $this->success([
            'statement' => [
                'feeCollected' => $feeCollected,
                'otherIncome' => $otherIncome,
                'totalIncome' => $totalIncome,
                'totalExpenses' => $totalExpenses,
                'netSurplus' => $totalIncome - $totalExpenses,
            ],
            'incomeByCategory' => $incomeByCategory,
            'expenseByCategory' => $expenseByCategory,
            'channelSummary' => $channelSummary,
        ], 'Financial report retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:income,expense'],
            'academicYear' => ['nullable', 'string', 'max:30'],
            'category' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'entryDate' => ['required', 'date'],
            'paymentMethod' => ['nullable', 'in:cash_counter,bkash,nagad,bank_transfer,card'],
            'partyName' => ['nullable', 'string', 'max:255'],
            'referenceNo' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ]);

        $entry = FinanceEntry::create([
            'school_id' => $this->schoolId($request),
            'type' => $validated['type'],
            'academic_year' => $validated['academicYear'] ?? date('Y'),
            'category' => $validated['category'],
            'title' => $validated['title'],
            'amount' => $validated['amount'],
            'entry_date' => $validated['entryDate'],
            'payment_method' => $validated['paymentMethod'] ?? 'cash_counter',
            'party_name' => $validated['partyName'] ?? null,
            'reference_no' => $validated['referenceNo'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'recorded_by' => $request->user()?->name,
        ]);

        return $this->success((new FinanceEntryResource($entry))->resolve(), 'Finance entry created', 201);
    }

    public function update(Request $request, FinanceEntry $financeEntry): JsonResponse
    {
        abort_if($financeEntry->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'academicYear' => ['sometimes', 'nullable', 'string', 'max:30'],
            'category' => ['sometimes', 'string', 'max:100'],
            'title' => ['sometimes', 'string', 'max:255'],
            'amount' => ['sometimes', 'numeric', 'min:0.01'],
            'entryDate' => ['sometimes', 'date'],
            'paymentMethod' => ['sometimes', 'in:cash_counter,bkash,nagad,bank_transfer,card'],
            'partyName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'referenceNo' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $financeEntry->update([
            'academic_year' => array_key_exists('academicYear', $validated) ? $validated['academicYear'] : $financeEntry->academic_year,
            'category' => $validated['category'] ?? $financeEntry->category,
            'title' => $validated['title'] ?? $financeEntry->title,
            'amount' => $validated['amount'] ?? $financeEntry->amount,
            'entry_date' => $validated['entryDate'] ?? $financeEntry->entry_date,
            'payment_method' => $validated['paymentMethod'] ?? $financeEntry->payment_method,
            'party_name' => array_key_exists('partyName', $validated) ? $validated['partyName'] : $financeEntry->party_name,
            'reference_no' => array_key_exists('referenceNo', $validated) ? $validated['referenceNo'] : $financeEntry->reference_no,
            'notes' => array_key_exists('notes', $validated) ? $validated['notes'] : $financeEntry->notes,
        ]);

        return $this->success((new FinanceEntryResource($financeEntry))->resolve(), 'Finance entry updated');
    }

    public function destroy(Request $request, FinanceEntry $financeEntry): JsonResponse
    {
        abort_if($financeEntry->school_id !== $this->schoolId($request), 404);
        $financeEntry->delete();

        return $this->success(null, 'Finance entry deleted');
    }
}
