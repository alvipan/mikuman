<?php

namespace App\Services;

use App\Models\Router;
use Illuminate\Support\Collection;

class SessionService
{
    public function __construct(
        protected Router $router
    ) {}

    /**
     * Mengambil semua sesi aktif mentah dari MikroTik.
     */
    public function active(?string $groupFilter = null): Collection
    {
        $mikrotik = new MikrotikService($this->router);

        $activeSessions = collect($mikrotik->get('session') ?? [])
            ->filter(fn(array $s) => ($s['active'] ?? 'false') == 'true');

        // Jika perlu filter berdasarkan group (opsional)
        if ($groupFilter && $groupFilter !== 'all') {
            $activeUsernames = $activeSessions->pluck('user')->filter()->unique()->all();

            // Ambil data user untuk cek group
            $users = collect($mikrotik->get('user') ?? [])
                ->whereIn('name', $activeUsernames)
                ->keyBy('name');

            $activeSessions = $activeSessions->filter(function ($session) use ($groupFilter, $users) {
                $user = $users->get($session['user'] ?? '');
                return ($user['group'] ?? '') === $groupFilter;
            });
        }

        return $activeSessions->values();
    }
}
