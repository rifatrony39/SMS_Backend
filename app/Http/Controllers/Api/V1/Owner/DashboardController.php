<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Models\FeeInvoice;
use App\Models\FeeWaiver;
use App\Models\PayrollCycle;
use App\Models\Student;
use App\Models\Teacher;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function metrics(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $totalStudents = Student::where('school_id', $schoolId)->where('status', 'active')->count();
        $totalTeachers = Teacher::where('school_id', $schoolId)->where('category', 'teacher')->where('status', 'active')->count();
        $totalStaff = Teacher::where('school_id', $schoolId)->where('category', 'staff')->where('status', 'active')->count();

        $todayFeesCollected = (float) FeeInvoice::where('school_id', $schoolId)
            ->whereDate('paid_at', today())
            ->sum('paid_amount');

        $monthlyRevenue = (float) FeeInvoice::where('school_id', $schoolId)
            ->whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('paid_amount');

        $totalDue = (float) FeeInvoice::where('school_id', $schoolId)
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->sum('due_amount');

        return $this->success([
            'totalStudents' => $totalStudents,
            'totalTeachers' => $totalTeachers,
            'totalStaff' => $totalStaff,
            'presentToday' => $totalStudents,
            'todayFeesCollected' => $todayFeesCollected,
            'monthlyRevenue' => $monthlyRevenue,
            'metrics' => [
                [
                    'title' => 'Total Active Students',
                    'value' => $totalStudents,
                    'trend' => 'up',
                    'description' => 'Enrolled across all classes',
                ],
                [
                    'title' => 'Teachers & Staff',
                    'value' => $totalTeachers + $totalStaff,
                    'trend' => 'neutral',
                    'description' => "{$totalTeachers} teachers, {$totalStaff} staff",
                ],
                [
                    'title' => 'Monthly Revenue',
                    'value' => $monthlyRevenue,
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

        $recentStudents = Student::where('school_id', $schoolId)
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Student $s): array => [
                'id' => "stu_{$s->id}",
                'type' => 'admission',
                'title' => "New student {$s->first_name} {$s->last_name} admitted",
                'timestamp' => $s->created_at?->toISOString(),
            ]);

        $recentPayments = FeeInvoice::where('school_id', $schoolId)
            ->whereNotNull('paid_at')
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

        $activities = collect()
            ->merge($recentStudents)
            ->merge($recentPayments)
            ->merge($pendingWaivers)
            ->merge($latestPayroll)
            ->sortByDesc('timestamp')
            ->values()
            ->take(12)
            ->all();

        return $this->success($activities, 'Recent activities retrieved');
    }
}
