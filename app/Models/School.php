<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'name_bn',
        'domain',
        'custom_domain',
        'subdomain',
        'eiin_number',
        'board',
        'established_year',
        'institution_type',
        'division',
        'district',
        'upazila',
        'post_code',
        'email',
        'phone',
        'hotline_phone',
        'website_url',
        'address',
        'status',
        'branding',
        'settings',
        'working_days',
    ];

    protected function casts(): array
    {
        return [
            'branding' => 'array',
            'settings' => 'array',
            'working_days' => 'array',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(SchoolHoliday::class);
    }
}
