<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\School;
use App\Models\SchoolHoliday;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicCalendarController extends Controller
{
    use ApiResponse, ResolvesSchool;

    private function formatHoliday(SchoolHoliday $holiday): array
    {
        return [
            'id' => (string) $holiday->id,
            'academicYear' => $holiday->academic_year ?? ($holiday->start_date?->format('Y') ?? date('Y')),
            'name' => $holiday->name,
            'nameBn' => $holiday->name_bn ?? $holiday->name,
            'startDate' => $holiday->start_date?->format('Y-m-d'),
            'endDate' => $holiday->end_date?->format('Y-m-d'),
            'days' => $holiday->days,
            'type' => $holiday->type,
        ];
    }

    private function resolveAcademicYear(Request $request, int $schoolId, ?string $fallbackDate = null): string
    {
        $year = $request->input('academicYear')
            ?? $request->input('sessionId')
            ?? $request->input('session')
            ?? $request->query('academicYear')
            ?? $request->query('sessionId')
            ?? $request->query('session');

        if ($year !== null && $year !== '' && $year !== 'all') {
            return (string) $year;
        }

        if ($fallbackDate) {
            return Carbon::parse($fallbackDate)->format('Y');
        }

        return (string) (AcademicSession::where('school_id', $schoolId)
            ->orderByDesc('is_current')
            ->orderByDesc('id')
            ->value('name') ?? date('Y'));
    }

    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $school = School::findOrFail($schoolId);

        $requestedYear = $request->query('academicYear')
            ?? $request->query('sessionId')
            ?? $request->query('session');

        $academicYear = ($requestedYear !== null && $requestedYear !== '' && $requestedYear !== 'all')
            ? (string) $requestedYear
            : null;

        $query = SchoolHoliday::where('school_id', $schoolId);
        if ($academicYear !== null) {
            $query->where('academic_year', $academicYear);
        }

        $holidays = $query->orderBy('start_date')->get();

        $formatted = $holidays->map(fn (SchoolHoliday $h): array => $this->formatHoliday($h))->all();
        $totalDays = (int) $holidays->sum('days');

        $byType = [
            'National' => $holidays->where('type', 'National')->count(),
            'Religious' => $holidays->where('type', 'Religious')->count(),
            'Vacation' => $holidays->where('type', 'Vacation')->count(),
            'Institutional' => $holidays->where('type', 'Institutional')->count(),
        ];

        return $this->success([
            'academicYear' => $academicYear ?? 'all',
            'workingDays' => $school->working_days ?? [],
            'holidays' => $formatted,
            'summary' => [
                'totalHolidays' => count($formatted),
                'totalDays' => $totalDays,
                'byType' => $byType,
            ],
        ], 'Academic calendar retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'academicYear' => ['nullable', 'string', 'max:32'],
            'sessionId' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'startDate' => ['required', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
            'type' => ['required', 'in:National,Religious,Vacation,Institutional'],
        ]);

        $start = Carbon::parse($validated['startDate']);
        $end = ! empty($validated['endDate']) ? Carbon::parse($validated['endDate']) : $start;
        $days = (int) $start->diffInDays($end) + 1;
        $academicYear = $this->resolveAcademicYear($request, $schoolId, $start->toDateString());

        $holiday = SchoolHoliday::create([
            'school_id' => $schoolId,
            'academic_year' => $academicYear,
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? $validated['name'],
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $days,
            'type' => $validated['type'],
        ]);

        return $this->success($this->formatHoliday($holiday), 'Holiday added successfully', 201);
    }

    public function update(Request $request, SchoolHoliday $holiday): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($holiday->school_id !== $schoolId, 404);

        $validated = $request->validate([
            'academicYear' => ['nullable', 'string', 'max:32'],
            'sessionId' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'startDate' => ['required', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
            'type' => ['required', 'in:National,Religious,Vacation,Institutional'],
        ]);

        $start = Carbon::parse($validated['startDate']);
        $end = ! empty($validated['endDate']) ? Carbon::parse($validated['endDate']) : $start;
        $days = (int) $start->diffInDays($end) + 1;
        $academicYear = $validated['academicYear']
            ?? $validated['sessionId']
            ?? $holiday->academic_year
            ?? $start->format('Y');

        $holiday->update([
            'academic_year' => (string) $academicYear,
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? $validated['name'],
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $days,
            'type' => $validated['type'],
        ]);

        return $this->success($this->formatHoliday($holiday), 'Holiday updated successfully');
    }

    public function destroy(Request $request, SchoolHoliday $holiday): JsonResponse
    {
        abort_if($holiday->school_id !== $this->schoolId($request), 404);
        $holiday->delete();

        return $this->success(null, 'Holiday removed successfully');
    }
}
