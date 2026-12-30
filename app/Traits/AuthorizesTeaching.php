<?php

namespace App\Traits;

use App\Models\ClassSection;
use App\Models\SubjectTeacherAllocation;
use App\Models\Teacher;
use Illuminate\Http\Request;

trait AuthorizesTeaching
{
    protected function isExamManager(Request $request): bool
    {
        $user = $request->user();
        $roles = array_merge([$user->role], is_array($user->permissions) ? $user->permissions : []);

        return array_intersect(['school_owner', 'super_admin', 'school_admin', 'admin'], $roles) !== [];
    }

    /**
     * Managers may act on any subject; teachers only on subjects allocated to them in the section.
     */
    protected function authorizeSubject(Request $request, int $schoolId, int $sectionId, int $subjectId): void
    {
        if ($this->isExamManager($request)) {
            return;
        }

        $isAllocated = SubjectTeacherAllocation::where('school_id', $schoolId)
            ->where('section_id', $sectionId)
            ->where('subject_id', $subjectId)
            ->whereIn('teacher_id', $this->teacherIds($request, $schoolId))
            ->exists();

        abort_unless($isAllocated, 403, 'You are not assigned to this subject and section.');
    }

    protected function authorizeClassTeacher(Request $request, ClassSection $section): void
    {
        if ($this->isExamManager($request)) {
            return;
        }

        abort_unless(
            in_array($section->class_teacher_id, $this->teacherIds($request, $section->school_id), true),
            403,
            'Only the assigned class teacher can manage attendance for this section.'
        );
    }

    /**
     * @return array<int, int>
     */
    protected function teacherIds(Request $request, int $schoolId): array
    {
        $user = $request->user();

        return Teacher::where('school_id', $schoolId)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('email', $user->email))
            ->pluck('id')
            ->all();
    }
}
