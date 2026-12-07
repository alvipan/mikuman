<?php

namespace App\Services;

use App\Models\Package;
use App\Models\Reseller;
use App\Models\Router;
use App\Models\Voucher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class VoucherService
{
    protected MikrotikService $mikrotik;

    protected string $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        protected Router $server
    ) {
        if (! $server->isServer()) {
            throw new InvalidArgumentException('VoucherService harus menggunakan router bertipe server.');
        }
        $this->mikrotik = new MikrotikService($server);
    }

    // ===================== GENERATE =====================

    public function generateBatch(
        Package $package,
        int $numberOfUsers = 1,
        ?Reseller $reseller = null,
        array $options = []
    ): Collection {
        $this->ensurePackageValid($package);
        $this->ensureResellerValid($reseller);

        if ($numberOfUsers < 1 || $numberOfUsers > 200) {
            throw new InvalidArgumentException('Jumlah voucher harus antara 1 sampai 200.');
        }

        $length = (int) ($options['username_length'] ?? 6);
        $prefix = strtoupper($options['username_prefix'] ?? '');

        if ($length < 4 || $length > 16) {
            throw new InvalidArgumentException('Panjang username harus antara 4 sampai 16 karakter.');
        }
        if (strlen($prefix) >= $length) {
            throw new InvalidArgumentException('Panjang prefix harus lebih pendek dari panjang username.');
        }

        $batchId = (string) Str::ulid();
        $now = now();

        // Generate username unik dalam batch + pastikan tidak ada di DB.
        $usernames = $this->generateUniqueUsernames($numberOfUsers, $length, $prefix);

        $rows = array_map(fn($username) => [
            'remote_id' => null,
            'batch_id' => $batchId,
            'server_id' => $this->server->id,
            'package_id' => $package->id,
            'reseller_id' => $reseller?->id,
            'username' => $username,
            'password' => $username,
            'status' => 'unused',
            'synced_at' => null,
            'sync_error' => null,
            'base_price' => $package->base_price,
            'selling_price' => $package->selling_price,
            'created_at' => $now,
            'updated_at' => $now,
        ], $usernames);

        DB::transaction(fn() => Voucher::insert($rows));

        return Voucher::where('batch_id', $batchId)->get();
    }

    /**
     * Generate N username unik. Cek keberadaan di DB sekali per iterasi
     * (bukan per username), untuk skala besar.
     *
     * @return array<int, string>
     */
    protected function generateUniqueUsernames(int $count, int $length, string $prefix): array
    {
        $usernames = [];
        $maxAttempts = $count * 20;
        $attempts = 0;

        while (count($usernames) < $count) {
            if (++$attempts > $maxAttempts) {
                throw new RuntimeException(
                    'Gagal menghasilkan username unik. Perbesar panjang username atau ubah prefix.'
                );
            }

            $candidate = $prefix . $this->randomString($length - strlen($prefix));

            if (isset($usernames[$candidate])) {
                continue;
            }

            $usernames[$candidate] = $candidate;
        }

        // Cek tumbukan dengan DB dalam satu query.
        $existing = Voucher::query()
            ->whereIn('username', array_values($usernames))
            ->pluck('username')
            ->all();

        foreach ($existing as $hit) {
            unset($usernames[$hit]);
        }

        // Kalau ada yang terbuang karena tumbukan, generate ulang sisanya.
        if (count($usernames) < $count) {
            $remaining = $count - count($usernames);

            return array_merge(
                array_values($usernames),
                $this->generateUniqueUsernames($remaining, $length, $prefix),
            );
        }

        return array_values($usernames);
    }

    protected function randomString(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $this->characters[random_int(0, strlen($this->characters) - 1)];
        }
        return $out;
    }

    // ===================== SYNC =====================

    public function syncToUserManager(
        Voucher|iterable $vouchers,
        bool $throwOnError = false
    ): Collection {
        $vouchers = $vouchers instanceof Voucher ? collect([$vouchers]) : collect($vouchers);
        $synced = collect();
        $errors = [];

        foreach ($vouchers as $voucher) {
            if ((string) $voucher->server_id !== (string) $this->server->id) {
                $msg = "Voucher {$voucher->id} bukan milik server ini.";
                $voucher->forceFill(['sync_error' => $msg])->save();
                $errors[] = $msg;
                continue;
            }

            // Sudah tersinkron penuh → skip.
            if ($voucher->synced_at !== null && $voucher->remote_id !== null) {
                $synced->push($voucher);
                continue;
            }

            $package = $voucher->package;
            if (! $package || (string) $package->server_id !== (string) $this->server->id) {
                $msg = "Paket untuk voucher {$voucher->id} tidak valid.";
                $voucher->forceFill(['sync_error' => $msg])->save();
                $errors[] = $msg;
                continue;
            }

            if (! $package->remote_id) {
                $msg = "Paket '{$package->name}' belum tersinkron ke User Manager (remote_id kosong). Sync paket terlebih dahulu.";
                $voucher->forceFill(['sync_error' => $msg])->save();
                $errors[] = $msg;
                continue;
            }

            try {
                $remoteId = $this->createUserInUserManager($voucher, $package);

                $voucher->forceFill([
                    'synced_at' => now(),
                    'remote_id' => $remoteId,
                    'sync_error' => null,
                ])->save();

                $synced->push($voucher);
            } catch (Throwable $e) {
                $msg = "Gagal sinkron voucher {$voucher->username}: {$e->getMessage()}";
                $voucher->forceFill(['sync_error' => $msg])->save();
                $errors[] = $msg;
            }
        }

        if ($throwOnError && ! empty($errors)) {
            throw new RuntimeException(implode('; ', $errors));
        }

        return $synced;
    }

    public function syncBatch(string $batchId, bool $throwOnError = false): Collection
    {
        return $this->syncToUserManager(
            Voucher::query()
                ->where('batch_id', $batchId)
                ->where('server_id', $this->server->id)
                ->get(),
            $throwOnError,
        );
    }

    /**
     * Buat / pastikan user ada di User Manager. Return remote_id user (.id).
     */
    protected function createUserInUserManager(Voucher $voucher, Package $package): string
    {
        // 1. Cari user: by remote_id dulu, fallback by name.
        $existing = $voucher->remote_id
            ? $this->findUserById($voucher->remote_id)
            : null;

        if (! $existing) {
            $existing = $this->findUserByName($voucher->username);
        }

        // 2. Create kalau belum ada.
        if (! $existing) {
            try {
                $this->mikrotik->put('user', [
                    'name' => $voucher->username,
                    'password' => $voucher->password,
                    'group' => 'hotspot',
                    'disabled' => 'false',
                ]);
            } catch (Throwable $e) {
                if (! str_contains($e->getMessage(), 'already exists')) {
                    throw $e;
                }
            }

            $existing = $this->findUserByName($voucher->username);
        } elseif (! empty($existing['.id'])) {
            // Sudah ada → update password & enabled (idempotent).
            try {
                $this->mikrotik->patch('user/' . $existing['.id'], [
                    'password' => $voucher->password,
                    'disabled' => 'false',
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        if (! $existing || empty($existing['.id'])) {
            throw new RuntimeException("User {$voucher->username} gagal dibuat di User Manager.");
        }

        $remoteId = $existing['.id'];

        // 3. Pasang / pastikan user-profile.
        $this->ensureUserProfile($voucher->username, $package->remote_id);

        return $remoteId;
    }

    /**
     * Pastikan user-profile terpasang dengan profile yang benar.
     *
     * Catatan penting:
     *  - Field 'user' di user-profile = USERNAME, bukan .id user.
     *  - user-profile TIDAK support PATCH → pakai DELETE + PUT.
     */
    protected function ensureUserProfile(string $username, string $remoteProfileId): void
    {
        $relations = $this->mikrotik->get('user-profile');

        // Sudah terpasang dengan profile yang sama?
        foreach ($relations as $row) {
            if (
                ($row['user'] ?? null) === $username
                && ($row['profile'] ?? null) === $remoteProfileId
            ) {
                return;
            }
        }

        // Hapus relasi lama yang user-nya sama (beda profile).
        foreach ($relations as $row) {
            if (($row['user'] ?? null) === $username && ! empty($row['.id'])) {
                try {
                    $this->mikrotik->delete('user-profile/' . $row['.id']);
                } catch (Throwable $e) {
                    if (! $this->isNotFound($e)) {
                        report($e);
                    }
                }
            }
        }

        // Buat relasi baru.
        $this->mikrotik->put('user-profile', [
            'user' => $username,
            'profile' => $remoteProfileId,
        ]);
    }

    // ===================== DELETE =====================

    public function delete(Voucher $voucher): void
    {
        if ((string) $voucher->server_id !== (string) $this->server->id) {
            throw new RuntimeException('Voucher bukan milik server ini.');
        }

        if ($voucher->synced_at !== null) {
            $this->deleteFromUserManager($voucher);
        }

        $voucher->delete();
    }

    protected function deleteFromUserManager(Voucher $voucher): void
    {
        // 1. Hapus relasi user-profile (filter by USERNAME, bukan remote_id).
        foreach ($this->mikrotik->get('user-profile') as $row) {
            if (($row['user'] ?? null) === $voucher->username && ! empty($row['.id'])) {
                try {
                    $this->mikrotik->delete('user-profile/' . $row['.id']);
                } catch (Throwable $e) {
                    if (! $this->isNotFound($e)) {
                        report($e);
                    }
                }
            }
        }

        // 2. Hapus user.
        $user = $voucher->remote_id
            ? $this->findUserById($voucher->remote_id)
            : $this->findUserByName($voucher->username);

        if ($user && ! empty($user['.id'])) {
            try {
                $this->mikrotik->delete('user/' . $user['.id']);
            } catch (Throwable $e) {
                if (! $this->isNotFound($e)) {
                    report($e);
                }
            }
        }
    }

    // ===================== HELPERS =====================

    protected function findUserByName(string $username): ?array
    {
        return collect($this->mikrotik->get('user'))
            ->first(fn($u) => ($u['name'] ?? null) === $username) ?: null;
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

    protected function isNotFound(Throwable $e): bool
    {
        $msg = $e->getMessage();

        return str_contains($msg, '404') || str_contains($msg, 'not found');
    }

    protected function ensurePackageValid(Package $package): void
    {
        if ((string) $package->server_id !== (string) $this->server->id) {
            throw new InvalidArgumentException('Paket bukan milik server ini.');
        }
        if ($package->type !== 'hotspot' || ! $package->is_active) {
            throw new InvalidArgumentException('Paket tidak valid untuk server aktif.');
        }
    }

    protected function ensureResellerValid(?Reseller $reseller): void
    {
        if ($reseller && (
            (string) $reseller->server_id !== (string) $this->server->id
            || ! $reseller->is_active
        )) {
            throw new InvalidArgumentException('Reseller tidak valid atau tidak aktif.');
        }
    }
}
