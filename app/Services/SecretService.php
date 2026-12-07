<?php

namespace App\Services;

use App\Models\Package;
use App\Models\Router;
use App\Models\Secret;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

class SecretService
{
    /**
     * Get all secrets for a server.
     */
    public function all(Router $server): Collection
    {
        $this->ensureServer($server);

        return Secret::query()
            ->where('server_id', $server->id)
            ->with('package')
            ->latest()
            ->get();
    }

    /**
     * Find secret within server.
     */
    public function find(Router $server, string $id): Secret
    {
        $this->ensureServer($server);

        return Secret::query()
            ->where('server_id', $server->id)
            ->with('package')
            ->findOrFail($id);
    }

    /**
     * Create PPPoE secret.
     */
    public function create(Router $server, array $data): Secret
    {
        $this->ensureServer($server);

        $data = $this->validateData($server, $data);

        $package = $this->getPackage($server, $data['package_id']);

        $startedAt = Carbon::parse($data['started_at'] ?? today());
        $billingDay = $startedAt->day;

        $profile = $package->profile_name;

        if (! $profile) {
            throw new RuntimeException('Profile User Manager pada paket belum tersedia.');
        }

        $api = new MikrotikService($server);

        // Create User Manager user.
        $api->put('/user', [
            'name' => $data['username'],
            'password' => $data['password'],
            'disabled' => 'false',
            'comment' => $data['name'] ?? '',
        ]);

        // Attach User Manager profile.
        $api->put('/user-profile', [
            'user' => $data['username'],
            'profile' => $profile,
        ]);

        return Secret::create([
            'server_id' => $server->id,
            'package_id' => $package->id,
            'username' => $data['username'],
            'password' => $data['password'],
            'name' => $data['name'] ?? null,
            'service' => 'pppoe',
            'profile' => $profile,
            'started_at' => $startedAt->toDateString(),
            'billing_day' => $billingDay,
            'next_due_at' => $this->nextDueDate($startedAt, $billingDay),
            'is_active' => true,
        ]);
    }

    /**
     * Update PPPoE secret.
     */
    public function update(
        Router $server,
        Secret $secret,
        array $data
    ): Secret {
        $this->ensureSecret($server, $secret);

        $data = $this->validateData($server, $data, $secret);

        $package = $this->getPackage($server, $data['package_id']);

        $profile = $package->profile_name;

        if (! $profile) {
            throw new RuntimeException('Profile User Manager pada paket belum tersedia.');
        }

        $api = new MikrotikService($server);

        $oldUsername = $secret->username;
        $remote = $this->findRemoteUser($api, $oldUsername);

        if (! $remote || empty($remote['.id'])) {
            throw new RuntimeException('Secret tidak ditemukan di User Manager.');
        }

        $payload = [
            'name' => $data['username'],
            'disabled' => 'false',
            'comment' => $data['name'] ?? '',
        ];

        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        $api->patch('/user/' . $remote['.id'], $payload);

        $this->syncRemoteProfile(
            $api,
            $oldUsername,
            $data['username'],
            $profile
        );

        $startedAt = Carbon::parse(
            $data['started_at'] ?? $secret->started_at
        );

        $billingDay = $secret->billing_day;

        $secret->update([
            'package_id' => $package->id,
            'username' => $data['username'],
            'password' => $data['password'] ?: $secret->password,
            'name' => $data['name'] ?? null,
            'profile' => $profile,
            'started_at' => $startedAt->toDateString(),
            'next_due_at' => $this->nextDueDate($startedAt, $billingDay),
        ]);

        return $secret->refresh()->load('package');
    }

    /**
     * Delete PPPoE secret.
     */
    public function delete(Router $server, Secret $secret): bool
    {
        $this->ensureSecret($server, $secret);

        $api = new MikrotikService($server);

        $this->deleteRemoteProfile($api, $secret->username);

        $remote = $this->findRemoteUser($api, $secret->username);

        if ($remote && ! empty($remote['.id'])) {
            $api->delete('/user/' . $remote['.id']);
        }

        return (bool) $secret->delete();
    }

