<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerLedger extends Model
{
    protected $fillable = [
        'reseller_id',
        'voucher_id',
        'type',
        'amount',
        'balance',
        'description',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance' => 'decimal:2',
    ];

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public static function balance(int $resellerId): float
    {
        $latest = self::where('reseller_id', $resellerId)
            ->orderByDesc('id')
            ->first();

        return $latest ? (float) $latest->balance : 0.0;
    }
}
