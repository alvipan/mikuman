<?php

namespace App\Console\Commands;

use App\Models\Reseller;
use App\Models\ResellerLedger;
use App\Models\Voucher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillResellerLedger extends Command
{
    protected $signature = 'reseller:backfill-ledger {server_id?} {--dry-run}';
    protected $description = 'Memasukkan komisi dari voucher lama (used/active/expired) ke reseller ledger';

    public function handle()
    {
        $isDryRun = $this->option('dry-run');

        $query = Voucher::query()
            ->whereNotNull('reseller_id')
            ->whereIn('status', ['active', 'used', 'expired'])
            ->whereNull('id') // Placeholder agar query builder valid, akan dihapus di bawah
        ;

        // Hapus placeholder query null
        $query = Voucher::query()
            ->whereNotNull('reseller_id')
            ->whereIn('status', ['active', 'used', 'expired']);

        if ($this->argument('server_id')) {
            $query->where('server_id', $this->argument('server_id'));
        }

        $totalVouchers = $query->count();

        if ($totalVouchers === 0) {
            $this->info("Tidak ada voucher (active/used/expired) yang perlu diproses.");
            return;
        }

        if ($isDryRun) {
            $this->warn("MODE DRY-RUN: Menghitung estimasi tanpa menyimpan...");
        } else {
            $this->info("Memproses {$totalVouchers} voucher...");
        }

        // Kita gunakan chunk agar tidak memakan memori jika datanya ratusan ribu
        $query->chunkById(500, function ($vouchers) use ($isDryRun) {
            foreach ($vouchers as $voucher) {

                // 1. Cek apakah voucher ini SUDAH pernah masuk ke ledger
                $exists = ResellerLedger::where('voucher_id', $voucher->id)
                    ->where('type', 'commission')
                    ->exists();

                if ($exists) {
                    continue; // Lewati jika sudah ada (mencegah double)
                }

                // 2. Hitung komisi
                $commission = $voucher->selling_price - $voucher->base_price;

                if ($commission <= 0) {
                    continue; // Lewati jika komisi 0 atau minus
                }

                $reseller = Reseller::find($voucher->reseller_id);
                if (!$reseller) {
                    continue;
                }

                if ($isDryRun) {
                    $this->line("  [DRY-RUN] Voucher {$voucher->username} -> Reseller {$reseller->name} (Rp " . number_format($commission, 0, ',', '.') . ")");
                    continue;
                }

                // 3. Simpan ke Ledger & Update Saldo (Gunakan DB Transaction agar aman)
                DB::transaction(function () use ($voucher, $commission) {

                    // Ambil saldo terakhir (lock)
                    $lastLedger = ResellerLedger::where('reseller_id', $voucher->reseller_id)
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();

                    $currentBalance = $lastLedger ? (float) $lastLedger->balance : 0.0;

                    $newBalance = $currentBalance + $commission;

                    ResellerLedger::create([
                        'reseller_id' => $voucher->reseller_id,
                        'voucher_id' => $voucher->id,
                        'type' => 'commission',
                        'amount' => $commission,
                        'balance' => $newBalance,
                        'description' => "Backfill komisi voucher {$voucher->username}",
                    ]);
                });
            }
        });

        if ($isDryRun) {
            $this->info("Selesai dalam mode DRY-RUN. Tidak ada data yang disimpan.");
        } else {
            $this->info("Selesai! Saldo reseller dan tabel ledger telah diperbarui.");
        }
    }
}
