<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Traits\ApiResponse;
use App\Traits\AuthorizesTeaching;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    use ApiResponse, AuthorizesTeaching, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sectionId' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $section = $this->section($request, (int) $validated['sectionId']);

        $records = StudentAttendance::where('section_id', $section->id)
            ->whereDate('date', $validated['date'])
            ->get()
            ->map(fn (StudentAttendance $a): array => [
                'studentId' => (string) $a->student_id,
                'isPresent' => $a->is_present,
            ])
            ->all();

        return $this->success($records, 'Attendance retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sectionId' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.studentId' => ['required', 'integer', 'distinct'],
            'entries.*.isPresent' => ['required', 'boolean'],
        ]);
        $section = $this->section($request, (int) $validated['sectionId']);

        $studentIds = array_column($validated['entries'], 'studentId');
        if (Student::where('section_id', $section->id)->whereIn('id', $studentIds)->count() !== count($studentIds)) {
            throw ValidationException::withMessages(['entries' => 'Some students do not belong to this section.']);
        }

        $now = now();
        StudentAttendance::upsert(
            array_map(fn (array $entry): array => [
                'school_id' => $section->school_id,
                'student_id' => $entry['studentId'],
                'section_id' => $section->id,
                'date' => $validated['date'],
                'is_present' => $entry['isPresent'],
                'recorded_by' => $request->user()->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $validated['entries']),
            ['student_id', 'date'],
            ['section_id', 'is_present', 'recorded_by', 'updated_at']
        );

        return $this->success(['savedCount' => count($studentIds)], 'Attendance saved');
    }

    private function section(Request $request, int $sectionId): ClassSection
    {
        $section = ClassSection::where('school_id', $this->schoolId($request))->findOrFail($sectionId);
        $this->authorizeClassTeacher($request, $section);

        return $section;
    }
}
