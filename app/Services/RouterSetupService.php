<?php

namespace App\Services;

use App\Models\Router;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class RouterSetupService
{
    protected MikrotikService $mikrotik;

    protected array $steps = [
        'connection' => 'Cek koneksi API',
        'settings' => 'Setup pengaturan User Manager',
        'nas' => 'Mendaftarkan router sebagai NAS lokal',
        'radius' => 'Membuat konfigurasi RADIUS client lokal',
        'groups' => 'Membuat User Groups',
        'verification' => 'Memverifikasi konfigurasi',
    ];

    public function __construct(protected Router $router)
    {
        if (! $router->isServer()) {
            throw new InvalidArgumentException(
                'RouterSetupService hanya untuk router bertipe server.'
            );
        }

        $this->mikrotik = new MikrotikService($router);
    }

    /**
     * Menjalankan seluruh tahapan setup.
     */
    public function setup(callable $progress): void
    {
        foreach ($this->steps as $key => $label) {
            $progress([
                'key' => $key,
                'label' => $label,
                'status' => 'running',
                'message' => 'Sedang diproses...',
            ]);

            try {
                $this->runStep($key);

                $progress([
                    'key' => $key,
                    'label' => $label,
                    'status' => 'success',
                    'message' => 'Berhasil.',
                ]);
            } catch (Throwable $exception) {
                $progress([
                    'key' => $key,
                    'label' => $label,
                    'status' => 'failed',
                    'message' => $exception->getMessage(),
                ]);

                throw $exception;
            }
        }
    }

    /**
     * Menjalankan satu tahapan setup.
     */
    public function runStep(string $step): void
    {
        if (! array_key_exists($step, $this->steps)) {
            throw new InvalidArgumentException(
                "Tahapan setup {$step} tidak dikenal."
            );
        }

        match ($step) {
            'connection' => $this->checkConnection(),
            'settings' => $this->setupSettings(),
            'nas' => $this->setupNas(),
            'radius' => $this->setupRadiusClient(),
            'groups' => $this->setupGroups(),
            'verification' => $this->verifySetup(),
        };
    }

    /**
     * Mengambil daftar tahapan setup.
     */
    public function getSteps(): array
    {
        return $this->steps;
    }

    /**
     * Memastikan router dapat diakses melalui User Manager API.
     */
    protected function checkConnection(): void
    {
        $this->mikrotik->get('');
    }

    /**
     * Mengatur konfigurasi dasar User Manager.
     */
    protected function setupSettings(): void
    {
        $this->mikrotik->post('set', [
            'enabled' => 'yes',
            'authentication-port' => '1812',
            'accounting-port' => '1813',
            'use-profiles' => 'yes',
        ]);
    }

    /**
     * Memastikan router terdaftar sebagai NAS lokal.
     */
    protected function setupNas(): void
    {
        $secret = 'mikuman-secret';
        $routers = collect($this->mikrotik->get('router'));

        $exists = $routers->contains(
            fn(array $r) => ($r['address'] ?? null) === '127.0.0.1'
        );

        if (! $exists) {
            $this->mikrotik->put('router', [
                'name' => 'local-nas',
                'address' => '127.0.0.1',
                'shared-secret' => $secret,
            ]);
        }
    }

    /**
     * Memastikan RADIUS client lokal tersedia.
     */
    protected function setupRadiusClient(): void
    {
        $secret = 'mikuman-secret'; // Ha

        // endpoint /radius = endpoint lokal, wajib argumen kedua true
        $local = new MikrotikService($this->router, true);

        $radiusList = collect($local->get('radius'));

        $exists = $radiusList->contains(
            fn(array $r) => ($r['address'] ?? null) === '127.0.0.1'
        );

        if (! $exists) {
            $local->put('radius', [
                'address' => '127.0.0.1',
                'secret' => $secret,
                'service' => 'hotspot,ppp',
                'authentication-port' => '1812',
                'accounting-port' => '1813',
                'timeout' => '3s',
            ]);
        }
    }

    /**
     * Memastikan User Groups tersedia.
     */
    protected function setupGroups(): void
    {
        $groups = collect($this->mikrotik->get('user/group'));

        $requiredGroups = [
            'hotspot' => 'Mikuman Hotspot Users',
            'pppoe' => 'Mikuman PPPoE Users',
        ];

        foreach ($requiredGroups as $name => $comment) {
            $exists = $groups->contains(
                fn(array $group) => ($group['name'] ?? null) === $name
            );

            if (! $exists) {
                $this->mikrotik->put('user/group', [
                    'name' => $name,
                    'comment' => $comment,
                ]);
            }
        }
    }

    /**
     * Memastikan konfigurasi berhasil diterapkan.
     */
    protected function verifySetup(): void
    {
        // --- endpoint User Manager ---
        $settings = $this->mikrotik->get('');

        $expectedSettings = [
            'enabled' => 'true',
            'authentication-port' => '1812',
            'accounting-port' => '1813',
            'use-profiles' => 'true',
        ];

        foreach ($expectedSettings as $key => $expected) {
            if (($settings[$key] ?? null) !== $expected) {
                throw new RuntimeException(
                    "Verifikasi User Manager gagal pada pengaturan {$key}."
                );
            }
        }

        $nasAddresses = collect($this->mikrotik->get('router'))->pluck('address');
        if (! $nasAddresses->contains('127.0.0.1')) {
            throw new RuntimeException('NAS lokal belum terdaftar di User Manager.');
        }

        $groups = collect($this->mikrotik->get('user/group'))->pluck('name');
        foreach (['hotspot', 'pppoe'] as $group) {
            if (! $groups->contains($group)) {
                throw new RuntimeException("User Group {$group} belum tersedia.");
            }
        }

        // --- endpoint RouterOS lokal ---
        $local = new MikrotikService($this->router, true);

        $radiusAddresses = collect($local->get('radius'))->pluck('address');
        if (! $radiusAddresses->contains('127.0.0.1')) {
            throw new RuntimeException('RADIUS client lokal belum dikonfigurasi.');
        }
    }
}
