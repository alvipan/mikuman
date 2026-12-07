<?php

namespace App\Services;

use App\Models\Router;
use App\Models\Voucher;
use App\Models\ResellerLedger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class VoucherUsageService
{
    protected MikrotikService $mikrotik;

    public function __construct(
        protected Router $server
    ) {
        if (! $server->isServer()) {
            throw new InvalidArgumentException(
                'VoucherUsageService harus menggunakan router bertipe server.'
            );
        }
        $this->mikrotik = new MikrotikService($server);
    }

    // =====================================================
    // PUBLIC API — BATCH (snapshot sekali, proses banyak)
    // =====================================================

    /**
     * Ambil snapshot dari MikroTik dalam 2 HTTP call:
     *  - semua user      (indexed by .id dan by name)
     *  - semua sesi      (grouped by username, inner value = array)
     *
     * @return array{0: array<string, array>, 1: array<string, array>, 2: array<string, array>}
     */
    public function fetchSnapshot(): array
    {
        $users = collect($this->mikrotik->get('user'))
            ->filter(fn($u) => ! empty($u['.id']) && ! empty($u['name']));

        $usersById = $users->keyBy(fn($u) => $u['.id'])->all();
        $usersByName = $users->keyBy(fn($u) => $u['name'])->all();

        // ⚠️ groupBy('user') menghasilkan Collection of Collection.
        // Kita ubah inner-nya jadi array supaya cocok dengan signature resolveUsageFromSnapshot().
        $sessionsByUser = collect($this->mikrotik->get('session'))
            ->filter(fn($s) => ! empty($s['user']))
            ->groupBy('user')
            ->map(fn(Collection $group) => $group->values()->all())
            ->all();

        return [$usersById, $usersByName, $sessionsByUser];
    }

    /**
     * Sinkron banyak voucher memakai snapshot. Tidak ada HTTP call.
     */
    public function syncUsageBatchWithSnapshot(
        iterable $vouchers,
        array $usersById,
        array $usersByName,
        array $sessionsByUser,
    ): int {
        $count = 0;

        foreach ($vouchers as $voucher) {
            if (empty($voucher->synced_at)) {
                continue;
            }

            try {
                $user = $this->resolveUserFromSnapshot($voucher, $usersById, $usersByName);

                $sessions = $this->normalizeSessions(
                    $sessionsByUser[$voucher->username] ?? []
                );

                $usage = $this->resolveUsageFromSnapshot($voucher, $user, $sessions);

                $this->persistUsage($voucher, $usage);
                $count++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $count;
    }

    // =====================================================
    // PUBLIC API — SINGLE (untuk showDetail)
    // =====================================================

    /**
     * Sinkron 1 voucher. Mengambil sesi user ini saja (filtered by name).
     */
    public function syncUsage(Voucher $voucher): Voucher
    {
        $usage = $this->resolveUsage($voucher);
        $this->persistUsage($voucher, $usage);

        return $voucher;
    }

    /**
     * Resolve usage untuk 1 voucher — mengambil snapshot mini untuk user ini saja.
     */
    public function resolveUsage(Voucher $voucher): array
    {
        $this->ensureServerOwns($voucher);

        if (empty($voucher->synced_at)) {
            return $this->emptyUsage();
        }

        // Cari user: prefer remote_id, fallback by name.
        $user = $voucher->remote_id
            ? $this->findUserById($voucher->remote_id)
            : null;

        if (! $user) {
            $user = $this->findUserByName($voucher->username);

            // Self-healing remote_id.
            if ($user && ! empty($user['.id']) && $voucher->remote_id !== $user['.id']) {
                $voucher->forceFill(['remote_id' => $user['.id']])->save();
            }
        } elseif ($voucher->remote_id === null && ! empty($user['.id'])) {
            $voucher->forceFill(['remote_id' => $user['.id']])->save();
        }

        if (! $user) {
            return $this->disabledUsage($voucher);
        }

        // Ambil sesi user ini saja.
        $sessions = collect($this->mikrotik->get('session'))
            ->filter(fn($s) => ($s['user'] ?? null) === $voucher->username)
            ->values()
            ->all();

        return $this->resolveUsageFromSnapshot($voucher, $user, $sessions);
    }

    // =====================================================
    // MONITOR — untuk modal detail
    // =====================================================

    public function getMonitor(Voucher $voucher): array
    {
        $this->ensureServerOwns($voucher);

        $user = $voucher->remote_id
            ? $this->findUserById($voucher->remote_id)
            : $this->findUserByName($voucher->username);

        if (! $user || empty($user['.id'])) {
            throw new RuntimeException('User voucher tidak ditemukan di User Manager.');
        }

        $result = $this->mikrotik->post('user/monitor', [
            '.id' => $user['.id'],
            'once' => '',
        ]);

        return array_is_list($result) ? ($result[0] ?? []) : $result;
    }

    // =====================================================
    // CORE — satu-satunya tempat logika status
    // =====================================================

    /**
     * @param  array<string, mixed>|null  $user
     * @param  array<int, array<string, mixed>>  $sessions
     * @return array{status:string, activated_at:?Carbon, expired_at:?Carbon, last_seen_at:?Carbon}
     */
    public function resolveUsageFromSnapshot(
        Voucher $voucher,
        ?array $user,
        array $sessions,
    ): array {
        if (empty($voucher->synced_at)) {
            return $this->emptyUsage();
        }

        if (! $user) {
            return $this->disabledUsage($voucher);
        }

        $sessions = collect($sessions);

        $activatedAt = $this->toCarbon($voucher->activated_at);
        $lastSeenAt = $this->toCarbon($voucher->last_seen_at);
        $expiredAt = $this->toCarbon($voucher->expired_at);

        // 1. activated_at — sesi paling awal.
        if (! $activatedAt && $sessions->isNotEmpty()) {
            $earliest = $sessions
                ->pluck('started')
                ->filter()
                ->sort()
                ->first();

            if ($earliest) {
                $activatedAt = Carbon::parse($earliest);
            }
        }

        // 2. Sesi aktif = field 'active' = 'true' (boolean true juga diterima).
        $active = $sessions->first(function ($s) {
            $v = $s['active'] ?? false;
            return $v === true || $v === 'true' || $v === 1 || $v === '1';
        });

        // 3. last_seen_at — now() kalau aktif, selain itu 'ended' terakhir.
        if ($active) {
            $lastSeenAt = now();
        } elseif ($sessions->isNotEmpty()) {
            $latestEnd = $sessions
                ->pluck('ended')
                ->filter()
                ->sortDesc()
                ->first();

            if ($latestEnd) {
                $lastSeenAt = Carbon::parse($latestEnd);
            }
        }

        // 4. expired_at — dari validity paket + activated_at.
        if (! $expiredAt && $activatedAt) {
            $validity = $this->resolvePackageValidity($voucher);
            if ($validity) {
                $expiredAt = $activatedAt->copy()->addSeconds($validity);
            }
        }

        // 5. Deteksi expired dari terminate-cause.
        $hasExpiredSession = $sessions->contains(function ($s) {
            if (empty($s['ended'])) {
                return false;
            }

            $cause = strtolower($s['terminate-cause'] ?? '');

            return in_array($cause, [
                'um-limits-reached',
                'session-timeout',
            ], true);
        });

        // 6. Tentukan status.
        $status = 'unused';

        if ($active) {
            $status = 'active';
        } elseif ($expiredAt && $expiredAt->isPast()) {
            $status = 'expired';
        } elseif ($hasExpiredSession && $activatedAt) {
            $status = 'expired';
        } elseif ($activatedAt) {
            $status = 'used';
        }

        return [
            'status' => $status,
            'activated_at' => $activatedAt,
            'expired_at' => $expiredAt,
            'last_seen_at' => $lastSeenAt,
        ];
    }

    // =====================================================
    // HELPERS
    // =====================================================

    protected function resolveUserFromSnapshot(
        Voucher $voucher,
        array $usersById,
        array $usersByName,
    ): ?array {
        if ($voucher->remote_id && isset($usersById[$voucher->remote_id])) {
            return $usersById[$voucher->remote_id];
        }

        return $usersByName[$voucher->username] ?? null;
    }

    /**
     * Normalisasi sesi dari snapshot menjadi array polos.
     * Tahan terhadap Collection, array, atau null.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeSessions(mixed $sessions): array
    {
        if ($sessions instanceof Collection) {
            return $sessions->values()->all();
        }

        if (is_array($sessions)) {
            return array_values($sessions);
        }

        return [];
    }

    /**
     * Simpan hasil usage ke voucher. Tahan string / null / Carbon.
     *
     * @param  array{status:string, activated_at:mixed, expired_at:mixed, last_seen_at:mixed}  $usage
     */
    protected function persistUsage(Voucher $voucher, array $usage): void
    {
        $oldStatus = $voucher->status;
        $newStatus = $usage['status'];

        $voucher->forceFill([
            'status' => $newStatus,
            'activated_at' => $this->toCarbon($usage['activated_at']),
            'expired_at' => $this->toCarbon($usage['expired_at']),
            'last_seen_at' => $this->toCarbon($usage['last_seen_at']),
        ])->save();

        // Panggil fungsi pencatatan komisi
        $this->recordCommission($voucher, $oldStatus, $newStatus);
    }

    protected function recordCommission(Voucher $voucher, string $oldStatus, string $newStatus): void
    {
        $wasUnused = ($oldStatus === 'unused');
        $isNowUsed = in_array($newStatus, ['active', 'used', 'expired']);

        if (!$voucher->reseller_id || !$wasUnused || !$isNowUsed) {
            return;
        }

        $commission = $voucher->selling_price - $voucher->base_price;

        if ($commission <= 0) {
            return;
        }

        // Gunakan DB Transaction untuk mencegah bentrok
        DB::transaction(function () use ($voucher, $commission) {

            // 1. Ambil saldo terakhir dari ledger (lock baris terakhir agar antri jika ada proses lain)
            $lastLedger = ResellerLedger::where('reseller_id', $voucher->reseller_id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $currentBalance = $lastLedger ? (float) $lastLedger->balance : 0.0;

            // 2. Hitung saldo baru
            $newBalance = $currentBalance + $commission;

            // 3. Buat record baru
            ResellerLedger::create([
                'reseller_id' => $voucher->reseller_id,
                'voucher_id' => $voucher->id,
                'type' => 'commission',
                'amount' => $commission,
                'balance' => $newBalance,
                'description' => "Komisi dari voucher {$voucher->username}",
            ]);
        });
    }

    protected function toCarbon(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        try {
            return Carbon::parse((string) $value);
        } catch (Throwable $e) {
            return null;
        }
    }

    protected function resolvePackageValidity(Voucher $voucher): ?int
    {
        $package = $voucher->package;

        if (! $package || ! $package->validity) {
            return null;
        }

        return $this->parseRouterOsTime($package->validity);
    }

    protected function parseRouterOsTime(string|int $value): int
    {
        if (is_numeric($value)) {
            return (int) $value;
        }

        $seconds = 0;
        preg_match_all('/(\d+)([wdhms])/', strtolower($value), $m, PREG_SET_ORDER);

        foreach ($m as [, $n, $u]) {
            $seconds += match ($u) {
                'w' => (int) $n * 604800,
                'd' => (int) $n * 86400,
                'h' => (int) $n * 3600,
                'm' => (int) $n * 60,
                's' => (int) $n,
            };
        }

        return $seconds;
    }

    protected function findUserById(string $remoteId): ?array
    {
        try {
            $result = $this->mikrotik->get('user/' . $remoteId);
        } catch (Throwable $e) {
            return null;
        }

        if (array_is_list($result)) {
            $result = $result[0] ?? null;
        }

        return is_array($result) && ! empty($result['.id']) ? $result : null;
    }

    protected function findUserByName(string $username): ?array
    {
        return collect($this->mikrotik->get('user'))
            ->first(fn($u) => ($u['name'] ?? null) === $username) ?: null;
    }

    protected function ensureServerOwns(Voucher $voucher): void
    {
        if ((string) $voucher->server_id !== (string) $this->server->id) {
            throw new RuntimeException('Voucher bukan milik server ini.');
        }
    }

    protected function emptyUsage(): array
    {
        return [
            'status' => 'unused',
            'activated_at' => null,
            'expired_at' => null,
            'last_seen_at' => null,
        ];
    }

    protected function disabledUsage(Voucher $voucher): array
    {
        return [
            'status' => 'disabled',
            'activated_at' => $this->toCarbon($voucher->activated_at),
            'expired_at' => $this->toCarbon($voucher->expired_at),
            'last_seen_at' => null,
        ];
    }
}
