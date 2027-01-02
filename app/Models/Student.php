<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'branch_id',
        'admission_number',
        'roll_number',
        'first_name',
        'last_name',
        'full_name_bn',
        'gender',
        'date_of_birth',
        'religion',
        'blood_group',
        'birth_registration_number',
        'photo_url',
        'session_year',
        'class_id',
        'section_id',
        'group_stream',
        'previous_school',
        'previous_session_due',
        'admission_type',
        'admission_date',
        'billing_start_month',
        'parents',
        'guardian_name',
        'guardian_phone',
        'present_address',
        'permanent_address',
        'medical_notes',
        'emergency_contact_phone',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'admission_date' => 'date:Y-m-d',
            'previous_session_due' => 'float',
            'parents' => 'array',
            'present_address' => 'array',
            'permanent_address' => 'array',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'section_id');
    }

    public function academicHistory(): HasMany
    {
        return $this->hasMany(StudentAcademicRecord::class, 'student_id');
    }

    /**
     * Effective billing start month (1-12, or 13 if billing starts after the session year).
     * Respects explicit billing_start_month (for existing students onboarded mid-session)
     * as well as admission_date for newly admitted students.
     */
    public function billingStartMonthForYear(int $sessionYearInt): int
    {
        if ($this->billing_start_month && preg_match('/^(\d{4})-(\d{2})$/', $this->billing_start_month, $m)) {
            $bYear = (int) $m[1];
            $bMonth = (int) $m[2];
            if ($bYear > $sessionYearInt) {
                return 13;
            }
            if ($bYear === $sessionYearInt) {
                return max(1, min(12, $bMonth));
            }

            return 1;
        }

        if ($this->admission_type !== 'new_admission') {
            return 1;
        }
        $admittedAt = $this->admission_date ?? $this->created_at;
        if (! $admittedAt) {
            return 1;
        }
        $admittedYear = (int) $admittedAt->format('Y');
        if ($admittedYear > $sessionYearInt) {
            return 13;
        }
        if ($admittedYear === $sessionYearInt) {
            return (int) $admittedAt->format('n');
        }

        return 1;
    }
}
