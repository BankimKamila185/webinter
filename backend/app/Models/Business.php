<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Business extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'business_name',
        'city',
        'state',
        'country',
        'category',
        'description',
        'phone',
        'email',
        'address',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(Source::class)->latest();
    }

    public function facts(): HasMany
    {
        return $this->hasMany(ExtractedFact::class)->orderBy('fact_key')->latest();
    }

    public function researchCandidates(): HasMany
    {
        return $this->hasMany(ResearchCandidate::class)->orderByDesc('match_score');
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class)->latest();
    }
}
