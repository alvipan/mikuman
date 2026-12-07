<?php

use App\Models\Router;
use App\Models\Voucher;
use App\Models\Secret;
use App\Services\SessionService;
use App\Services\VoucherUsageService;
use Illuminate\Support\Collection;
use Livewire\Component;

new class extends Component
{
    public string $type = 'hotspot';
    public Collection $sessions;
    public ?string $error = null;

    // State untuk Modal Detail
    public bool $isDetailModalOpen = false;
    public ?int $selectedId = null;
    public ?string $selectedUsername = null;
    public array $monitorData = [];
    public ?string $monitorError = null;

    public function mount(string $type = 'hotspot'): void
    {
        if (! in_array($type, ['hotspot', 'pppoe'])) {
            throw new InvalidArgumentException("Tipe sesi '{$type}' tidak valid.");
        }

        $this->type = $type;
        $this->sessions = collect();
        $this->refreshSessions();
    }

    public function refreshSessions(): void
    {
        $this->error = null;
        try {
            $router = Router::query()->server()->findOrFail(session('active_server_id'));
            // Hanya ambil sesi aktif
            $this->sessions = app(SessionService::class, ['router' => $router])->active($this->type);
        } catch (Throwable $e) {
            report($e);
            $this->sessions = collect();
            $this->error = "Gagal mengambil data sessions {$this->type} dari User Manager.";
        }
    }

    public function showDetail(string $username): void
    {
        $this->selectedUsername = $username;
        $this->monitorData = [];
        $this->monitorError = null;
        $this->isDetailModalOpen = true;

        try {
            $router = Router::query()->server()->findOrFail(session('active_server_id'));

            if ($this->type === 'hotspot') {
                // 1. Ambil voucher dari DB
                $voucher = Voucher::where('server_id', $router->id)->where('username', $username)->first();

                if (!$voucher) {
                    $this->monitorError = "Voucher tidak ditemukan di database.";
                    return;
                }

                $this->selectedId = $voucher->id;

                // 2. Ambil data live dari MikroTik
                $service = new VoucherUsageService($router);
                $this->monitorData = $service->getMonitor($voucher);
            } else {
                // Logika untuk PPPoE (Secret)
                $secret = Secret::where('server_id', $router->id)->where('username', $username)->first();

                if (!$secret) {
                    $this->monitorError = "Secret tidak ditemukan di database.";
                    return;
                }

                $this->selectedId = $secret->id;
                // Jika ada SecretUsageService, panggil di sini. 
                // Untuk sementara kita kosongkan atau buat dummy.
                $this->monitorError = "Monitor PPPoE belum diimplementasikan.";
            }
        } catch (Throwable $e) {
            report($e);
            $this->monitorError = "Gagal mengambil data monitor: " . $e->getMessage();
        }
    }
};
