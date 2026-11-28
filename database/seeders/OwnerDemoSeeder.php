<?php

namespace Database\Seeders;

use App\Models\AcademicClass;
use App\Models\AcademicSession;
use App\Models\AssessmentScheme;
use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\ExamTypeConfig;
use App\Models\FeeStructure;
use App\Models\GradingScale;
use App\Models\SalaryGrade;
use App\Models\School;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;

class OwnerDemoSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(
            ['code' => 'AL-HERA-01'],
            [
                'name' => 'Al-Hera Model Academy',
                'name_bn' => 'আল-হেরা মডেল একাডেমি',
                'domain' => 'alhera.sms.local',
                'subdomain' => 'alhera',
                'eiin_number' => '108452',
                'board' => 'Dhaka',
                'email' => 'info@alhera.edu.bd',
                'phone' => '+8801711000001',
                'address' => 'Mirpur-10, Dhaka-1216',
                'status' => 'active',
                'branding' => [
                    'primaryColor' => '#1e40af',
                    'accentColor' => '#10b981',
                    'schoolMotto' => 'Knowledge, Discipline & Excellence',
                ],
                'settings' => [
                    'currency' => 'BDT',
                    'currencySymbol' => '৳',
                    'timezone' => 'Asia/Dhaka',
                    'dateFormat' => 'DD/MM/YYYY',
                    'language' => 'en',
                ],
            ]
        );

        $mainBranch = Branch::firstOrCreate(
            ['school_id' => $school->id, 'code' => 'MAIN'],
            [
                'name' => 'Main Campus',
                'name_bn' => 'মূল ক্যাম্পাস',
                'address' => 'Mirpur-10, Dhaka-1216',
                'phone' => '+8801711000001',
                'email' => 'main@alhera.edu.bd',
                'is_main' => true,
                'is_active' => true,
            ]
        );

        $users = [
            ['name' => 'Engr. Rafiqul Islam (School Owner)', 'email' => 'owner@gmail.com', 'role' => 'school_owner', 'permissions' => ['*']],
            ['name' => 'Dr. Mahmuda Akhter (Principal / Admin)', 'email' => 'admin@gmail.com', 'role' => 'school_admin', 'permissions' => ['*']],
            ['name' => 'Platform Super Administrator', 'email' => 'superadmin@gmail.com', 'role' => 'super_admin', 'permissions' => ['*']],
            ['name' => 'Asaduzzaman Noor (Senior Mathematics Teacher)', 'email' => 'teacher@gmail.com', 'role' => 'teacher', 'permissions' => ['classes.read', 'attendance.write', 'marks.write']],
            ['name' => 'M. K. Rahman (Chief Accountant & Bursar)', 'email' => 'accountant@gmail.com', 'role' => 'accountant', 'permissions' => ['fees.*', 'accounts.*', 'payroll.*']],
        ];

        foreach ($users as $u) {
            User::firstOrCreate(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'password' => '12345678',
                    'role' => $u['role'],
                    'school_id' => $u['role'] === 'super_admin' ? null : $school->id,
                    'branch_id' => $u['role'] === 'super_admin' ? null : $mainBranch->id,
                    'permissions' => $u['permissions'],
                    'is_active' => true,
                ]
            );
        }

        AcademicSession::firstOrCreate(
            ['school_id' => $school->id, 'name' => '2026'],
            [
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_current' => true,
                'status' => 'active',
            ]
        );

        $teacher = Teacher::firstOrCreate(
            ['school_id' => $school->id, 'employee_id' => 'TCH-001'],
            [
                'branch_id' => $mainBranch->id,
                'name' => 'Asaduzzaman Noor',
                'name_bn' => 'আসাদুজ্জামান নূর',
                'category' => 'teacher',
                'email' => 'asad@alhera.edu.bd',
                'phone' => '+8801711111111',
                'gender' => 'male',
                'designation' => 'Senior Mathematics Teacher',
                'department' => 'Mathematics',
                'joining_date' => '2022-01-15',
                'employment_type' => 'full_time',
                'basic_salary' => 35000,
                'status' => 'active',
            ]
        );

        $class9 = AcademicClass::firstOrCreate(
            ['school_id' => $school->id, 'name' => 'Class 9'],
            [
                'name_bn' => 'নবম শ্রেণি',
                'numeric_order' => 9,
                'category' => 'Secondary',
                'group' => 'Science',
                'tuition_fee_default' => 2400,
            ]
        );

        $class10 = AcademicClass::firstOrCreate(
            ['school_id' => $school->id, 'name' => 'Class 10'],
            [
                'name_bn' => 'দশম শ্রেণি',
                'numeric_order' => 10,
                'category' => 'Secondary',
                'group' => 'Science',
                'tuition_fee_default' => 2500,
            ]
        );

        $section9A = ClassSection::firstOrCreate(
            ['school_id' => $school->id, 'class_id' => $class9->id, 'name' => 'Section A'],
            [
                'name_bn' => 'পদ্মা',
                'room_number' => 'Room 301',
                'capacity' => 50,
                'class_teacher_id' => $teacher->id,
            ]
        );

        ClassSection::firstOrCreate(
            ['school_id' => $school->id, 'class_id' => $class10->id, 'name' => 'Section A'],
            [
                'name_bn' => 'পদ্মা',
                'room_number' => 'Room 401',
                'capacity' => 45,
                'class_teacher_id' => $teacher->id,
            ]
        );

        Subject::firstOrCreate(
            ['school_id' => $school->id, 'class_id' => $class9->id, 'code' => '109'],
            [
                'name' => 'Mathematics',
                'name_bn' => 'সাধারণ গণিত',
                'type' => 'compulsory',
                'total_marks' => 100,
                'pass_marks' => 33,
                'cq_marks' => 70,
                'mcq_marks' => 30,
            ]
        );

        Student::firstOrCreate(
            ['school_id' => $school->id, 'admission_number' => 'ADM-2026-001'],
            [
                'branch_id' => $mainBranch->id,
                'roll_number' => '01',
                'first_name' => 'Tahmid',
                'last_name' => 'Hasan',
                'full_name_bn' => 'তাহমিদ হাসান',
                'gender' => 'male',
                'date_of_birth' => '2011-05-12',
                'session_year' => '2026',
                'class_id' => $class9->id,
                'section_id' => $section9A->id,
                'group_stream' => 'Science',
                'guardian_name' => 'Kamrul Hasan',
                'guardian_phone' => '+8801712345678',
                'status' => 'active',
            ]
        );

        $scale = GradingScale::firstOrCreate(
            ['school_id' => $school->id, 'name' => 'Bangladesh National Board Scale'],
            [
                'name_bn' => 'জাতীয় বোর্ড গ্রেডিং স্কেল',
                'is_default' => true,
                'tiers' => [
                    ['id' => 't1', 'letterGrade' => 'A+', 'gradePoint' => 5.0, 'minMark' => 80, 'maxMark' => 100, 'remarksEn' => 'Outstanding', 'remarksBn' => 'অসাধারণ'],
                    ['id' => 't2', 'letterGrade' => 'A', 'gradePoint' => 4.0, 'minMark' => 70, 'maxMark' => 79, 'remarksEn' => 'Excellent', 'remarksBn' => 'অতি উত্তম'],
                    ['id' => 't3', 'letterGrade' => 'A-', 'gradePoint' => 3.5, 'minMark' => 60, 'maxMark' => 69, 'remarksEn' => 'Very Good', 'remarksBn' => 'উত্তম'],
                    ['id' => 't4', 'letterGrade' => 'B', 'gradePoint' => 3.0, 'minMark' => 50, 'maxMark' => 59, 'remarksEn' => 'Good', 'remarksBn' => 'ভালো'],
                    ['id' => 't5', 'letterGrade' => 'C', 'gradePoint' => 2.0, 'minMark' => 40, 'maxMark' => 49, 'remarksEn' => 'Satisfactory', 'remarksBn' => 'সন্তোষজনক'],
                    ['id' => 't6', 'letterGrade' => 'D', 'gradePoint' => 1.0, 'minMark' => 33, 'maxMark' => 39, 'remarksEn' => 'Pass', 'remarksBn' => 'পাস'],
                    ['id' => 't7', 'letterGrade' => 'F', 'gradePoint' => 0.0, 'minMark' => 0, 'maxMark' => 32, 'remarksEn' => 'Fail', 'remarksBn' => 'অকৃতকার্য'],
                ],
            ]
        );

        ExamTypeConfig::firstOrCreate(
            ['school_id' => $school->id, 'code' => 'ANNUAL_FINAL'],
            [
                'name_en' => 'Annual Final Exam',
                'name_bn' => 'বার্ষিক পরীক্ষা',
                'category' => 'term',
                'default_max_marks' => 100,
                'has_cq_mcq_split' => true,
                'default_cq_marks' => 70,
                'default_mcq_marks' => 30,
                'default_practical_marks' => 0,
            ]
        );

        AssessmentScheme::firstOrCreate(
            ['school_id' => $school->id, 'name' => 'Secondary Assessment Scheme 2026'],
            [
                'name_bn' => 'মাধ্যমিক মূল্যায়ন কাঠামো ২০২৬',
                'academic_session' => '2026',
                'target_class' => 'Class 9-10 (Secondary)',
                'grading_scale_id' => $scale->id,
                'is_locked' => false,
                'weightages' => [],
                'component_rules' => [
                    'requireSeparatePass' => true,
                    'cqPassPercentage' => 33,
                    'mcqPassPercentage' => 33,
                    'practicalPassPercentage' => 33,
                    'overallPassPercentage' => 33,
                ],
                'fourth_subject' => ['enabled' => true, 'thresholdGP' => 2.0],
                'grace_mark' => ['enabled' => true, 'maxGraceMarks' => 2],
            ]
        );

        FeeStructure::firstOrCreate(
            ['school_id' => $school->id, 'name' => 'Monthly Tuition Fee (Class 9)'],
            [
                'name_bn' => 'মাসিক বেতন (নবম শ্রেণি)',
                'category' => 'tuition',
                'frequency' => 'monthly',
                'academic_year' => '2026',
                'class_applicability' => ['class_9'],
                'amount' => 2400,
                'due_day_of_month' => 10,
                'late_fine_amount' => 100,
                'is_active' => true,
            ]
        );

        SalaryGrade::firstOrCreate(
            ['school_id' => $school->id, 'grade_code' => 'GRADE-01'],
            [
                'title' => 'Senior Teacher Grade',
                'title_bn' => 'সিনিয়র শিক্ষক গ্রেড',
                'applicable_roles' => ['teacher'],
                'basic_salary' => 35000,
                'house_rent_allowance' => 7000,
                'medical_allowance' => 2000,
                'special_allowance' => 1000,
                'pf_deduction_percentage' => 5,
                'gross_salary' => 45000,
            ]
        );
    }
}
