<?php

namespace App\Services;

use App\Models\Router;
use RuntimeException;

class NasSetupService
{
    protected MikrotikService $nasApi;
    protected MikrotikService $serverApi;

    public function __construct(
        protected Router $nas,
        protected Router $server,
    ) {
        if (! $nas->isNas()) {
            throw new RuntimeException(
                'Router yang dipilih bukan NAS.'
            );
        }

        if (! $server->isServer()) {
            throw new RuntimeException(
                'Router tujuan bukan RADIUS Server.'
            );
        }

        $this->nasApi = new MikrotikService($nas, true);
        $this->serverApi = new MikrotikService($server);
    }

    /**
     * Jalankan satu tahapan setup.
     */
    public function runStep(string $step): void
    {
        try {
            match ($step) {
                'connection' => $this->checkConnection(),
                'radius' => $this->setupRadius(),
                'incoming' => $this->setupIncoming(),
                'services' => $this->setupServices(),
                'verification' => $this->verifySetup(),
                default => throw new RuntimeException(
                    "Tahapan setup NAS tidak dikenal: {$step}"
                ),
            };
        } catch (\Throwable $e) {
            logger()->error('NAS setup step failed', [
                'nas_id' => $this->nas->id,
                'server_id' => $this->server->id,
                'step' => $step,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Port CoA milik masing-masing NAS.
     */
    protected function coaPort(): int
    {
        return $this->nas->coa_port ?: 3799;
    }

    /**
     * Tes koneksi API ke NAS.
     */
    protected function checkConnection(): void
    {
        $this->nasApi->get('/system/resource');
    }

    /**
     * Tambahkan atau perbarui konfigurasi RADIUS pada NAS.
     */
    protected function setupRadius(): void
    {
        $radiusEntries = collect(
            $this->nasApi->get('/radius') ?? []
        );

        $existing = $radiusEntries->first(
            fn(array $item) => ($item['address'] ?? null) === $this->server->address
        );

        $data = [
            'service' => 'hotspot,ppp',
            'address' => $this->server->address,
            'secret' => $this->nas->shared_secret,
            'authentication-port' => '1812',
            'accounting-port' => '1813',
            'timeout' => '3s',
            'disabled' => 'false',
        ];

        if ($existing) {
            $id = $existing['.id'] ?? null;

            if (! $id) {
                throw new RuntimeException(
                    'ID konfigurasi RADIUS pada NAS tidak ditemukan.'
                );
            }

            logger()->info('NAS setup RADIUS: PATCH', [
                'id' => $id,
                'address' => $this->server->address,
            ]);

            $this->nasApi->patch('/radius/' . $id, $data);

            return;
        }

        logger()->info('NAS setup RADIUS: POST', [
            'address' => $this->server->address,
        ]);

        $this->nasApi->put('/radius', $data);
    }

    /**
     * Aktifkan RADIUS incoming untuk menerima CoA.
     */
    protected function setupIncoming(): void
    {
        $this->nasApi->post('/radius/incoming/set', [
            'accept' => 'true',
            'port' => (string) $this->coaPort(),
        ]);
    }

    /**
     * Aktifkan penggunaan RADIUS untuk PPP dan Hotspot.
     */
    protected function setupServices(): void
    {
        // Aktifkan RADIUS untuk PPP
        $this->nasApi->post('/ppp/aaa/set', [
            'use-radius' => 'true',
            'accounting' => 'true',
        ]);

        // Aktifkan RADIUS pada seluruh Hotspot Profile
        $profiles = collect(
            $this->nasApi->get('/ip/hotspot/profile') ?? []
        );

        foreach ($profiles as $profile) {
            $id = $profile['.id'] ?? null;

            if (! $id) {
                continue;
            }

            $this->nasApi->patch(
                '/ip/hotspot/profile/' . $id,
                [
                    'use-radius' => 'true',
                ]
            );
        }
    }

    /**
     * Verifikasi konfigurasi NAS.
     */
    protected function verifySetup(): void
    {
        $this->verifyRadius();
        $this->verifyIncoming();
        $this->verifyPppAaa();
        $this->verifyHotspotProfiles();
    }

    protected function verifyRadius(): void
    {
        $radiusEntries = collect(
            $this->nasApi->get('/radius') ?? []
        );

        $radius = $radiusEntries->first(
            fn(array $item) => ($item['address'] ?? null) === $this->server->address
        );

        if (! $radius) {
            throw new RuntimeException(
                'Konfigurasi RADIUS pada NAS tidak ditemukan.'
            );
        }

        if ($this->isTrue($radius['disabled'] ?? false)) {
            throw new RuntimeException(
                'Konfigurasi RADIUS pada NAS masih disabled.'
            );
        }

        if ((string) ($radius['authentication-port'] ?? '') !== '1812') {
            throw new RuntimeException(
                'Authentication port RADIUS tidak sesuai.'
            );
        }

        if ((string) ($radius['accounting-port'] ?? '') !== '1813') {
            throw new RuntimeException(
                'Accounting port RADIUS tidak sesuai.'
            );
        }
    }

    protected function verifyIncoming(): void
    {
        $incoming = $this->nasApi->get('/radius/incoming');

        if (! $this->isTrue($incoming['accept'] ?? false)) {
            throw new RuntimeException(
                'RADIUS incoming belum aktif pada NAS.'
            );
        }

        if ((int) ($incoming['port'] ?? 0) !== $this->coaPort()) {
            throw new RuntimeException(
                'CoA port RADIUS incoming NAS tidak sesuai.'
            );
        }
    }

    protected function verifyPppAaa(): void
    {
        $pppAaa = $this->nasApi->get('/ppp/aaa');

        if (! $this->isTrue($pppAaa['use-radius'] ?? false)) {
            throw new RuntimeException(
                'PPP AAA belum menggunakan RADIUS.'
            );
        }

        if (! $this->isTrue($pppAaa['accounting'] ?? false)) {
            throw new RuntimeException(
                'PPP accounting belum aktif.'
            );
        }
    }

    protected function verifyHotspotProfiles(): void
    {
        $profiles = collect(
            $this->nasApi->get('/ip/hotspot/profile') ?? []
        );

        foreach ($profiles as $profile) {
            if (! $this->isTrue($profile['use-radius'] ?? false)) {
                throw new RuntimeException(
                    'Hotspot Profile ' .
                        ($profile['name'] ?? '-') .
                        ' belum menggunakan RADIUS.'
                );
            }
        }
    }

    protected function isTrue(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
