<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Owner\AcademicCalendarController;
use App\Http\Controllers\Api\V1\Owner\AcademicClassController;
use App\Http\Controllers\Api\V1\Owner\AcademicSessionController;
use App\Http\Controllers\Api\V1\Owner\BranchController;
use App\Http\Controllers\Api\V1\Owner\ClassSectionController;
use App\Http\Controllers\Api\V1\Owner\DashboardController;
use App\Http\Controllers\Api\V1\Owner\ExamController;
use App\Http\Controllers\Api\V1\Owner\ExaminationController;
use App\Http\Controllers\Api\V1\Owner\ExamResultController;
use App\Http\Controllers\Api\V1\Owner\FeeCategoryController;
use App\Http\Controllers\Api\V1\Owner\FeeController;
use App\Http\Controllers\Api\V1\Owner\FinanceEntryController;
use App\Http\Controllers\Api\V1\Owner\OwnerSettingsController;
use App\Http\Controllers\Api\V1\Owner\PayrollController;
use App\Http\Controllers\Api\V1\Owner\SchoolProfileController;
use App\Http\Controllers\Api\V1\Owner\SeatPlanController;
use App\Http\Controllers\Api\V1\Owner\StudentController;
use App\Http\Controllers\Api\V1\Owner\SubjectAllocationController;
use App\Http\Controllers\Api\V1\Owner\SubjectController;
use App\Http\Controllers\Api\V1\Owner\TeacherController;
use App\Http\Controllers\Api\V1\Teacher\AttendanceController;
use App\Http\Controllers\Api\V1\Teacher\ExamGradebookController;
use App\Http\Controllers\Api\V1\Teacher\TeacherAssignmentController;
use App\Http\Controllers\Api\V1\TenantController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public Auth & Tenant Resolution
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/password/forgot', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/password/reset', [AuthController::class, 'resetPassword']);
    Route::get('/tenants/resolve', [TenantController::class, 'resolve']);

    // Authenticated Routes
    Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::put('/auth/password', [AuthController::class, 'updatePassword']);
        Route::post('/auth/refresh', [AuthController::class, 'refresh']);

        Route::get('/schools/{school}/settings', [TenantController::class, 'settings']);
        Route::put('/schools/{school}/settings', [TenantController::class, 'updateSettings']);
        Route::get('/schools/{school}/branches', [TenantController::class, 'branches']);

        // Academic Calendar (Viewable by all authenticated school roles; managed by Owner/Admin)
        Route::get('/academics/calendar', [AcademicCalendarController::class, 'index']);
        Route::middleware(['role:school_owner,super_admin,school_admin,admin'])->prefix('academics/calendar')->group(function (): void {
            Route::post('holidays', [AcademicCalendarController::class, 'store']);
            Route::put('holidays/{holiday}', [AcademicCalendarController::class, 'update']);
            Route::delete('holidays/{holiday}', [AcademicCalendarController::class, 'destroy']);
        });

        // Shared School Portal Routes (Owner, Super Admin, School Admin/Admin, Teacher)
        Route::middleware(['role:school_owner,super_admin,school_admin,admin,teacher'])->group(function (): void {
            // Academics
            Route::prefix('academics')->group(function (): void {
                Route::apiResource('sessions', AcademicSessionController::class)->except(['show']);
                Route::patch('sessions/{session}/set-current', [AcademicSessionController::class, 'setCurrent']);
                Route::apiResource('classes', AcademicClassController::class)->parameters(['classes' => 'academicClass']);
                Route::patch('classes/{academicClass}/status', [AcademicClassController::class, 'toggleStatus']);
                Route::apiResource('sections', ClassSectionController::class);
                Route::patch('sections/{section}/status', [ClassSectionController::class, 'toggleStatus']);
                Route::apiResource('subjects', SubjectController::class);
                Route::patch('subjects/{subject}/status', [SubjectController::class, 'toggleStatus']);
                Route::get('allocations', [SubjectAllocationController::class, 'index']);
                Route::post('allocations', [SubjectAllocationController::class, 'store']);
                Route::post('allocations/bulk', [SubjectAllocationController::class, 'bulkSave']);
                Route::delete('allocations/{allocation}', [SubjectAllocationController::class, 'destroy']);
            });

            // Students & Seat Plan
            Route::get('/students/promotion-candidates', [StudentController::class, 'promotionCandidates']);
            Route::get('/students/{student}/promotion-summary', [StudentController::class, 'promotionSummary']);
            Route::post('/students/promote', [StudentController::class, 'promote']);
            Route::post('/students/resequence-rolls', [StudentController::class, 'resequenceRolls']);
            Route::patch('/students/{student}/status', [StudentController::class, 'updateStatus']);
            Route::apiResource('/students', StudentController::class);
            Route::get('/seat-plan', [SeatPlanController::class, 'index']);

            // Teacher Portal: Logged-in Teacher's Dashboard, Assignments & Scoped Students
            Route::get('/teacher/dashboard', [TeacherAssignmentController::class, 'dashboard']);
            Route::get('/teacher/profile', [TeacherAssignmentController::class, 'profile']);
            Route::get('/teacher/assignments', [TeacherAssignmentController::class, 'index']);
            Route::get('/teacher/students', [TeacherAssignmentController::class, 'students']);

            // Daily Student Attendance (class teacher of the section, or exam managers)
            Route::get('/attendance', [AttendanceController::class, 'index']);
            Route::post('/attendance', [AttendanceController::class, 'store']);

            // Examinations
            Route::prefix('examinations')->group(function (): void {
                Route::get('exams', [ExamController::class, 'index']);
                Route::get('exams/{exam}', [ExamController::class, 'show']);
                Route::middleware('role:school_owner,super_admin,school_admin,admin')->group(function (): void {
                    Route::post('exams', [ExamController::class, 'store']);
                    Route::put('exams/{exam}', [ExamController::class, 'update']);
                    Route::patch('exams/{exam}', [ExamController::class, 'update']);
                    Route::delete('exams/{exam}', [ExamController::class, 'destroy']);
                    Route::patch('exams/{exam}/status', [ExamController::class, 'updateStatus']);
                    Route::get('exams/{exam}/submissions', [ExamResultController::class, 'submissions']);
                    Route::patch('submissions/{submission}/review', [ExamResultController::class, 'review']);
                    Route::get('exams/{exam}/results', [ExamResultController::class, 'index']);
                    Route::post('exams/{exam}/results/process', [ExamResultController::class, 'process']);
                });
                Route::put('exams/{exam}/policy', [ExamResultController::class, 'updatePolicy'])
                    ->middleware('role:school_owner,super_admin');
                Route::get('exams/{exam}/gradebook', [ExamGradebookController::class, 'show']);
                Route::get('exams/{exam}/my-submissions', [ExamGradebookController::class, 'mySubmissions']);
                Route::post('exams/{exam}/assessments', [ExamGradebookController::class, 'storeAssessment']);
                Route::post('exams/{exam}/submissions', [ExamGradebookController::class, 'submit']);
                Route::delete('assessments/{assessment}', [ExamGradebookController::class, 'destroyAssessment']);
                Route::post('assessments/{assessment}/marks', [ExamGradebookController::class, 'saveAssessmentMarks']);
                Route::get('grading-scales', [ExaminationController::class, 'gradingScales']);
                Route::post('grading-scales', [ExaminationController::class, 'storeGradingScale']);
                Route::get('exam-types', [ExaminationController::class, 'examTypes']);
                Route::post('exam-types', [ExaminationController::class, 'storeExamType']);
                Route::get('assessment-schemes', [ExaminationController::class, 'assessmentSchemes']);
                Route::post('assessment-schemes', [ExaminationController::class, 'storeAssessmentScheme']);
                Route::put('assessment-schemes/{scheme}', [ExaminationController::class, 'updateAssessmentScheme']);
                Route::patch('assessment-schemes/{scheme}/toggle-lock', [ExaminationController::class, 'toggleLock']);
                Route::get('marks', [ExaminationController::class, 'marks']);
                Route::post('marks/bulk', [ExaminationController::class, 'bulkSaveMarks']);
            });
        });

        // Teachers & Staff Directory (Owner, Super Admin, School Admin/Admin)
        Route::middleware(['role:school_owner,super_admin,school_admin,admin'])->group(function (): void {
            Route::patch('/teachers/{teacher}/roles', [TeacherController::class, 'updateRoles']);
            Route::patch('/teachers/{teacher}/status', [TeacherController::class, 'updateStatus']);
            Route::apiResource('/teachers', TeacherController::class);
        });

        // Fees & Accounts (Owner, Super Admin, School Admin/Admin, Accountant)
        Route::middleware(['role:school_owner,super_admin,school_admin,admin,accountant'])->prefix('fees')->group(function (): void {
            Route::apiResource('categories', FeeCategoryController::class);
            Route::get('structures', [FeeController::class, 'structures']);
            Route::post('structures', [FeeController::class, 'storeStructure']);
            Route::post('structures/bulk', [FeeController::class, 'bulkStoreStructures']);
            Route::put('structures/{feeStructure}', [FeeController::class, 'updateStructure']);
            Route::patch('structures/{feeStructure}/status', [FeeController::class, 'toggleStructureStatus']);
            Route::delete('structures/{feeStructure}', [FeeController::class, 'destroyStructure']);
            Route::get('summary', [FeeController::class, 'summary']);
            Route::get('collections', [FeeController::class, 'collections']);
            Route::get('dues', [FeeController::class, 'dues']);
            Route::post('invoices', [FeeController::class, 'storeInvoice']);
            Route::post('invoices/{invoice}/pay', [FeeController::class, 'payInvoice']);
            Route::get('waivers', [FeeController::class, 'waivers']);
            Route::post('waivers', [FeeController::class, 'storeWaiver']);
            Route::patch('waivers/{waiver}/review', [FeeController::class, 'reviewWaiver']);
        });

        // Income & Expenses Ledger (Owner, Super Admin, School Admin/Admin, Accountant)
        Route::middleware(['role:school_owner,super_admin,school_admin,admin,accountant'])->prefix('finance')->group(function (): void {
            Route::get('overview', [FinanceEntryController::class, 'overview']);
            Route::get('transactions', [FinanceEntryController::class, 'transactions']);
            Route::get('reports', [FinanceEntryController::class, 'reports']);
            Route::get('entries/summary', [FinanceEntryController::class, 'summary']);
            Route::get('entries', [FinanceEntryController::class, 'index']);
            Route::post('entries', [FinanceEntryController::class, 'store']);
            Route::put('entries/{financeEntry}', [FinanceEntryController::class, 'update']);
            Route::delete('entries/{financeEntry}', [FinanceEntryController::class, 'destroy']);
        });

        // Admin & Owner Operational Dashboard
        Route::middleware(['role:school_owner,super_admin,school_admin,admin'])->group(function (): void {
            Route::get('/admin/dashboard', [DashboardController::class, 'adminOverview']);
        });

        // School Owner & Super Admin Governance Routes
        Route::middleware(['role:school_owner,super_admin'])->group(function (): void {
            // Dashboard & Executive Overview
            Route::get('/dashboard/metrics', [DashboardController::class, 'metrics']);
            Route::get('/dashboard/activities', [DashboardController::class, 'activities']);

            Route::get('/owner/school-profile', [SchoolProfileController::class, 'show']);
            Route::put('/owner/school-profile', [SchoolProfileController::class, 'update']);
            Route::apiResource('/owner/branches', BranchController::class);

            // Payroll
            Route::prefix('payroll')->group(function (): void {
                Route::get('grades', [PayrollController::class, 'grades']);
                Route::post('grades', [PayrollController::class, 'storeGrade']);
                Route::delete('grades/{grade}', [PayrollController::class, 'destroyGrade']);
                Route::get('cycles', [PayrollController::class, 'cycles']);
                Route::post('cycles/generate', [PayrollController::class, 'generateCycle']);
                Route::get('cycles/{cycle}', [PayrollController::class, 'showCycle']);
                Route::patch('cycles/{cycle}/approve', [PayrollController::class, 'approveCycle']);
                Route::patch('cycles/{cycle}/disburse', [PayrollController::class, 'disburseCycle']);
            });
        });

        // Exclusively School Owner Settings (no other role will ever have access)
        Route::middleware(['role:school_owner'])->prefix('owner/settings')->group(function (): void {
            Route::get('/', [OwnerSettingsController::class, 'index']);
            Route::put('/school', [OwnerSettingsController::class, 'updateSchool']);
            Route::put('/school-profile', [OwnerSettingsController::class, 'updateSchoolProfile']);
            Route::put('/working-days', [OwnerSettingsController::class, 'updateWorkingDays']);
            Route::put('/holidays', [OwnerSettingsController::class, 'syncHolidays']);
            Route::post('/holidays', [OwnerSettingsController::class, 'storeHoliday']);
            Route::delete('/holidays/{holiday}', [OwnerSettingsController::class, 'destroyHoliday']);
            Route::put('/personal', [OwnerSettingsController::class, 'updatePersonal']);
            Route::put('/password', [OwnerSettingsController::class, 'updatePassword']);
            Route::delete('/sessions/{tokenId}', [OwnerSettingsController::class, 'revokeSession']);
        });
    });
});
