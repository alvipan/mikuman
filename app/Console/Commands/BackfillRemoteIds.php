<?php

namespace App\Console\Commands;

use App\Models\Package;
use App\Models\Router;
use App\Models\Voucher;
use App\Services\MikrotikService;
use Illuminate\Console\Command;

class BackfillRemoteIds extends Command
{
    protected $signature = 'voucher:backfill-remote-ids
                            {server_id? : ID server (opsional)}
                            {--dry-run : Tampilkan saja tanpa menyimpan}';

    protected $description = 'Isi remote_id package & voucher dari MikroTik User Manager';

    public function handle(): int
    {
        $servers = $this->argument('server_id')
            ? Router::query()->whereKey($this->argument('server_id'))->get()
            : Router::query()->server()->active()->get();

        $dryRun = (bool) $this->option('dry-run');

        foreach ($servers as $server) {
            $this->info("Server: {$server->name} (id={$server->id})");

            try {
                $this->processServer($server, $dryRun);
            } catch (\Throwable $e) {
                $this->error("  Gagal: {$e->getMessage()}");
            }

            $this->newLine();
        }

        return self::SUCCESS;
    }

    protected function processServer(Router $server, bool $dryRun): void
    {
        $mikrotik = new MikrotikService($server);

        // ============================================
        // 1. BACKFILL PACKAGES
        // ============================================
        $this->line('  → Backfill packages…');

        $profiles = collect($mikrotik->get('profile'))
            ->filter(fn($p) => ! empty($p['name']) && ! empty($p['.id']))
            ->keyBy('name');

        $this->line("    Profile di MikroTik: " . $profiles->count());

        $pkgFilled = 0;
        $pkgMissing = [];

        Package::where('server_id', $server->id)
            ->whereNull('remote_id')
            ->each(function (Package $p) use ($profiles, $dryRun, &$pkgFilled, &$pkgMissing) {
                $row = $profiles->get($p->profile_name);

                if (! $row) {
                    $pkgMissing[] = "{$p->name} (profile: {$p->profile_name})";
                    return;
                }

                if (! $dryRun) {
                    $p->forceFill(['remote_id' => $row['.id']])->save();
                }
                $pkgFilled++;
            });

        $this->info("    Packages diisi: {$pkgFilled}" . ($dryRun ? ' (dry-run)' : ''));

        foreach ($pkgMissing as $m) {
            $this->warn("    ✗ Tidak ditemukan di MikroTik: {$m}");
        }

        // ============================================
        // 2. BACKFILL VOUCHERS
        // ============================================
        $this->line('  → Backfill vouchers…');

        $users = collect($mikrotik->get('user'))
            ->filter(fn($u) => ! empty($u['name']) && ! empty($u['.id']))
            ->keyBy('name');

        $this->line("    User di MikroTik: " . $users->count());

        $vFilled = 0;
        $vMissing = [];

        Voucher::where('server_id', $server->id)
            ->whereNotNull('synced_at')
            ->whereNull('remote_id')
            ->chunkById(200, function ($vouchers) use ($users, $dryRun, &$vFilled, &$vMissing) {
                foreach ($vouchers as $v) {
                    $row = $users->get($v->username);

                    if (! $row) {
                        $vMissing[] = $v->username;
                        return;
                    }

                    if (! $dryRun) {
                        $v->forceFill(['remote_id' => $row['.id']])->save();
                    }
                    $vFilled++;
                }
            });

        $this->info("    Vouchers diisi: {$vFilled}" . ($dryRun ? ' (dry-run)' : ''));

        if (! empty($vMissing)) {
            $this->warn("    ✗ " . count($vMissing) . " voucher tidak ditemukan di MikroTik:");
            foreach (array_slice($vMissing, 0, 10) as $u) {
                $this->line("      - {$u}");
            }
            if (count($vMissing) > 10) {
                $this->line("      … dan " . (count($vMissing) - 10) . " lainnya.");
            }
        }
    }
}
