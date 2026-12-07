<?php

use App\Models\Router;
use App\Services\MikrotikService;
use App\Services\RouterService;
use App\Services\RouterSetupService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    private const SETUP_STEPS = [
        [
            'key' => 'connection',
            'label' => 'Cek koneksi API',
            'status' => 'pending',
            'message' => 'Menunggu...',
        ],
        [
            'key' => 'settings',
            'label' => 'Setup pengaturan User Manager',
            'status' => 'pending',
            'message' => 'Menunggu...',
        ],
        [
            'key' => 'nas',
            'label' => 'Mendaftarkan router sebagai NAS lokal',
            'status' => 'pending',
            'message' => 'Menunggu...',
        ],
        [
            'key' => 'radius',
            'label' => 'Membuat konfigurasi RADIUS client lokal',
            'status' => 'pending',
            'message' => 'Menunggu...',
        ],
        [
            'key' => 'groups',
            'label' => 'Membuat User Groups',
            'status' => 'pending',
            'message' => 'Menunggu...',
        ],
        [
            'key' => 'verification',
            'label' => 'Memverifikasi konfigurasi',
            'status' => 'pending',
            'message' => 'Menunggu...',
        ],
    ];

    // Router form
    public ?string $routerId = null;

    public string $name = '';
    public string $address = '';
    public int $port = 8728;
    public string $protocol = 'http';
    public string $username = '';
    public string $password = '';

    public bool $isModalOpen = false;
    public bool $isEditMode = false;

    // Delete router
    public bool $showDeleteModal = false;
    public ?string $deleteRouterId = null;

    // Router setup
    public ?string $setupRouterId = null;
    public ?string $setupRouterName = null;

    public bool $isSetupModalOpen = false;
    public bool $isSettingUp = false;
    public bool $setupCompleted = false;

    public int $setupStepIndex = 0;
    public ?string $setupError = null;

    public array $setupSteps = self::SETUP_STEPS;

    // -------------------------------------------------
    // Computed
    // -------------------------------------------------

    #[Computed]
    public function routers()
    {
        return app(RouterService::class)->servers();
    }

    // -------------------------------------------------
    // Validation
    // -------------------------------------------------

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'protocol' => ['required', Rule::in(['http', 'https'])],
            'username' => ['required', 'string', 'max:255'],
            'password' => [
                $this->isEditMode ? 'nullable' : 'required',
                'string',
                'max:255',
            ],
        ];
    }

    // -------------------------------------------------
    // Router CRUD
    // -------------------------------------------------

    public function openCreateModal(): void
    {
        $this->resetForm();

        $this->isEditMode = false;
        $this->isModalOpen = true;
    }

    public function openEditModal(string $id): void
    {
        $router = Router::query()
            ->server()
            ->findOrFail($id);

        $this->resetForm();

        $this->routerId = $router->id;
        $this->name = $router->name;
        $this->address = $router->address;
        $this->port = $router->port;
        $this->protocol = $router->protocol;
        $this->username = $router->username;

        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save(RouterService $routerService): void
    {
        $validated = $this->validate();

        $data = [
            'type' => 'server',
            'name' => $validated['name'],
            'address' => $validated['address'],
            'port' => $validated['port'],
            'protocol' => $validated['protocol'],
            'username' => $validated['username'],
        ];

        if ($this->password !== '') {
            $data['password'] = $this->password;
        }

        if ($this->isEditMode) {
            $router = Router::query()
                ->server()
                ->findOrFail($this->routerId);

            $routerService->update($router, $data);

            $this->closeModal();
            unset($this->routers);

            $this->notify(
                'Server berhasil diperbarui.',
                'success'
            );

            return;
        }

        $router = $routerService->create($data);

        $this->closeModal();
        unset($this->routers);

        $this->startRouterSetup($router);

        $this->notify(
            'Router berhasil ditambahkan. Memulai setup User Manager.',
            'success'
        );
    }

    // -------------------------------------------------
    // Delete Router
    // -------------------------------------------------

    public function confirmDelete(string $id): void
    {
        Router::query()
            ->server()
            ->findOrFail($id);

        $this->deleteRouterId = $id;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->deleteRouterId = null;
        $this->showDeleteModal = false;
    }

    public function deleteRouter(): void
    {
        if (! $this->deleteRouterId) {
            return;
        }

        try {
            $router = Router::query()
                ->server()
                ->findOrFail($this->deleteRouterId);

            app(RouterService::class)->delete($router);

            unset($this->routers);

            $this->notify(
                'Router berhasil dihapus.',
                'success'
            );
        } catch (Throwable $e) {
            report($e);

            $this->notify(
                'Gagal menghapus router. Silakan coba lagi.',
                'error'
            );
        } finally {
            $this->cancelDelete();
        }
    }

    // -------------------------------------------------
    // Router Setup
    // -------------------------------------------------

    public function startRouterSetup(Router $router): void
    {
        $this->setupRouterId = (string) $router->id;
        $this->setupRouterName = $router->name;

        $this->setupStepIndex = 0;
        $this->setupSteps = self::SETUP_STEPS;

        $this->setupError = null;
        $this->setupCompleted = false;
        $this->isSettingUp = false;
        $this->isSetupModalOpen = true;

        // Memulai langkah pertama setelah modal dirender.
        $this->dispatch('router-setup-next-step');
    }

    public function runSetupStep(): void
    {
        if (
            $this->isSettingUp ||
            $this->setupCompleted ||
            ! $this->setupRouterId
        ) {
            return;
        }

        $step = $this->setupSteps[$this->setupStepIndex] ?? null;

        if (! $step) {
            return;
        }

        $this->isSettingUp = true;
        $this->setupError = null;

        $this->setupSteps[$this->setupStepIndex]['status'] = 'running';
        $this->setupSteps[$this->setupStepIndex]['message'] = 'Sedang diproses...';

        $continueSetup = false;

        try {
            $router = Router::query()
                ->server()
                ->findOrFail($this->setupRouterId);

            $service = new RouterSetupService($router);

            $service->runStep($step['key']);

            $this->setupSteps[$this->setupStepIndex]['status'] = 'success';
            $this->setupSteps[$this->setupStepIndex]['message'] = 'Berhasil.';

            $this->setupStepIndex++;

            if ($this->setupStepIndex >= count($this->setupSteps)) {
                $this->setupCompleted = true;

                $this->notify(
                    'User Manager berhasil disiapkan.',
                    'success'
                );
            } else {
                $continueSetup = true;
            }
        } catch (Throwable $e) {
            report($e);

            $this->setupSteps[$this->setupStepIndex]['status'] = 'failed';
            $this->setupSteps[$this->setupStepIndex]['message'] = $e->getMessage();

            $this->setupError = $e->getMessage();
        } finally {
            $this->isSettingUp = false;
        }

        // Lanjutkan langkah berikutnya setelah request selesai.
        if ($continueSetup) {
            $this->dispatch('router-setup-next-step');
        }
    }

    public function retrySetupStep(): void
    {
        if ($this->setupCompleted || $this->isSettingUp) {
            return;
        }

        $this->setupError = null;

        if (isset($this->setupSteps[$this->setupStepIndex])) {
            $this->setupSteps[$this->setupStepIndex]['status'] = 'pending';
            $this->setupSteps[$this->setupStepIndex]['message'] = 'Menunggu...';
        }

        $this->runSetupStep();
    }

    public function closeSetupModal(): void
    {
        if ($this->isSettingUp) {
            return;
        }

        $this->isSetupModalOpen = false;
    }

    // -------------------------------------------------
    // Other Actions
    // -------------------------------------------------

    public function enterServer(string $id): void
    {
        $server = Router::query()
            ->server()
            ->where('is_active', true)
            ->findOrFail($id);

        session()->put('active_server_id', $server->id);

        $this->redirectRoute('router.dashboard');
    }

    public function testConnection(string $id): void
    {
        $router = Router::query()
            ->server()
            ->findOrFail($id);

        try {
            $mikrotik = new MikrotikService($router, true);

            $mikrotik->get('/system/resource');

            $this->notify(
                "Koneksi ke {$router->name} berhasil.",
                'success'
            );
        } catch (Throwable $e) {
            report($e);

            $this->notify(
                "Gagal terhubung ke {$router->name}. Periksa alamat dan kredensial.",
                'error'
            );
        }
    }

    // -------------------------------------------------
    // Form Helpers
    // -------------------------------------------------

    public function closeModal(): void
    {
        $this->isModalOpen = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset([
            'routerId',
            'name',
            'address',
            'port',
            'protocol',
            'username',
            'password',
        ]);

        $this->isEditMode = false;
        $this->resetValidation();
    }

    // -------------------------------------------------
    // Notification
    // -------------------------------------------------

    protected function notify(string $message, string $type = 'success'): void
    {
        $this->dispatch(
            'notify',
            message: $message,
            type: $type
        );
    }
};
