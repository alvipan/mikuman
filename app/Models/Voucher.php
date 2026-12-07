<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Voucher extends Model
{
    protected $fillable = [
        'remote_id',
        'batch_id',
        'server_id',
        'package_id',
        'reseller_id',
        'username',
        'password',
        'status',
        'synced_at',
        'sync_error',
        'activated_at',
        'expired_at',
        'last_seen_at',
        'base_price',
        'selling_price',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'string',
            'activated_at' => 'datetime',
            'expired_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'base_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Router::class, 'server_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function scopeUnused($query)
    {
        return $query->where('status', 'unused');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeExpired($query)
    {
        return $query->where('status', 'expired');
    }

    public function scopeDisabled($query)
    {
        return $query->where('status', 'disabled');
    }

    public function getProfitAttribute(): string
    {
        return bcsub(
            (string) $this->selling_price,
            (string) $this->base_price,
            2
        );
    }
}
