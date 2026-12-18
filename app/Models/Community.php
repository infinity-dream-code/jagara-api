<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Community extends Model
{
    public const TYPE_RT = 'rt';
    public const TYPE_RW = 'rw';
    public const TYPE_DESA = 'desa';
    public const TYPE_INSTANSI = 'instansi';
    public const TYPE_FAMILY = 'family';
    public const TYPE_OTHER = 'other';

    /** @return list<string> */
    public static function types(): array
    {
        return [
            self::TYPE_RT,
            self::TYPE_RW,
            self::TYPE_DESA,
            self::TYPE_INSTANSI,
            self::TYPE_FAMILY,
            self::TYPE_OTHER,
        ];
    }

    public function isFamily(): bool
    {
        return $this->type === self::TYPE_FAMILY;
    }


    protected $fillable = [
        'code',
        'name',
        'type',
        'province',
        'regency',
        'district',
        'village',
        'rw',
        'rt',
        'address_text',
        'owner_user_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function rosterEntries(): HasMany
    {
        return $this->hasMany(CommunityRosterEntry::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CommunityMembership::class);
    }

    public function joinRequests(): HasMany
    {
        return $this->hasMany(CommunityJoinRequest::class);
    }
}
