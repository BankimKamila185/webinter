<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Website extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    public const ALLOWED_THEMES = ['modern', 'minimal', 'professional', 'elegant'];

    protected $fillable = [
        'business_id',
        'website_name',
        'slug',
        'theme',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(WebsiteSection::class)->orderBy('position');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(WebsiteVersion::class)->orderByDesc('version_number');
    }

    public function aiGenerations(): HasMany
    {
        return $this->hasMany(AiGeneration::class)->latest();
    }
}
