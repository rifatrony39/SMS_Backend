<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Models\AcademicClass;
use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamMarkSubmission;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\FeeWaiver;
use App\Models\FinanceEntry;
use App\Models\PayrollCycle;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function metrics(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $sessionYear = $request->query('sessionYear') ?? $request->query('academicYear') ?? $request->query('sessionId');
        $hasSession = $sessionYear !== null && $sessionYear !== '' && $sessionYear !== 'all';

        $studentQuery = Student::where('school_id', $schoolId)->where('status', 'active');
        if ($hasSession) {
            $studentQuery->where('session_year', (string) $sessionYear);
        }
        $totalStudents = $studentQuery->count();

        $totalTeachers = Teacher::where('school_id', $schoolId)->where('category', 'teacher')->where('status', 'active')->count();
        $totalStaff = Teacher::where('school_id', $schoolId)->where('category', 'staff')->where('status', 'active')->count();
        $totalClasses = AcademicClass::where('school_id', $schoolId)->where('is_active', true)->count();
        $totalSections = ClassSection::where('school_id', $schoolId)->where('is_active', true)->count();

        $invQuery = FeeInvoice::where('school_id', $schoolId);
        $entryQuery = FinanceEntry::where('school_id', $schoolId);
        if ($hasSession) {
            $invQuery->where('academic_year', (string) $sessionYear);
            $entryQuery->where('academic_year', (string) $sessionYear);
        }

        $invoices = $invQuery->get();
        $entries = $entryQuery->get();

        $todayStr = Carbon::today()->toDateString();
        $todayFeesCollected = (float) $invoices
            ->filter(fn (FeeInvoice $inv): bool => $inv->paid_at !== null && $inv->paid_at->toDateString() === $todayStr)
            ->sum('paid_amount');
        $totalFeesCollected = (float) $invoices->sum('paid_amount');
        $monthlyRevenue = (float) $invoices
            ->filter(fn (FeeInvoice $inv): bool => $inv->paid_at !== null && $inv->paid_at->month === now()->month && $inv->paid_at->year === now()->year)
            ->sum('paid_amount');

        $incomeEntries = $entries->where('type', 'income');
        $expenseEntries = $entries->where('type', 'expense');
        $otherIncome = (float) $incomeEntries->sum('amount');
        $totalRevenue = $totalFeesCollected + $otherIncome;
        $totalExpenses = (float) $expenseEntries->sum('amount');
        $todayExpenses = (float) $expenseEntries
            ->filter(fn (FinanceEntry $e): bool => $e->entry_date !== null && $e->entry_date->toDateString() === $todayStr)
            ->sum('amount');
        $netBalance = $totalRevenue - $totalExpenses;

        // Calculate session-aware outstanding dues (partial invoices + unpaid fees up to current month)
        $partialDue = (float) $invoices
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->sum('due_amount');

        $studentsForDue = Student::with('academicClass')
            ->where('school_id', $schoolId)
            ->where('status', 'active')
            ->when($hasSession, fn ($q) => $q->where('session_year', (string) $sessionYear))
            ->get();

        $structures = FeeStructure::where('school_id', $schoolId)
            ->where('is_active', true)
            ->when($hasSession, fn ($q) => $q->where('academic_year', (string) $sessionYear))
            ->get();

        $currentYearInt = (int) date('Y');
        $currentMonthInt = (int) date('n');
        $monthNames = [
            1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
            5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
            9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
        ];
        $invoicesByStudent = $invoices->groupBy('student_id');

        $unpaidDue = 0.0;
        foreach ($studentsForDue as $stu) {
            $stuYear = (string) ($stu->session_year ?? '');
            $stuYearInt = is_numeric($stuYear) ? (int) $stuYear : $currentYearInt;
            if ($stuYearInt > $currentYearInt) {
                continue;
            }
            $maxMonth = ($stuYearInt === $currentYearInt) ? $currentMonthInt : 12;
            $stuInvoices = $invoicesByStudent->get($stu->id, collect());
            $paidText = strtolower($stuInvoices->map(function ($inv): string {
                $itemTitles = collect($inv->fee_items ?? [])->pluck('title')->implode(' ');
                return trim((string) ($inv->billing_month ?? '') . ' ' . $itemTitles);
            })->implode(' | '));
            $className = strtolower(trim($stu->academicClass?->name ?? ''));

            foreach ($structures as $fs) {
                if ($fs->academic_year && $stuYear && (string) $fs->academic_year !== $stuYear) {
                    continue;
                }
                $applicable = array_map(fn ($v) => strtolower(trim((string) $v)), $fs->class_applicability ?? []);
                if (! in_array('all', $applicable, true) && ! in_array($className, $applicable, true)) {
                    continue;
                }
                $freq = strtolower((string) ($fs->frequency ?? 'monthly'));
                $catName = strtolower(trim((string) ($fs->category ?? '')));
                $feeName = strtolower(trim((string) ($fs->name ?? '')));
                $amount = (float) $fs->amount;

                if ($freq === 'monthly') {
                    $startM = $stu->billingStartMonthForYear($stuYearInt);
                    for ($m = $startM; $m <= $maxMonth; $m++) {
                        $mLower = strtolower($monthNames[$m]);
                        $isPaid = str_contains($paidText, "{$mLower} {$stuYear}")
                            || str_contains($paidText, $mLower);
                        if (! $isPaid) {
                            $unpaidDue += $amount;
                        }
                    }
                } elseif (
                    ($feeName !== '' && ! str_contains($paidText, $feeName)) ||
                    ($feeName === '' && $catName !== '' && ! is_numeric($catName) && ! str_contains($paidText, $catName))
                ) {
                    $unpaidDue += $amount;
                }
            }
        }
        $totalDue = $partialDue + $unpaidDue;

        $incomeByCategory = [];
        if ($totalFeesCollected > 0 || $invoices->count() > 0) {
            $incomeByCategory[] = [
                'category' => 'Student Fee Collections',
                'count' => $invoices->count(),
                'amount' => $totalFeesCollected,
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

        return $this->success([
            'sessionYear' => $hasSession ? (string) $sessionYear : 'all',
            'totalStudents' => $totalStudents,
            'totalTeachers' => $totalTeachers,
            'totalStaff' => $totalStaff,
            'totalClasses' => $totalClasses,
            'totalSections' => $totalSections,
            'presentToday' => $totalStudents,
            'todayFeesCollected' => $todayFeesCollected,
            'monthlyRevenue' => $monthlyRevenue,
            'financialOverview' => [
                'todayFeesCollected' => $todayFeesCollected,
                'totalFeesCollected' => $totalFeesCollected,
                'otherIncome' => $otherIncome,
                'totalRevenue' => $totalRevenue,
                'todayExpenses' => $todayExpenses,
                'totalExpenses' => $totalExpenses,
                'netBalance' => $netBalance,
                'totalDue' => $totalDue,
            ],
            'incomeExpenseSummary' => [
                'totalIncome' => $totalRevenue,
                'totalExpenses' => $totalExpenses,
                'netBalance' => $netBalance,
                'incomeByCategory' => $incomeByCategory,
                'expenseByCategory' => $expenseByCategory,
            ],
            'metrics' => [
                [
                    'title' => 'Total Active Students',
                    'value' => $totalStudents,
                    'trend' => 'up',
                    'description' => 'Enrolled in selected session',
                ],
                [
                    'title' => 'Teachers & Staff',
                    'value' => $totalTeachers + $totalStaff,
                    'trend' => 'neutral',
                    'description' => "{$totalTeachers} teachers, {$totalStaff} staff",
                ],
                [
                    'title' => 'Total Revenue',
                    'value' => $totalRevenue,
                    'trend' => 'up',
                    'description' => "Today: {$todayFeesCollected} BDT",
                ],
                [
                    'title' => 'Outstanding Dues',
                    'value' => $totalDue,
                    'trend' => $totalDue > 0 ? 'down' : 'neutral',
                    'description' => 'Pending student fee balances',
                ],
            ],
        ], 'Dashboard metrics retrieved');
    }

    public function activities(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $sessionYear = $request->query('sessionYear') ?? $request->query('academicYear') ?? $request->query('sessionId');
        $hasSession = $sessionYear !== null && $sessionYear !== '' && $sessionYear !== 'all';

        $recentStudentsQuery = Student::where('school_id', $schoolId);
        $recentPaymentsQuery = FeeInvoice::where('school_id', $schoolId)->whereNotNull('paid_at');
        if ($hasSession) {
            $recentStudentsQuery->where('session_year', (string) $sessionYear);
            $recentPaymentsQuery->where('academic_year', (string) $sessionYear);
        }

        $recentStudents = $recentStudentsQuery
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Student $s): array => [
                'id' => "stu_{$s->id}",
                'type' => 'admission',
                'title' => "New student {$s->first_name} {$s->last_name} admitted",
                'timestamp' => $s->created_at?->toISOString(),
            ]);

        $recentPayments = $recentPaymentsQuery
            ->latest('paid_at')
            ->limit(5)
            ->get()
            ->map(fn (FeeInvoice $inv): array => [
                'id' => "inv_{$inv->id}",
                'type' => 'fee_collection',
                'title' => "Receipt {$inv->receipt_number} paid ({$inv->paid_amount} BDT)",
                'timestamp' => $inv->paid_at?->toISOString(),
            ]);

        $pendingWaivers = FeeWaiver::where('school_id', $schoolId)
            ->where('status', 'pending')
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (FeeWaiver $w): array => [
                'id' => "waiver_{$w->id}",
                'type' => 'waiver_request',
                'title' => "Fee waiver request ({$w->requested_percentage}%)",
                'timestamp' => $w->created_at?->toISOString(),
            ]);

        $latestPayroll = PayrollCycle::where('school_id', $schoolId)
            ->latest()
            ->limit(2)
            ->get()
            ->map(fn (PayrollCycle $p): array => [
                'id' => "payroll_{$p->id}",
                'type' => 'payroll',
                'title' => "Payroll cycle {$p->cycle_code} ({$p->workflow_status})",
                'timestamp' => $p->updated_at?->toISOString(),
            ]);

        $recentFinanceEntries = FinanceEntry::where('school_id', $schoolId)
            ->when($hasSession, fn ($q) => $q->where('academic_year', (string) $sessionYear))
            ->latest('entry_date')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (FinanceEntry $e): array => [
                'id' => "fin_{$e->id}",
                'type' => $e->type === 'income' ? 'income' : 'expense',
                'title' => ($e->type === 'income' ? 'Income: ' : 'Expense: ') . "{$e->title} ({$e->amount} BDT)",
                'timestamp' => $e->created_at?->toISOString(),
            ]);

        $activities = collect()
            ->merge($recentStudents)
            ->merge($recentPayments)
            ->merge($recentFinanceEntries)
            ->merge($pendingWaivers)
            ->merge($latestPayroll)
            ->sortByDesc('timestamp')
            ->values()
            ->take(12)
            ->all();

        return $this->success($activities, 'Recent activities retrieved');
    }

    public function adminOverview(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $sessionYear = $request->query('sessionYear') ?? $request->query('academicYear') ?? $request->query('sessionId');
        $hasSession = $sessionYear !== null && $sessionYear !== '' && $sessionYear !== 'all';

        $studentQuery = Student::where('school_id', $schoolId)->where('status', 'active');
        if ($hasSession) {
            $studentQuery->where('session_year', (string) $sessionYear);
        }
        $sessionStudentIds = $studentQuery->pluck('id');
        $totalStudents = $sessionStudentIds->count();

        $totalClasses = AcademicClass::where('school_id', $schoolId)->where('is_active', true)->count();
        $totalSections = ClassSection::where('school_id', $schoolId)->where('is_active', true)->count();

        $totalTeachers = Teacher::where('school_id', $schoolId)->where('category', 'teacher')->where('status', 'active')->count();
        $onLeaveTeachers = Teacher::where('school_id', $schoolId)->where('category', 'teacher')->where('status', 'on_leave')->count();
        $totalStaff = Teacher::where('school_id', $schoolId)->where('category', 'staff')->where('status', 'active')->count();

        $todayStr = Carbon::today()->toDateString();
        $attQuery = StudentAttendance::where('school_id', $schoolId)->whereDate('date', $todayStr);
        if ($hasSession) {
            $attQuery->whereIn('student_id', $sessionStudentIds);
        }
        $todayRecords = $attQuery->get();
        $totalMarked = $todayRecords->count();
        $presentCount = $todayRecords->where('is_present', true)->count();
        $absentCount = $todayRecords->where('is_present', false)->count();
        $attendancePct = $totalMarked > 0 ? round(($presentCount / $totalMarked) * 100, 1) : 0.0;

        $upcomingExams = Exam::where('school_id', $schoolId)
            ->when($hasSession, fn ($q) => $q->where('session', (string) $sessionYear))
            ->whereIn('status', ['scheduled', 'ongoing', 'marks_entry'])
            ->orderByRaw('CASE WHEN start_date IS NULL THEN 1 ELSE 0 END, start_date ASC')
            ->limit(6)
            ->get()
            ->map(fn (Exam $ex): array => [
                'id' => (string) $ex->id,
                'title' => $ex->title,
                'session' => $ex->session,
                'term' => $ex->term,
                'startDate' => $ex->start_date?->format('Y-m-d'),
                'endDate' => $ex->end_date?->format('Y-m-d'),
                'status' => $ex->status,
                'targetClasses' => $ex->target_classes ?? [],
            ])
            ->values()
            ->all();

        $pendingWaivers = FeeWaiver::with('student')
            ->where('school_id', $schoolId)
            ->where('status', 'pending')
            ->latest()
            ->limit(5)
            ->get();

        $pendingSubmissions = ExamMarkSubmission::with(['exam', 'subject', 'section.academicClass'])
            ->where('school_id', $schoolId)
            ->where('status', 'submitted')
            ->latest()
            ->limit(5)
            ->get();

        $pendingItems = collect()
            ->merge($pendingWaivers->map(fn (FeeWaiver $w): array => [
                'id' => "waiver_{$w->id}",
                'type' => 'Fee Waiver',
                'title' => trim(($w->student?->first_name ?? '') . ' ' . ($w->student?->last_name ?? '')) . " ({$w->requested_percentage}%)",
                'status' => $w->status,
                'createdAt' => $w->created_at?->toISOString(),
            ]))
            ->merge($pendingSubmissions->map(fn (ExamMarkSubmission $s): array => [
                'id' => "sub_{$s->id}",
                'type' => 'Marks Review',
                'title' => ($s->exam?->title ?? 'Exam') . ' — ' . ($s->subject?->name ?? 'Subject') . ' (' . ($s->section?->academicClass?->name ?? '') . ' ' . ($s->section?->name ?? '') . ')',
                'status' => $s->status,
                'createdAt' => $s->created_at?->toISOString(),
            ]))
            ->sortByDesc('createdAt')
            ->values()
            ->all();

        $pendingWaiversCount = FeeWaiver::where('school_id', $schoolId)->where('status', 'pending')->count();
        $pendingSubmissionsCount = ExamMarkSubmission::where('school_id', $schoolId)->where('status', 'submitted')->count();

        return $this->success([
            'sessionYear' => $hasSession ? (string) $sessionYear : 'all',
            'totalStudents' => $totalStudents,
            'totalClasses' => $totalClasses,
            'totalSections' => $totalSections,
            'totalTeachers' => $totalTeachers,
            'onLeaveTeachers' => $onLeaveTeachers,
            'totalStaff' => $totalStaff,
            'todayAttendance' => [
                'totalMarked' => $totalMarked,
                'presentCount' => $presentCount,
                'absentCount' => $absentCount,
                'percentage' => $attendancePct,
            ],
            'upcomingExams' => $upcomingExams,
            'recentNotices' => [],
            'pendingApplications' => [
                'totalPending' => $pendingWaiversCount + $pendingSubmissionsCount,
                'pendingWaivers' => $pendingWaiversCount,
                'pendingMarksReview' => $pendingSubmissionsCount,
                'items' => $pendingItems,
            ],
        ], 'Admin dashboard overview retrieved');
    }
}
