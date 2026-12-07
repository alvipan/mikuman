<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Models\Voucher;
use App\Services\MikrotikService;
use Illuminate\Console\Command;

class PruneOrphanVouchers extends Command
{
    protected $signature = 'voucher:prune-orphans
                            {server_id? : ID server (opsional, default semua server aktif)}
                            {--dry-run : Tampilkan saja tanpa menghapus}
                            {--pattern= : Regex username voucher. Default: ^[A-HJ-NP-Z2-9]+$}
                            {--min-length=4 : Panjang minimum username}
                            {--max-length=16 : Panjang maksimum username}
                            {--force : Lewati konfirmasi}';

    protected $description = 'Hapus user MikroTik (User Manager) yang tidak punya record voucher di database';

    public function handle(): int
    {
        $servers = $this->argument('server_id')
            ? Router::query()->whereKey($this->argument('server_id'))->get()
            : Router::query()->server()->active()->get();

        if ($servers->isEmpty()) {
            $this->warn('Tidak ada server ditemukan.');
            return self::SUCCESS;
        }

        $dryRun  = (bool) $this->option('dry-run');
        $pattern = $this->option('pattern') ?? '^[A-HJ-NP-Z2-9]+$';
        $minLen  = (int) $this->option('min-length');
        $maxLen  = (int) $this->option('max-length');

        foreach ($servers as $server) {
            $this->info("Server: {$server->name} (id={$server->id})");

            try {
                $this->processServer($server, $pattern, $minLen, $maxLen, $dryRun);
            } catch (\Throwable $e) {
                $this->error("  Gagal: {$e->getMessage()}");
            }

            $this->newLine();
        }

        return self::SUCCESS;
    }

    protected function processServer(
        Router $server,
        string $pattern,
        int $minLen,
        int $maxLen,
        bool $dryRun,
    ): void {
        $mikrotik = new MikrotikService($server);

        // Ambil semua user dari MikroTik.
        $users = collect($mikrotik->get('/user'))
            ->filter(fn($u) => ! empty($u['name']) && ! empty($u['.id']));

        if ($users->isEmpty()) {
            $this->line('  Tidak ada user di MikroTik.');
            return;
        }

        // Kumpulkan nama user yang ADA di DB (match pola saja biar query ringan).
        $knownNames = $users
            ->pluck('name')
            ->filter(fn($n) => preg_match("/{$pattern}/", $n)
                && strlen($n) >= $minLen
                && strlen($n) <= $maxLen)
            ->values();

        $existingInDb = Voucher::query()
            ->where('server_id', $server->id)
            ->whereIn('username', $knownNames)
            ->pluck('username')
            ->flip();

        // Kandidat orphan: cocok pola & tidak ada di DB.
        $candidates = $users
            ->filter(function ($u) use ($pattern, $minLen, $maxLen, $existingInDb) {
                $name = $u['name'];
                return preg_match("/{$pattern}/", $name)
                    && strlen($name) >= $minLen
                    && strlen($name) <= $maxLen
                    && ! isset($existingInDb[$name]);
            })
            ->values();

        if ($candidates->isEmpty()) {
            $this->line('  Tidak ada voucher orphan.');
            return;
        }

        $this->warn("  Ditemukan {$candidates->count()} kandidat orphan:");
        $this->table(
            ['Username', '.id'],
            $candidates->map(fn($u) => [$u['name'], $u['.id']])->all()
        );

        if ($dryRun) {
            $this->line('  [dry-run] Tidak ada yang dihapus.');
            return;
        }

        if (! $this->option('force') && ! $this->confirm('Hapus semua kandidat di atas?', false)) {
            $this->line('  Dibatalkan.');
            return;
        }

        // Ambil semua user-profile sekali untuk efisiensi.
        $profiles = collect($mikrotik->get('/user-profile'))
            ->filter(fn($p) => ! empty($p['.id']) && ! empty($p['user']));

        $deleted = 0;
        $failed  = 0;

        foreach ($candidates as $user) {
            $name = $user['name'];
            $userId = $user['.id'];

            try {
                // 1. Hapus relasi user-profile dulu.
                $profiles->where('user', $name)->each(function ($profile) use ($mikrotik) {
                    $mikrotik->delete('/user-profile/' . $profile['.id']);
                });

                // 2. Hapus user.
                $mikrotik->delete('/user/' . $userId);

                $this->line("  ✓ {$name}");
                $deleted++;
            } catch (\Throwable $e) {
                $this->error("  ✗ {$name}: {$e->getMessage()}");
                $failed++;
            }
        }

        $this->info("  Selesai. Dihapus: {$deleted}, gagal: {$failed}.");
    }
}
