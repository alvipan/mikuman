<?php

namespace App\Jobs;

use App\Models\Router;
use App\Models\Voucher;
use App\Services\VoucherService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class SyncVouchersToUserManager implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;
    public bool $failOnTimeout = true;

    /**
     * @param  array<int|string>  $voucherIds
     */
    public function __construct(
        public string $serverId,
        public array $voucherIds,
    ) {}

    public function handle(): void
    {
        $server = Router::query()->find($this->serverId);
        if (! $server || ! $server->isServer()) {
            return;
        }

        $service = new VoucherService($server);

        Voucher::query()
            ->whereIn('id', $this->voucherIds)
            ->where('server_id', $server->id)
            ->whereNull('synced_at')
            ->chunkById(25, function (Collection $chunk) use ($service) {
                $service->syncToUserManager($chunk, throwOnError: false);
            });
    }
}