    /**
     * Synchronize local secret with User Manager.
     */
    public function sync(Router $server, Secret $secret): bool
    {
        $this->ensureSecret($server, $secret);

        $api = new MikrotikService($server);

        $remote = $this->findRemoteUser($api, $secret->username);

        $payload = [
            'name' => $secret->username,
            'password' => $secret->password,
            'disabled' => $secret->is_active ? 'false' : 'true',
            'comment' => $secret->name ?? '',
        ];

        if ($remote && ! empty($remote['.id'])) {
            $api->patch('/user/' . $remote['.id'], $payload);
        } else {
            $api->put('/user', $payload);
        }

        $this->syncRemoteProfile(
            $api,
            $secret->username,
            $secret->username,
            $secret->profile
        );

        return true;
    }

    /**
     * Find remote User Manager user by username.
     */
    protected function findRemoteUser(
        MikrotikService $api,
        string $username
    ): ?array {
        return collect($api->get('/user') ?? [])
            ->first(
                fn(array $user) => ($user['name'] ?? null) === $username
            );
    }

    /**
     * Synchronize User Manager profile assignment.
     */
    protected function syncRemoteProfile(
        MikrotikService $api,
        string $oldUsername,
        string $newUsername,
        string $profile
    ): void {
        $profiles = collect($api->get('/user-profile') ?? []);

        $existing = $profiles->first(
            fn(array $item) => ($item['user'] ?? null) === $oldUsername
        );

        if ($existing && ! empty($existing['.id'])) {
            $api->patch('/user-profile/' . $existing['.id'], [
                'user' => $newUsername,
                'profile' => $profile,
            ]);

            return;
        }

        $api->put('/user-profile', [
            'user' => $newUsername,
            'profile' => $profile,
        ]);
    }

    /**
     * Delete User Manager profile assignment.
     */
    protected function deleteRemoteProfile(
        MikrotikService $api,
        string $username
    ): void {
        $profiles = collect($api->get('/user-profile') ?? []);

        foreach ($profiles as $profile) {
            if (($profile['user'] ?? null) !== $username) {
                continue;
            }

            if (! empty($profile['.id'])) {
                $api->delete('/user-profile/' . $profile['.id']);
            }
        }
    }

    /**
     * Validate secret data.
     */
    protected function validateData(
        Router $server,
        array $data,
        ?Secret $secret = null
    ): array {
        $validated = Validator::make($data, [
            'username' => [
                'required',
                'string',
                'max:255',
                Rule::unique('secrets', 'username')
                    ->where('server_id', $server->id)
                    ->ignore($secret?->id),
            ],
            'password' => [
                $secret ? 'nullable' : 'required',
                'string',
                'max:255',
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'package_id' => ['required', 'integer'],
            'started_at' => ['nullable', 'date'],
        ])->validate();

        return $validated;
    }

    /**
     * Get package belonging to selected server.
     */
    protected function getPackage(
        Router $server,
        int|string $packageId
    ): Package {
        return Package::query()
            ->where('server_id', $server->id)
            ->where('type', 'pppoe')
            ->findOrFail($packageId);
    }

    /**
     * Calculate next anniversary date.
     */
    protected function nextDueDate(
        Carbon $startedAt,
        int $billingDay
    ): string {
        $nextMonth = $startedAt->copy()->addMonthNoOverflow();

        $day = min(
            $billingDay,
            $nextMonth->daysInMonth
        );

        return $nextMonth
            ->day($day)
            ->toDateString();
    }

    /**
     * Ensure selected router is an active server.
     */
    protected function ensureServer(Router $server): void
    {
        if (! $server->isServer() || ! $server->is_active) {
            throw new RuntimeException('RADIUS Server tidak valid atau tidak aktif.');
        }
    }

    /**
     * Ensure secret belongs to selected server.
     */
    protected function ensureSecret(
        Router $server,
        Secret $secret
    ): void {
        $this->ensureServer($server);

        if (
            $secret->server_id !== $server->id ||
            $secret->service !== 'pppoe'
        ) {
            throw new RuntimeException('Secret tidak ditemukan pada server ini.');
        }
    }
}
