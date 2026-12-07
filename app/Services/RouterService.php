<?php

namespace App\Services;

use App\Models\Router;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RouterService
{
    public function __construct(
        protected NasService $nasService
    ) {}

    /**
     * Get all routers.
     */
    public function all(): Collection
    {
        return Router::query()
            ->with('server:id,name,type')
            ->latest()
            ->get();
    }

    /**
     * Find router.
     */
    public function find(string $id): Router
    {
        return Router::with('server')->findOrFail($id);
    }

    /**
     * Get all active RADIUS servers.
     */
    public function servers(): LengthAwarePaginator
    {
        return Router::query()
            ->server()
            ->withCount('routers')
            ->latest()
            ->paginate(10);
    }

    /**
     * Get all NAS.
     */
    public function nas(): Collection
    {
        return $this->nasService->all();
    }

    /**
     * Create router.
     */
    public function create(array $data): Router
    {
        $this->validateServer($data);

        return DB::transaction(fn() => Router::create($data));
    }

    /**
     * Update router.
     */
    public function update(Router $router, array $data): Router
    {
        if (! $router->isServer()) {
            throw ValidationException::withMessages([
                'router' => 'Gunakan NasService untuk mengubah NAS.',
            ]);
        }

        $this->validateServer(array_merge(
            $router->getAttributes(),
            $data
        ));

        if ($router->routers()->exists()) {
            if (isset($data['is_active']) && ! $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => 'Server masih memiliki NAS yang terhubung.',
                ]);
            }
        }

        return DB::transaction(function () use ($router, $data) {
            $router->update($data);

            return $router->refresh();
        });
    }

    /**
     * Delete router.
     */
    public function delete(Router $router): bool
    {
        if (! $router->isServer()) {
            throw ValidationException::withMessages([
                'router' => 'Gunakan NasService untuk menghapus NAS.',
            ]);
        }

        if ($router->routers()->exists()) {
            throw ValidationException::withMessages([
                'router' => 'Server tidak dapat dihapus karena masih memiliki NAS.',
            ]);
        }

        return DB::transaction(fn() => (bool) $router->delete());
    }

    /**
     * Validate RADIUS server configuration.
     */
    protected function validateServer(array $data): void
    {
        if (($data['type'] ?? null) !== 'server') {
            throw ValidationException::withMessages([
                'type' => 'RouterService hanya menangani router bertipe server.',
            ]);
        }

        if (! in_array($data['protocol'] ?? null, ['http', 'https'], true)) {
            throw ValidationException::withMessages([
                'protocol' => 'Protocol server harus HTTP atau HTTPS.',
            ]);
        }

        foreach (['name', 'address', 'port', 'username', 'password'] as $field) {
            if (empty($data[$field])) {
                throw ValidationException::withMessages([
                    $field => "Kolom {$field} wajib diisi.",
                ]);
            }
        }

        if (! empty($data['server_id'])) {
            throw ValidationException::withMessages([
                'server_id' => 'Server tidak boleh memiliki parent server.',
            ]);
        }
    }
}
