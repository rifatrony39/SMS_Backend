<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineAdmissionApplication extends Model
{
    protected $fillable = [
        'school_id',
        'tracking_code',
        'student_name',
        'guardian_name',
        'phone',
        'target_class',
        'previous_school',
        'date_of_birth',
        'status',
        'remarks',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
