<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteSection extends Model
{
    use HasFactory;

    public const ALLOWED_TYPES = [
        'hero',
        'about',
        'services',
        'products',
        'menu',
        'gallery',
        'features',
        'contact',
        'location',
        'footer',
    ];

    protected $fillable = [
        'website_id',
        'section_type',
        'section_title',
        'content_json',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'content_json' => 'array',
            'position' => 'integer',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
