<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteNotice extends Model
{
    protected $fillable = [
        'school_id',
        'title',
        'category',
        'notice_date',
        'summary',
        'pdf_url',
        'published',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'notice_date' => 'date',
            'published' => 'boolean',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
