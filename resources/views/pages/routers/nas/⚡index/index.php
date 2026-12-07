<?php

use App\Models\Router;
use App\Services\NasService;
use App\Services\NasSetupService;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    private const NAS_SETUP_STEPS = [
        ['key' => 'connection', 'label' => 'Cek koneksi API ke NAS',          'status' => 'pending', 'message' => 'Menunggu...'],
        ['key' => 'radius',     'label' => 'Menambahkan konfigurasi RADIUS',   'status' => 'pending', 'message' => 'Menunggu...'],
        ['key' => 'incoming',   'label' => 'Mengaktifkan RADIUS incoming (CoA)', 'status' => 'pending', 'message' => 'Menunggu...'],
        ['key' => 'services',   'label' => 'Mengaktifkan RADIUS PPP & Hotspot', 'status' => 'pending', 'message' => 'Menunggu...'],
        ['key' => 'verification', 'label' => 'Memverifikasi konfigurasi NAS',   'status' => 'pending', 'message' => 'Menunggu...'],
    ];

    public bool $isSetupModalOpen = false;
    public bool $isSettingUp = false;
    public bool $setupCompleted = false;
    public int $setupStepIndex = 0;
    public ?string $setupError = null;
    public ?string $setupNasId = null;
    public ?string $setupNasName = null;
    public array $setupSteps = self::NAS_SETUP_STEPS;

    public ?string $nasId = null;
    public bool $showForm = false;

    public bool $showDeleteModal = false;
    public ?string $deleteNasId = null;

    public array $form = [
        'name' => '',
        'username' => '',
        'password' => '',
        'address' => '',
        'protocol' => 'http',
        'port' => 8728,
        'shared_secret' => '',
        'coa_port' => 3799,
    ];

    #[Computed]
    public function server(): Router
    {
        $serverId = session('active_server_id');

        abort_if(! $serverId, 404, 'RADIUS Server belum dipilih.');

        return Router::query()
            ->server()
            ->active()
            ->findOrFail($serverId);
    }

    #[Computed]
    public function nases()
    {
        return app(NasService::class)->all($this->server);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(string $id): void
    {
        $nas = app(NasService::class)->find(
            $this->server,
            $id
        );

        $this->nasId = $nas->id;

        $this->form = [
            'name' => $nas->name,
            'username' => $nas->username,
            'password' => $nas->password,
            'address' => $nas->address,
            'protocol' => $nas->protocol,
            'port' => $nas->port,
            'shared_secret' => $nas->shared_secret,
            'coa_port' => $nas->coa_port ?? 3799,
        ];

        $this->showForm = true;
    }

    public function save(): void
    {
        try {
            $data = $this->validate([
                'form.name' => ['required', 'string', 'max:255'],
                'form.username' => ['required', 'string', 'max:255'],
                'form.password' => [
                    $this->nasId ? 'nullable' : 'required',
                    'string',
                    'max:255',
                ],
                'form.address' => ['required', 'string', 'max:255'],
                'form.protocol' => ['required', 'in:http,https'],
                'form.port' => ['required', 'integer', 'min:1', 'max:65535'],
                'form.shared_secret' => [
                    $this->nasId ? 'nullable' : 'required',
                    'string',
                ],
                'form.coa_port' => ['required', 'integer', 'min:1', 'max:65535'],
            ])['form'];

            // Jangan kirim field kosong saat update
            if ($this->nasId) {
                if (blank($data['password'] ?? null)) {
                    unset($data['password']);
                }
                if (blank($data['shared_secret'] ?? null)) {
                    unset($data['shared_secret']);
                }
            }

            $service = app(NasService::class);

            if ($this->nasId) {
                $nas = $service->find($this->server, $this->nasId);
                $service->update($this->server, $nas, $data);
            } else {
                $service->create($this->server, $data);
            }

            unset($this->nases);

            $this->closeForm();
            $this->notify('NAS berhasil disimpan.', 'success');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $this->notify($e->getMessage(), 'danger');
        }
    }

    public function confirmDelete(string $id): void
    {
        $nas = app(NasService::class)->find($this->server, $id);

        $this->deleteNasId = (string) $nas->id;
        $this->showDeleteModal = true;
    }

    public function delete(): void
    {
        if (! $this->deleteNasId) {
            return;
        }

        try {
            $nas = app(NasService::class)->find($this->server, $this->deleteNasId);

            app(NasService::class)->delete($this->server, $nas);

            unset($this->nases);

            $this->notify('NAS berhasil dihapus.', 'success');
        } catch (\Throwable $e) {
            report($e);
            $this->notify('Gagal menghapus NAS. Silakan coba lagi.', 'danger');
        } finally {
            $this->cancelDelete();
        }
    }

    public function cancelDelete(): void
    {
        $this->deleteNasId = null;
        $this->showDeleteModal = false;
    }

    public function sync(string $id): void
    {
        $nas = app(NasService::class)->find(
            $this->server,
            $id
        );

        app(NasService::class)->sync(
            $this->server,
            $nas
        );

        unset($this->nases);

        $this->notify('NAS berhasil disinkronkan.');
    }

    public function startSetup(string $id): void
    {
        $nas = app(NasService::class)->find($this->server, $id);

        $this->setupNasId = (string) $nas->id;
        $this->setupNasName = $nas->name;
        $this->setupStepIndex = 0;
        $this->setupSteps = self::NAS_SETUP_STEPS;
        $this->setupError = null;
        $this->setupCompleted = false;
        $this->isSettingUp = false;
        $this->isSetupModalOpen = true;

        $this->dispatch('nas-setup-next-step');
    }

    public function runSetupStep(): void
    {
        if ($this->isSettingUp || $this->setupCompleted || ! $this->setupNasId) {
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

        $continue = false;

        try {
            $nas = app(NasService::class)->find($this->server, $this->setupNasId);

            (new NasSetupService($nas, $this->server))->runStep($step['key']);

            $this->setupSteps[$this->setupStepIndex]['status'] = 'success';
            $this->setupSteps[$this->setupStepIndex]['message'] = 'Berhasil.';
            $this->setupStepIndex++;

            if ($this->setupStepIndex >= count($this->setupSteps)) {
                $this->setupCompleted = true;
                $this->notify('Initial setup NAS berhasil.');
            } else {
                $continue = true;
            }
        } catch (\Throwable $e) {
            report($e);

            $this->setupSteps[$this->setupStepIndex]['status'] = 'failed';
            $this->setupSteps[$this->setupStepIndex]['message'] = $e->getMessage();
            $this->setupError = $e->getMessage();
        } finally {
            $this->isSettingUp = false;
        }

        if ($continue) {
            $this->dispatch('nas-setup-next-step');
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
        $this->setupNasId = null;
        $this->setupNasName = null;
        $this->setupCompleted = false;
        $this->setupStepIndex = 0;
        $this->setupError = null;
        $this->setupSteps = self::NAS_SETUP_STEPS;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
        $this->resetValidation();
    }

    protected function resetForm(): void
    {
        $this->nasId = null;

        $this->form = [
            'name' => '',
            'username' => '',
            'password' => '',
            'address' => '',
            'protocol' => 'http',
            'port' => 8728,
            'shared_secret' => '',
            'coa_port' => 3799,
        ];
    }

    protected function notify(
        string $message,
        string $type = 'success'
    ): void {
        $this->dispatch(
            'notify',
            message: $message,
            type: $type
        );
    }
};
