<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_id',
        'version_number',
        'snapshot_json',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_json' => 'array',
            'version_number' => 'integer',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
