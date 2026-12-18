<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    public const TYPE_RUN = 'run';
    public const TYPE_WALK = 'walk';

    protected $fillable = [
        'user_id',
        'type',
        'distance_m',
        'duration_seconds',
        'steps',
        'calories',
        'started_at',
        'ended_at',
        'share_with_community',
        'note',
    ];

    protected $casts = [
        'distance_m' => 'integer',
        'duration_seconds' => 'integer',
        'steps' => 'integer',
        'calories' => 'float',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'share_with_community' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function distanceKm(): float
    {
        return round($this->distance_m / 1000, 2);
    }
}
