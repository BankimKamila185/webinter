<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Source extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'source_type',
        'source_url',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'extracted_text',
        'processing_status',
        'status_message',
    ];

    protected $hidden = [
        'file_path',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(ExtractedFact::class);
    }
}
