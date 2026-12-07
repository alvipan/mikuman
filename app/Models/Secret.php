<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Secret extends Model
{
    use HasUlids;

    protected $fillable = [
        'server_id',
        'package_id',
        'username',
        'password',
        'name',
        'service',
        'profile',
        'started_at',
        'billing_day',
        'next_due_at',
        'isolated_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'started_at' => 'date',
            'billing_day' => 'integer',
            'next_due_at' => 'date',
            'isolated_at' => 'datetime',
            'is_active' => 'boolean',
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

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    #[Scope]
    protected function isolated(Builder $query): void
    {
        $query->whereNotNull('isolated_at');
    }

    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->whereDate('next_due_at', '<', today());
    }

    public function isIsolated(): bool
    {
        return $this->isolated_at !== null;
    }

    public function isOverdue(): bool
    {
        return $this->next_due_at->isPast() && ! $this->next_due_at->isToday();
    }
}
