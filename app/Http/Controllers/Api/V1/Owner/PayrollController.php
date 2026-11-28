<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\PayrollCycleResource;
use App\Http\Resources\SalaryGradeResource;
use App\Models\PayrollCycle;
use App\Models\PayrollItem;
use App\Models\SalaryGrade;
use App\Models\Teacher;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function grades(Request $request): JsonResponse
    {
        $grades = SalaryGrade::where('school_id', $this->schoolId($request))
            ->orderBy('grade_code')
            ->get();

        return $this->success(SalaryGradeResource::collection($grades)->resolve(), 'Salary grades retrieved');
    }

    public function storeGrade(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'gradeCode' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:150'],
            'titleBn' => ['nullable', 'string', 'max:150'],
            'applicableRoles' => ['required', 'array'],
            'basicSalary' => ['required', 'numeric', 'min:0'],
            'houseRentAllowance' => ['nullable', 'numeric', 'min:0'],
            'medicalAllowance' => ['nullable', 'numeric', 'min:0'],
            'specialAllowance' => ['nullable', 'numeric', 'min:0'],
            'pfDeductionPercentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $basic = (float) $validated['basicSalary'];
        $hra = (float) ($validated['houseRentAllowance'] ?? 0);
        $med = (float) ($validated['medicalAllowance'] ?? 0);
        $spec = (float) ($validated['specialAllowance'] ?? 0);
        $gross = $basic + $hra + $med + $spec;

        $grade = SalaryGrade::create([
            'school_id' => $this->schoolId($request),
            'grade_code' => $validated['gradeCode'],
            'title' => $validated['title'],
            'title_bn' => $validated['titleBn'] ?? null,
            'applicable_roles' => $validated['applicableRoles'],
            'basic_salary' => $basic,
            'house_rent_allowance' => $hra,
            'medical_allowance' => $med,
            'special_allowance' => $spec,
            'pf_deduction_percentage' => $validated['pfDeductionPercentage'] ?? 0,
            'gross_salary' => $gross,
        ]);

        return $this->success((new SalaryGradeResource($grade))->resolve(), 'Salary grade created', 201);
    }

    public function destroyGrade(Request $request, SalaryGrade $grade): JsonResponse
    {
        abort_if($grade->school_id !== $this->schoolId($request), 404);
        $grade->delete();

        return $this->success(null, 'Salary grade deleted');
    }

    public function cycles(Request $request): JsonResponse
    {
        $cycles = PayrollCycle::where('school_id', $this->schoolId($request))
            ->latest()
            ->get();

        return $this->success(PayrollCycleResource::collection($cycles)->resolve(), 'Payroll cycles retrieved');
    }

    public function showCycle(Request $request, PayrollCycle $cycle): JsonResponse
    {
        abort_if($cycle->school_id !== $this->schoolId($request), 404);
        $cycle->load('items.teacher.branch');

        return $this->success((new PayrollCycleResource($cycle))->resolve(), 'Payroll cycle retrieved');
    }

    public function generateCycle(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'month' => ['required', 'string', 'max:50'],
            'monthBn' => ['nullable', 'string', 'max:50'],
            'cycleCode' => ['required', 'string', 'max:30'],
        ]);

        $cycle = DB::transaction(function () use ($schoolId, $validated): PayrollCycle {
            $teachers = Teacher::where('school_id', $schoolId)
                ->where('status', 'active')
                ->get();

            $defaultGrade = SalaryGrade::where('school_id', $schoolId)->first();

            $cycle = PayrollCycle::create([
                'school_id' => $schoolId,
                'month' => $validated['month'],
                'month_bn' => $validated['monthBn'] ?? null,
                'cycle_code' => $validated['cycleCode'],
                'total_employees' => $teachers->count(),
                'workflow_status' => 'pending_approval',
            ]);

            $totalGross = 0;
            $totalPf = 0;
            $totalNet = 0;

            foreach ($teachers as $teacher) {
                $basic = (float) ($teacher->basic_salary ?: ($defaultGrade?->basic_salary ?? 20000));
                $hra = $defaultGrade?->house_rent_allowance ?? round($basic * 0.2, 2);
                $med = $defaultGrade?->medical_allowance ?? 1500;
                $spec = $defaultGrade?->special_allowance ?? 0;
                $gross = $basic + $hra + $med + $spec;

                $pfRate = $defaultGrade?->pf_deduction_percentage ?? 5;
                $pf = round($basic * ($pfRate / 100), 2);
                $net = max(0, $gross - $pf);

                PayrollItem::create([
                    'payroll_cycle_id' => $cycle->id,
                    'teacher_id' => $teacher->id,
                    'grade_code' => $defaultGrade?->grade_code ?? 'GRADE-01',
                    'bank_details' => [
                        'bankName' => 'Dutch-Bangla Bank',
                        'branchName' => 'Main Branch',
                        'accountNumber' => '100-' . str_pad((string) $teacher->id, 6, '0', STR_PAD_LEFT),
                        'routingNumber' => '090270001',
                    ],
                    'earnings' => [
                        'basicSalary' => $basic,
                        'houseRent' => $hra,
                        'medicalAllowance' => $med,
                        'specialAllowance' => $spec,
                        'extraClassRemuneration' => 0,
                        'grossEarnings' => $gross,
                    ],
                    'deductions' => [
                        'providentFund' => $pf,
                        'lateAttendanceFine' => 0,
                        'advanceAdjustment' => 0,
                        'taxDeduction' => 0,
                        'totalDeductions' => $pf,
                    ],
                    'net_payable_bdt' => $net,
                    'payment_status' => 'pending_approval',
                    'disbursement_mode' => 'bank_transfer',
                    'payslip_number' => "{$validated['cycleCode']}-{$teacher->employee_id}",
                ]);

                $totalGross += $gross;
                $totalPf += $pf;
                $totalNet += $net;
            }

            $cycle->update([
                'total_gross_payroll' => $totalGross,
                'total_pf_contribution' => $totalPf,
                'total_other_deductions' => 0,
                'total_net_disbursement' => $totalNet,
            ]);

            return $cycle;
        });

        $cycle->load('items.teacher.branch');

        return $this->success((new PayrollCycleResource($cycle))->resolve(), 'Payroll cycle generated', 201);
    }

    public function approveCycle(Request $request, PayrollCycle $cycle): JsonResponse
    {
        abort_if($cycle->school_id !== $this->schoolId($request), 404);

        DB::transaction(function () use ($request, $cycle): void {
            $cycle->update([
                'workflow_status' => 'approved',
                'approved_by' => $request->user()?->name ?? 'School Owner',
                'approved_at' => now(),
            ]);

            $cycle->items()->update(['payment_status' => 'approved']);
        });

        $cycle->load('items.teacher.branch');

        return $this->success((new PayrollCycleResource($cycle))->resolve(), 'Payroll cycle approved');
    }

    public function disburseCycle(Request $request, PayrollCycle $cycle): JsonResponse
    {
        abort_if($cycle->school_id !== $this->schoolId($request), 404);

        if ($cycle->workflow_status !== 'approved') {
            return $this->error('Payroll cycle must be approved before disbursement.', 422, null, 'INVALID_STATUS');
        }

        DB::transaction(function () use ($request, $cycle): void {
            $now = now();
            $cycle->update([
                'workflow_status' => 'disbursed',
                'disbursed_by' => $request->user()?->name ?? 'School Owner',
                'disbursed_at' => $now,
            ]);

            $cycle->items()->update([
                'payment_status' => 'disbursed',
                'disbursed_at' => $now,
            ]);
        });

        $cycle->load('items.teacher.branch');

        return $this->success((new PayrollCycleResource($cycle))->resolve(), 'Payroll disbursed successfully');
    }
}
