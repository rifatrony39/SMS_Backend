<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicClass extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'name',
        'name_bn',
        'numeric_order',
        'category',
        'group',
        'groups',
        'tuition_fee_default',
        'admission_fee_default',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'numeric_order' => 'integer',
            'groups' => 'array',
            'tuition_fee_default' => 'float',
            'admission_fee_default' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(ClassSection::class, 'class_id');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'class_id');
    }
}
