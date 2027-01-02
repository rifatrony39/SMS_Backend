<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteGalleryItem extends Model
{
    protected $fillable = [
        'school_id',
        'album_id',
        'type',
        'title',
        'url',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function album(): BelongsTo
    {
        return $this->belongsTo(WebsiteGalleryAlbum::class, 'album_id');
    }
}
