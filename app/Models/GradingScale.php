<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GradingScale extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'name',
        'name_bn',
        'is_default',
        'tiers',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'tiers' => 'array',
        ];
    }
}
