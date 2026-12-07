<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Router extends Model
{
    use HasUlids;

    protected $fillable = [
        'type',
        'name',
        'server_id',
        'protocol',
        'address',
        'port',
        'username',
        'password',
        'shared_secret',
        'coa_port',
        'is_active',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'shared_secret' => 'encrypted',
            'is_active' => 'boolean',
            'coa_port' => 'integer',
            'port' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function server(): BelongsTo
    {
        return $this->belongsTo(self::class, 'server_id');
    }

    public function routers(): HasMany
    {
        return $this->hasMany(self::class, 'server_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class, 'server_id');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class, 'server_id');
    }

    public function secrets(): HasMany
    {
        return $this->hasMany(Secret::class, 'server_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Query Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeServer($query)
    {
        return $query->where('type', 'server');
    }

    public function scopeNas($query)
    {
        return $query->where('type', 'nas');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function isServer(): bool
    {
        return $this->type === 'server';
    }

    public function isNas(): bool
    {
        return $this->type === 'nas';
    }
}
