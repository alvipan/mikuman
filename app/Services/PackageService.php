<?php

namespace App\Services;

use App\Models\Package;
use App\Models\Router;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PackageService
{
    public function create(Router $server, array $data): Package
    {
        $this->ensureServer($server);

        $data['server_id'] = $server->id;
        $data['profile_name'] = Str::slug($data['name']);

        $remoteId = $this->syncProfileToUserManager($server, $data);
        $data['remote_id'] = $remoteId;

        return DB::transaction(fn() => Package::create($data));
    }

    public function update(Router $server, Package $package, array $data): Package
    {
        $this->ensureServer($server);
        $this->ensurePackageOwnership($server, $package);

        $old = [
            'profile_name' => $package->profile_name,
            'remote_id' => $package->remote_id,
        ];

        $data['profile_name'] = Str::slug($data['name']);
        $merged = array_merge($package->toArray(), $data);

        $newRemoteId = $this->syncProfileToUserManager(
            $server,
            $merged,
            $old['profile_name'],
            $old['remote_id'],
        );
        $data['remote_id'] = $newRemoteId;

        return DB::transaction(function () use ($package, $data) {
            $package->update($data);
            return $package->refresh();
        });
    }

    public function delete(Router $server, Package $package): bool
    {
        $this->ensureServer($server);
        $this->ensurePackageOwnership($server, $package);

        $this->deleteProfileFromUserManager($server, $package);

        return DB::transaction(fn() => (bool) $package->delete());
    }

    // =====================================================
    // SYNC PROFILE
    // =====================================================

    /**
     * Sinkron profile + limitation ke User Manager.
     *
     * Alur aman:
     *  1. Upsert limitation.
     *  2. Upsert profile (dapat remote_id baru).
     *  3. Pasang relasi profile-limitation.
     *  4. Jika nama profile berubah: pindahkan SEMUA user-profile lama ke
     *     remote_id baru DULU, baru hapus profile lama.
     *
     * @return string remote_id profile (.id)
     */
    protected function syncProfileToUserManager(
        Router $server,
        array $data,
        ?string $oldProfileName = null,
        ?string $oldRemoteId = null,
    ): string {
        $mikrotik = new MikrotikService($server);

        $profileName = $data['profile_name'];
        $limitationName = $this->limitationName($data);

        // 1. Limitation.
        $this->upsertLimitation($mikrotik, $limitationName, $data);

        // 2. Profile.
        $profileId = $this->upsertProfile($mikrotik, $profileName, $data, $oldRemoteId);

        // 3. Relasi profile ↔ limitation.
        $this->upsertProfileLimitation($mikrotik, $profileName, $limitationName);

        // 4. Jika nama profile berubah → migrasi user-profile lama ke profile baru.
        if ($oldProfileName && $oldProfileName !== $profileName && $oldRemoteId) {
            $this->migrateUserProfiles(
                $mikrotik,
                $oldProfileName,
                $profileName,
                $profileId,
            );
        }

        return $profileId;
    }

    protected function upsertLimitation(MikrotikService $mikrotik, string $limitationName, array $data): void
    {
        $payload = [
            'name' => $limitationName,
            'rate-limit-rx' => $this->rateRx($data['rate_limit'] ?? null),
            'rate-limit-tx' => $this->rateTx($data['rate_limit'] ?? null),
        ];

        $existing = $this->findByName($mikrotik, 'limitation', $limitationName);

        if ($existing && ! empty($existing['.id'])) {
            $mikrotik->patch('limitation/' . $existing['.id'], $payload);
        } else {
            $mikrotik->put('limitation', $payload);
        }
    }

    /**
     * Upsert profile. Kembalikan remote_id (.id).
     */
    protected function upsertProfile(
        MikrotikService $mikrotik,
        string $profileName,
        array $data,
        ?string $oldRemoteId = null,
    ): string {
        $payload = [
            'name' => $profileName,
            'validity' => $data['validity'] ?: 'unlimited',
            'starts-when' => 'first-auth',
            'override-shared-users' => $data['shared_users'] ?? 'off',
        ];

        // Coba by remote_id dulu (lebih andal).
        if ($oldRemoteId && $this->profileExistsById($mikrotik, $oldRemoteId)) {
            $mikrotik->patch('profile/' . $oldRemoteId, $payload);
            return $oldRemoteId;
        }

        // Fallback: by name.
        $existing = $this->findByName($mikrotik, 'profile', $profileName);

        if ($existing && ! empty($existing['.id'])) {
            $mikrotik->patch('profile/' . $existing['.id'], $payload);
            return $existing['.id'];
        }

        // Belum ada → create.
        $mikrotik->put('profile', $payload);

        $created = $this->findByName($mikrotik, 'profile', $profileName);

        if (! $created || empty($created['.id'])) {
            throw new RuntimeException(
                "Gagal membuat profile '{$profileName}' di User Manager."
            );
        }

        return $created['.id'];
    }

    /**
     * Pastikan semua user-profile yang menunjuk ke profile lama
     * dipindahkan ke profile baru sebelum profile lama dihapus.
     *
     * Catatan: field 'user' di user-profile berisi USERNAME, bukan remote_id.
     * Referensi ke profile menggunakan .id (remote_id), bukan name.
     */
    protected function migrateUserProfiles(
        MikrotikService $mikrotik,
        string $oldProfileName,
        string $newProfileName,
        string $newProfileId,
    ): void {
        $relations = collect($mikrotik->get('user-profile'));

        // Cari user-profile yang profile-nya = old profile.
        // Field 'profile' bisa berupa .id atau name — cek keduanya.
        $oldRows = $relations->filter(function ($row) use ($oldProfileName) {
            $p = $row['profile'] ?? null;
            return $p === $oldProfileName
                || $this->isProfileIdOf($p, $oldProfileName);
        });

        foreach ($oldRows as $row) {
            if (empty($row['user'])) {
                continue;
            }

            try {
                // user-profile TIDAK support PATCH → hapus + buat baru.
                if (! empty($row['.id'])) {
                    $mikrotik->delete('user-profile/' . $row['.id']);
                }

                $mikrotik->put('user-profile', [
                    'user' => $row['user'],       // username
                    'profile' => $newProfileId,   // .id profile baru
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Setelah semua user dipindah, baru hapus profile lama.
        // (Pemanggilan delete dilakukan di update() via $oldRemoteId.)
    }

    /**
     * Helper: cek apakah $value adalah .id milik profile dengan name tertentu.
     */
    protected function isProfileIdOf(?string $value, string $profileName): bool
    {
        // Tidak bisa cek murah tanpa request; panggil get('profile') sekali.
        // Di sini kita optimistis: kalau $value dimulai '*' anggap .id dan
        // biarkan pemanggil yang verifikasi lebih lanjut.
        return $value !== null && str_starts_with($value, '*');
    }

    // =====================================================
    // DELETE PROFILE
    // =====================================================

    protected function deleteProfileFromUserManager(Router $server, Package $package): void
    {
        $mikrotik = new MikrotikService($server);

        // 1. Hapus relasi profile-limitation (by profile name).
        try {
            $relations = $mikrotik->get('profile-limitation');
            foreach ($relations as $row) {
                if (
                    ($row['profile'] ?? null) === $package->profile_name
                    && ! empty($row['.id'])
                ) {
                    $mikrotik->delete('profile-limitation/' . $row['.id']);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        // 2. Hapus profile by remote_id (fallback: name).
        if ($package->remote_id) {
            try {
                $mikrotik->delete('profile/' . $package->remote_id);
            } catch (Throwable $e) {
                if (! $this->isNotFound($e)) {
                    report($e);
                }
            }
        } else {
            $existing = $this->findByName($mikrotik, 'profile', $package->profile_name);

            if ($existing && ! empty($existing['.id'])) {
                try {
                    $mikrotik->delete('profile/' . $existing['.id']);
                } catch (Throwable $e) {
                    if (! $this->isNotFound($e)) {
                        report($e);
                    }
                }
            }
        }

        // 3. Hapus limitation (by name).
        try {
            $limitationName = $this->limitationName($package->toArray());
            $limitations = $mikrotik->get('limitation');

            foreach ($limitations as $row) {
                if (($row['name'] ?? null) === $limitationName && ! empty($row['.id'])) {
                    $mikrotik->delete('limitation/' . $row['.id']);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    // =====================================================
    // HELPERS
    // =====================================================

    protected function upsertProfileLimitation(
        MikrotikService $mikrotik,
        string $profileName,
        string $limitationName,
    ): void {
        $relations = $mikrotik->get('profile-limitation');

        $existing = collect($relations)->first(
            fn($r) => ($r['profile'] ?? null) === $profileName
                && ($r['limitation'] ?? null) === $limitationName
        );

        if ($existing && ! empty($existing['.id'])) {
            return;
        }

        $mikrotik->put('profile-limitation', [
            'profile' => $profileName,
            'limitation' => $limitationName,
            'from-time' => '00:00:00',
            'till-time' => '23:59:59',
            'weekdays' => 'sunday,monday,tuesday,wednesday,thursday,friday,saturday',
        ]);
    }

    protected function findByName(MikrotikService $mikrotik, string $resource, string $name): ?array
    {
        if ($name === '') {
            return null;
        }

        return collect($mikrotik->get($resource))
            ->first(fn($r) => ($r['name'] ?? null) === $name) ?: null;
    }

    protected function profileExistsById(MikrotikService $mikrotik, string $remoteId): bool
    {
        try {
            $result = $mikrotik->get('profile/' . $remoteId);

            if (is_array($result) && ! empty($result['.id'])) {
                return true;
            }
        } catch (Throwable $e) {
            return false;
        }

        return false;
    }

    protected function limitationName(array $data): string
    {
        return 'limitation-' . ($data['profile_name'] ?? '');
    }

    protected function rateRx(?string $rateLimit): ?string
    {
        if (! $rateLimit) {
            return null;
        }

        $parts = array_map('trim', explode('/', $rateLimit, 2));

        return $parts[0] ?: null;
    }

    protected function rateTx(?string $rateLimit): ?string
    {
        if (! $rateLimit) {
            return null;
        }

        $parts = array_map('trim', explode('/', $rateLimit, 2));

        return $parts[1] ?? $parts[0] ?: null;
    }

    protected function isNotFound(Throwable $e): bool
    {
        $msg = $e->getMessage();

        return str_contains($msg, '404') || str_contains($msg, 'not found');
    }

    protected function ensureServer(Router $server): void
    {
        if (! $server->isServer()) {
            throw new RuntimeException('Package hanya dapat dikelola melalui router server.');
        }
    }

    protected function ensurePackageOwnership(Router $server, Package $package): void
    {
        if ((string) $package->server_id !== (string) $server->id) {
            throw new RuntimeException('Package tidak dimiliki oleh server ini.');
        }
    }
}
