<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reseller extends Authenticatable
{
    protected $fillable = [
        'server_id',
        'name',
        'username',
        'password',
        'phone',
        'address',
        'credit_limit',
        'is_active',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'credit_limit' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Router::class, 'server_id');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(ResellerLedger::class);
    }

    protected function balance(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (array_key_exists('current_balance', $this->attributes)) {
                    return (float) $this->attributes['current_balance'];
                }

                $latest = ResellerLedger::where('reseller_id', $this->id)
                    ->orderByDesc('id')
                    ->value('balance');

                return (float) ($latest ?? 0);
            }
        );
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
