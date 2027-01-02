<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebsiteGalleryAlbum extends Model
{
    protected $fillable = [
        'school_id',
        'title',
        'event_name',
        'album_date',
        'cover_url',
    ];

    protected function casts(): array
    {
        return [
            'album_date' => 'date',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(WebsiteGalleryItem::class, 'album_id');
    }
}
