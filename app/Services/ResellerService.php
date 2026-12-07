<?php

namespace App\Services;

use App\Models\Reseller;
use App\Models\Router;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ResellerService
{
    public function __construct(
        protected Router $server
    ) {
        if (! $server->isServer()) {
            throw new InvalidArgumentException(
                'ResellerService harus menggunakan router bertipe server.'
            );
        }
    }

    public function create(array $data): Reseller
    {
        return DB::transaction(function () use ($data) {
            return Reseller::create([
                ...$data,
                'server_id' => $this->server->id,
            ]);
        });
    }

    public function update(Reseller $reseller, array $data): Reseller
    {
        $this->ensureServer($reseller);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $reseller->update($data);

        return $reseller->refresh();
    }

    public function delete(Reseller $reseller): void
    {
        $this->ensureServer($reseller);

        if ($reseller->vouchers()->exists()) {
            throw new RuntimeException(
                'Reseller tidak dapat dihapus karena masih memiliki riwayat voucher.'
            );
        }

        $reseller->delete();
    }

    protected function ensureServer(Reseller $reseller): void
    {
        if ($reseller->server_id !== $this->server->id) {
            throw new InvalidArgumentException(
                'Reseller bukan milik server aktif.'
            );
        }
    }
}
