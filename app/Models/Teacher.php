<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Teacher extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'branch_id',
        'user_id',
        'employee_id',
        'name',
        'name_bn',
        'photo_url',
        'category',
        'is_teacher',
        'role',
        'permissions',
        'initial_password',
        'email',
        'phone',
        'gender',
        'date_of_birth',
        'blood_group',
        'religion',
        'nid_number',
        'marital_status',
        'designation',
        'department',
        'qualification',
        'institution',
        'joining_date',
        'employment_type',
        'basic_salary',
        'experience_years',
        'father_name',
        'father_name_bn',
        'mother_name',
        'mother_name_bn',
        'emergency_contact_name',
        'emergency_contact_relation',
        'emergency_contact_phone',
        'present_address',
        'permanent_address',
        'bio_notes',
        'status',
        'inactive_at',
    ];

    protected function casts(): array
    {
        return [
            'is_teacher' => 'boolean',
            'permissions' => 'array',
            'initial_password' => 'encrypted',
            'date_of_birth' => 'date:Y-m-d',
            'joining_date' => 'date:Y-m-d',
            'inactive_at' => 'datetime',
            'basic_salary' => 'float',
            'present_address' => 'array',
            'permanent_address' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
