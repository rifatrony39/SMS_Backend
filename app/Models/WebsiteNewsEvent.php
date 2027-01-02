<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteNewsEvent extends Model
{
    protected $fillable = [
        'school_id',
        'type',
        'title',
        'event_date',
        'location',
        'featured',
        'image_url',
        'summary',
        'details',
        'published',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'featured' => 'boolean',
            'published' => 'boolean',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
