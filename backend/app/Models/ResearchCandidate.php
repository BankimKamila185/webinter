<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResearchCandidate extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'candidate_name',
        'city',
        'address',
        'category',
        'domain',
        'source_url',
        'snippet',
        'match_score',
        'selection_status',
    ];

    protected function casts(): array
    {
        return [
            'match_score' => 'float',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
