<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Package extends Model
{
    protected $fillable = [
        'remote_id',
        'server_id',
        'name',
        'type',
        'profile_name',
        'rate_limit',
        'shared_users',
        'validity',
        'base_price',
        'selling_price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'shared_users' => 'integer',
            'base_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Router::class, 'server_id');
    }

    public function scopeHotspot($query)
    {
        return $query->where('type', 'hotspot');
    }

    public function scopePppoe($query)
    {
        return $query->where('type', 'pppoe');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
