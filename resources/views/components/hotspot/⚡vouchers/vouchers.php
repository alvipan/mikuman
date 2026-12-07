<?php

use App\Jobs\SyncVouchersToUserManager;
use App\Jobs\SyncVoucherUsageForServer;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\Router;
use App\Models\Voucher;
use App\Services\VoucherService;
use App\Services\VoucherUsageService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    // Form generate voucher
    public ?int $packageId = null;
    public ?int $resellerId = null;
    public int $quantity = 1;
    public int $usernameLength = 6;
    public string $usernamePrefix = '';
    public bool $isModalOpen = false;

    // Filter daftar voucher
    public string $search = '';
    public string $statusFilter = '';
    public string $packageFilter = '';
    public string $resellerFilter = '';

    // Detail voucher
    public ?int $selectedVoucherId = null;
    public array $voucherMonitor = [];
    public ?string $monitorError = null;
    public bool $isDetailModalOpen = false;

    // Delete voucher
    public bool $showDeleteModal = false;
    public ?int $deleteVoucherId = null;

    // Print voucher
    public bool $isPrintModalOpen = false;
    public ?string $printBatchId = null;
    public string $printColor = 'blue';
    public bool $printShowQr = true;

    public array $printColorOptions = [
        'blue'   => 'Biru',
        'green'  => 'Hijau',
        'red'    => 'Merah',
        'yellow' => 'Kuning',
    ];

    // -------------------------------------------------
    // Lifecycle
    // -------------------------------------------------

    public function mount(): void
    {
        // Sinkronisasi status pemakaian sekali per 60 detik per server.
        // Dijalankan di background, tidak memblokir render.
        $server = $this->activeServer();
        $key = "voucher-usage-sync:{$server->id}";

        if (Cache::add($key, true, now()->addSeconds(60))) {
            SyncVoucherUsageForServer::dispatch($server->id);
        }
    }

    // -------------------------------------------------
    // Server & data
    // -------------------------------------------------

    protected function activeServer(): Router
    {
        return Router::query()
            ->server()
            ->active()
            ->findOrFail(session('active_server_id'));
    }

    #[Computed]
    public function packages(): Collection
    {
        return Package::query()
            ->where('server_id', $this->activeServer()->id)
            ->hotspot()
            ->active()
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function resellers(): Collection
    {
        return Reseller::query()
            ->where('server_id', $this->activeServer()->id)
            ->active()
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function vouchers()
    {
        return Voucher::query()
            ->with(['package', 'reseller'])
            ->where('server_id', $this->activeServer()->id)
            ->when($this->search, fn($q) => $q->where('username', 'like', '%' . $this->search . '%'))
            ->when($this->statusFilter, fn($q) => $q->where('status', $this->statusFilter))
            ->when($this->packageFilter, fn($q) => $q->where('package_id', $this->packageFilter))
            ->when($this->resellerFilter, fn($q) => $q->where('reseller_id', $this->resellerFilter))
            ->orderByDesc('created_at')
            ->paginate(15);
    }

    #[Computed]
    public function printBatches(): Collection
    {
        return Voucher::query()
            ->where('server_id', $this->activeServer()->id)
            ->whereNotNull('batch_id')
            ->select('batch_id')
            ->distinct()
            ->orderByDesc('batch_id')
            ->pluck('batch_id');
    }

    // -------------------------------------------------
    // Filter pagination
    // -------------------------------------------------

    public function updatedSearch(): void
    {
        $this->resetPage();
    }
    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }
    public function updatedPackageFilter(): void
    {
        $this->resetPage();
    }
    public function updatedResellerFilter(): void
    {
        $this->resetPage();
    }

    // -------------------------------------------------
    // Generate voucher
    // -------------------------------------------------

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->reset(['packageId', 'resellerId', 'usernamePrefix']);
        $this->quantity = 1;
        $this->usernameLength = 6;
        $this->isModalOpen = true;
    }

    public function save(): void
    {
        $this->validate([
            'packageId' => ['required', 'integer'],
            'resellerId' => ['nullable', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'usernameLength' => ['required', 'integer', 'min:4', 'max:16'],
            'usernamePrefix' => ['nullable', 'alpha_num', 'max:8'],
        ]);

        try {
            $server = $this->activeServer();

            $package = Package::query()
                ->where('server_id', $server->id)
                ->hotspot()
                ->active()
                ->findOrFail($this->packageId);

            $reseller = $this->resellerId
                ? Reseller::query()
                ->where('server_id', $server->id)
                ->active()
                ->findOrFail($this->resellerId)
                : null;

            // Precondition: profile paket harus sudah tersinkron ke User Manager.
            if (! $package->remote_id) {
                $this->notify(
                    "Paket '{$package->name}' belum tersinkron ke User Manager. Sinkron paket terlebih dahulu.",
                    'error'
                );
                return;
            }

            $service = new VoucherService($server);

            $vouchers = $service->generateBatch(
                $package,
                $this->quantity,
                $reseller,
                [
                    'username_length' => $this->usernameLength,
                    'username_prefix' => strtoupper($this->usernamePrefix),
                ]
            );

            $this->isModalOpen = false;
            unset($this->vouchers, $this->printBatches);
            $this->resetPage();

            // Selalu dispatch job sync — tidak ada toggle.
            SyncVouchersToUserManager::dispatch(
                $server->id,
                $vouchers->pluck('id')->all(),
            );

            $this->notify(
                "{$vouchers->count()} voucher berhasil dibuat. Sinkronisasi dijadwalkan di background.",
                'success'
            );
        } catch (Throwable $e) {
            report($e);
            $this->notify('Gagal membuat voucher: ' . $e->getMessage(), 'error');
        }
    }

    // -------------------------------------------------
    // Detail voucher
    // -------------------------------------------------

    #[Computed]
    public function selectedVoucher(): ?Voucher
    {
        if (! $this->selectedVoucherId) {
            return null;
        }

        return Voucher::query()
            ->with(['package', 'reseller'])
            ->where('server_id', $this->activeServer()->id)
            ->find($this->selectedVoucherId);
    }

    public function showDetail(int $id): void
    {
        $server = $this->activeServer();

        $voucher = Voucher::query()
            ->where('server_id', $server->id)
            ->findOrFail($id);

        $this->selectedVoucherId = $voucher->id;
        $this->voucherMonitor = [];
        $this->monitorError = null;
        unset($this->selectedVoucher);

        $this->isDetailModalOpen = true;

        if ($voucher->synced_at === null) {
            $this->monitorError = $voucher->sync_error
                ?? 'Voucher belum disinkronkan ke User Manager.';
            return;
        }

        // Sinkron 1 voucher ini (cepat, bukan job) supaya modal menampilkan data fresh.
        try {
            $usage = new VoucherUsageService($server);

            $this->voucherMonitor = $usage->getMonitor($voucher);
            $usage->syncUsage($voucher);

            unset($this->selectedVoucher);
        } catch (Throwable $e) {
            report($e);
            $this->monitorError = $e->getMessage();
        }
    }

    // -------------------------------------------------
    // Delete voucher
    // -------------------------------------------------

    public function confirmDelete(int $id): void
    {
        $server = $this->activeServer();

        Voucher::query()
            ->where('server_id', $server->id)
            ->findOrFail($id);

        $this->deleteVoucherId = $id;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->deleteVoucherId = null;
    }

    public function deleteVoucher(): void
    {
        if (! $this->deleteVoucherId) {
            return;
        }

        try {
            $server = $this->activeServer();
            $voucher = Voucher::query()
                ->where('server_id', $server->id)
                ->findOrFail($this->deleteVoucherId);

            $username = $voucher->username;

            (new VoucherService($server))->delete($voucher);

            unset($this->vouchers, $this->printBatches);

            $this->notify("Voucher {$username} berhasil dihapus.", 'success');
        } catch (Throwable $e) {
            report($e);
            $this->notify('Gagal menghapus voucher: ' . $e->getMessage(), 'error');
        } finally {
            $this->cancelDelete();
        }
    }

    // -------------------------------------------------
    // Print voucher
    // -------------------------------------------------

    public function openPrintModal(): void
    {
        $this->resetValidation();
        $this->reset(['printBatchId']);
        $this->printColor = 'blue';
        $this->printShowQr = true;
        $this->isPrintModalOpen = true;
    }

    public function print(): void
    {
        $this->validate([
            'printBatchId' => ['required', 'string'],
            'printColor' => ['required', 'in:blue,green,red,yellow'],
            'printShowQr' => ['boolean'],
        ]);

        $url = route('hotspot.vouchers.print', [
            'batch' => $this->printBatchId,
            'color' => $this->printColor,
            'qr'    => $this->printShowQr ? 1 : 0,
        ]);

        $this->isPrintModalOpen = false;
        $this->dispatch('open-print-window', url: $url);
    }

    // -------------------------------------------------
    // Notification helper
    // -------------------------------------------------

    protected function notify(string $message, string $type = 'success'): void
    {
        $this->dispatch('notify', message: $message, type: $type);
    }
};
