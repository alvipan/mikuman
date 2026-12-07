<?php

namespace App\Services;

use App\Models\Router;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class NasService
{
    /**
     * Get all NAS belonging to a server.
     */
    public function all(Router $server): Collection
    {
        $this->ensureServer($server);

        return Router::query()
            ->nas()
            ->where('server_id', $server->id)
            ->with('server:id,name')
            ->latest()
            ->get();
    }

    /**
     * Find NAS belonging to a server.
     */
    public function find(Router $server, string $id): Router
    {
        $this->ensureServer($server);

        return Router::query()
            ->nas()
            ->where('server_id', $server->id)
            ->with('server')
            ->findOrFail($id);
    }

    /**
     * Create NAS and register it in User Manager.
     */
    public function create(Router $server, array $data): Router
    {
        $this->ensureServer($server);
        $this->validateData($data);

        $mikrotik = new MikrotikService($server);

        $existing = $this->findRemote(
            $mikrotik,
            $data['name']
        );

        if ($existing) {
            throw ValidationException::withMessages([
                'name' => 'NAS dengan nama tersebut sudah terdaftar di User Manager.',
            ]);
        }

        $response = $mikrotik->put(
            '/router',
            $this->payload($data)
        );

        if (empty($response['.id'])) {
            throw new RuntimeException(
                'User Manager tidak mengembalikan ID NAS.'
            );
        }

        return Router::create([
            ...$data,
            'type' => 'nas',
            'server_id' => $server->id,
        ]);
    }

    /**
     * Update NAS in User Manager and database.
     */
    public function update(
        Router $server,
        Router $nas,
        array $data
    ): Router {
        $this->ensureNas($server, $nas);
        $this->validateData(array_merge(
            $nas->only([
                'name',
                'username',
                'password',
                'address',
                'protocol',
                'shared_secret',
                'coa_port',
            ]),
            $data
        ));

        $mikrotik = new MikrotikService($server);

        // Cari NAS lama berdasarkan nama.
        $remote = $this->findRemote(
            $mikrotik,
            $nas->name
        );

        if (! $remote || empty($remote['.id'])) {
            throw new RuntimeException(
                'NAS tidak ditemukan di User Manager.'
            );
        }

        $data = array_merge(
            $nas->only([
                'name',
                'address',
                'protocol',
                'shared_secret',
                'coa_port',
            ]),
            $data
        );

        $mikrotik->patch(
            '/router/' . $remote['.id'],
            $this->payload($data)
        );

        $nas->fill($data);
        $nas->save();

        return $nas->refresh()->load('server');
    }

    /**
     * Delete NAS from User Manager and database.
     */
    public function delete(Router $server, Router $nas): bool
    {
        $this->ensureServer($server);
        $this->ensureNas($server, $nas);

        // Hapus konfigurasi RADIUS pada NAS.
        try {
            $nasApi = new MikrotikService($nas, true);

            $radiusEntries = collect($nasApi->get('/radius') ?? []);

            foreach ($radiusEntries as $radius) {
                if (($radius['address'] ?? null) !== $server->address) {
                    continue;
                }

                $id = $radius['.id'] ?? null;

                if ($id) {
                    $nasApi->delete('/radius/' . $id);
                }
            }
        } catch (\Throwable $e) {
            logger()->warning('Gagal menghapus konfigurasi RADIUS pada NAS.', [
                'nas_id' => $nas->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Hapus NAS dari User Manager.
        try {
            $serverApi = new MikrotikService($server);

            $remote = $this->findRemote($serverApi, $nas->name);

            if ($remote && ! empty($remote['.id'])) {
                $serverApi->delete('/router/' . $remote['.id']);
            }
        } catch (\Throwable $e) {
            logger()->warning('Gagal menghapus NAS dari User Manager.', [
                'nas_id' => $nas->id,
                'server_id' => $server->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Tetap hapus dari database.
        return (bool) $nas->delete();
    }

    /**
     * Synchronize NAS with User Manager.
     */
    public function sync(Router $server, Router $nas): bool
    {
        $this->ensureNas($server, $nas);

        $mikrotik = new MikrotikService($server);

        $remote = $this->findRemote(
            $mikrotik,
            $nas->name
        );

        if (! $remote) {
            $response = $mikrotik->put(
                '/router',
                $this->payload($nas->toArray())
            );

            if (empty($response['.id'])) {
                throw new RuntimeException(
                    'Gagal mendaftarkan ulang NAS.'
                );
            }

            return true;
        }

        $id = $remote['.id'] ?? null;

        if (! $id) {
            throw new RuntimeException(
                'ID NAS tidak ditemukan di User Manager.'
            );
        }

        $mikrotik->patch(
            '/router/' . $id,
            $this->payload($nas->toArray())
        );

        return true;
    }

    /**
     * Find remote NAS by name.
     */
    public function findRemote(
        MikrotikService $mikrotik,
        string $name
    ): ?array {
        foreach ($mikrotik->get('/router') ?? [] as $router) {
            if (($router['name'] ?? null) === $name) {
                return $router;
            }
        }

        return null;
    }

    /**
     * Find remote NAS by User Manager ID.
     */
    protected function findRemoteById(
        MikrotikService $mikrotik,
        ?string $remoteId
    ): ?array {
        if (! $remoteId) {
            return null;
        }

        foreach ($mikrotik->get('/router') ?? [] as $router) {
            if (($router['.id'] ?? null) === $remoteId) {
                return $router;
            }
        }

        return null;
    }

    /**
     * Remove NAS from User Manager.
     */
    protected function removeRemote(
        MikrotikService $mikrotik,
        Router $nas
    ): void {
        $remote = $this->findRemote(
            $mikrotik,
            $nas->name
        );

        if (! $remote) {
            return;
        }

        $id = $remote['.id'] ?? null;

        if (! $id) {
            throw new RuntimeException(
                'ID NAS tidak ditemukan di User Manager.'
            );
        }

        $mikrotik->delete('/router/' . $id);
    }

    /**
     * Build User Manager payload.
     */
    protected function payload(array $data): array
    {
        return [
            'name' => $data['name'],
            'address' => $data['address'],
            'protocol' => 'udp',
            'shared-secret' => $data['shared_secret'],
            'coa-port' => $data['coa_port'] ?? 3799,
        ];
    }

    /**
     * Validate NAS data.
     */
    protected function validateData(array $data): void
    {
        $errors = [];

        if (empty($data['name'])) {
            $errors['name'] = 'Nama NAS wajib diisi.';
        }

        if (empty($data['address'])) {
            $errors['address'] = 'Address NAS wajib diisi.';
        }

        if (! in_array($data['protocol'] ?? null, ['http', 'https'], true)) {
            $errors['protocol'] = 'Protocol NAS tidak valid.';
        }

        if (empty($data['shared_secret'])) {
            $errors['shared_secret'] = 'Shared secret wajib diisi.';
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Ensure router is an active RADIUS server.
     */
    protected function ensureServer(Router $server): void
    {
        if (! $server->isServer() || ! $server->is_active) {
            throw new RuntimeException(
                'RADIUS Server tidak tersedia atau tidak aktif.'
            );
        }
    }

    /**
     * Ensure NAS belongs to the selected server.
     */
    protected function ensureNas(
        Router $server,
        Router $nas
    ): void {
        $this->ensureServer($server);

        if (
            ! $nas->isNas() ||
            $nas->server_id !== $server->id
        ) {
            throw new RuntimeException(
                'NAS tidak ditemukan pada server ini.'
            );
        }
    }
}
