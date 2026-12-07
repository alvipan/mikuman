<?php

namespace App\Jobs;

use App\Models\Router;
use App\Models\Voucher;
use App\Services\VoucherUsageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncVoucherUsageForServer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;
    public bool $failOnTimeout = true;

    public function __construct(
        public string $serverId,
        public bool $force = false,
    ) {}

    public function handle(): void
    {
        $server = Router::query()->find($this->serverId);
        if (! $server || ! $server->isServer()) {
            return;
        }

        $usage = new VoucherUsageService($server);

        [$usersById, $usersByName, $sessionsByUser] = $usage->fetchSnapshot();

        Voucher::query()
            ->where('server_id', $server->id)
            ->whereNotNull('synced_at')
            ->when(! $this->force, fn($q) => $q->where(function ($q) {
                $q->whereNull('expired_at')
                    ->orWhere('expired_at', '>', now())
                    ->orWhere(function ($q2) {
                        $q2->where('expired_at', '<=', now())
                            ->where('status', '!=', 'expired');
                    });
            }))
            ->chunkById(100, function ($chunk) use ($usage, $usersById, $usersByName, $sessionsByUser) {
                $usage->syncUsageBatchWithSnapshot(
                    $chunk,
                    $usersById,
                    $usersByName,
                    $sessionsByUser,
                );
            });
    }
}
