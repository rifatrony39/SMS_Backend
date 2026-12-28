<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SeatPlanController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['nullable', 'string'],
            'sessionYear' => ['nullable', 'string', 'max:32'],
            'sessionId' => ['nullable', 'string', 'max:32'],
            'examName' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $sessionYear = $validated['sessionYear'] ?? $validated['sessionId'] ?? null;

        $query = Student::with(['academicClass', 'section'])
            ->where('school_id', $this->schoolId($request))
            ->where('class_id', $validated['classId'])
            ->where('status', 'active');

        if (! empty($sessionYear) && $sessionYear !== 'all') {
            $query->where('session_year', $sessionYear);
        }

        if (! empty($validated['sectionId']) && $validated['sectionId'] !== 'all') {
            $query->where('section_id', $validated['sectionId']);
        }

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('first_name', 'ilike', "%{$search}%")
                    ->orWhere('last_name', 'ilike', "%{$search}%")
                    ->orWhere('roll_number', 'ilike', "%{$search}%")
                    ->orWhere('admission_number', 'ilike', "%{$search}%");
            });
        }

        $students = $query->orderBy('roll_number')->get();
        $examName = $validated['examName'] ?? 'Term Examination';

        $cards = $students->map(fn (Student $s, int $index): array => [
            'seatNumber' => 'SEAT-' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
            'examName' => $examName,
            'studentId' => (string) $s->id,
            'admissionNumber' => $s->admission_number,
            'rollNumber' => $s->roll_number,
            'studentName' => trim("{$s->first_name} {$s->last_name}"),
            'studentNameBn' => $s->full_name_bn,
            'photoUrl' => $s->photo_url,
            'className' => $s->academicClass?->name,
            'sectionName' => $s->section?->name,
            'sessionYear' => $s->session_year,
            'roomNumber' => $s->section?->room_number,
        ])->values()->all();

        return $this->success($cards, 'Seat plan generated');
    }
}
