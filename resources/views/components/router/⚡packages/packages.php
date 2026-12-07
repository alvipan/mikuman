<?php

use App\Models\Package;
use App\Models\Router;
use App\Services\PackageService;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    // Tipe paket: 'hotspot' atau 'pppoe'
    public string $type = 'hotspot';

    public ?int $packageId = null;

    public string $name = '';
    public ?string $rateLimit = null;
    public int $sharedUsers = 1;
    public ?string $validity = null;

    public string $basePrice = '0';
    public string $sellingPrice = '0';

    public bool $isActive = true;
    public bool $isModalOpen = false;
    public bool $isEditMode = false;

    // Delete package
    public bool $showDeleteModal = false;
    public ?int $deletePackageId = null;

    /**
     * Pastikan tipe yang dikirim valid
     */
    public function mount(string $type = 'hotspot')
    {
        if (! in_array($type, ['hotspot', 'pppoe'])) {
            throw new InvalidArgumentException("Tipe paket '{$type}' tidak valid.");
        }

        $this->type = $type;
    }

    protected function activeServer(): Router
    {
        return Router::query()
            ->server()
            ->where('is_active', true)
            ->findOrFail(session('active_server_id'));
    }

    #[Computed]
    public function packages()
    {
        return Package::query()
            ->where('server_id', $this->activeServer()->id)
            ->where('type', $this->type) // Gunakan tipe dinamis
            ->latest()
            ->paginate(10);
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'rateLimit' => ['nullable', 'string', 'max:255'],
            'sharedUsers' => ['required', 'integer', 'min:1'],
            'validity' => ['nullable', 'string', 'max:50'],
            'basePrice' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'sellingPrice' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'isActive' => ['boolean'],
        ];
    }

    public function openCreateModal(): void
    {
        $this->resetForm();

        $this->isEditMode = false;
        $this->isModalOpen = true;
    }

    public function openEditModal(int $id): void
    {
        $package = $this->findPackage($id);

        $this->packageId = $package->id;
        $this->name = $package->name;
        $this->rateLimit = $package->rate_limit;
        $this->sharedUsers = $package->shared_users;
        $this->validity = $package->validity;
        $this->basePrice = (string) $package->base_price;
        $this->sellingPrice = (string) $package->selling_price;
        $this->isActive = $package->is_active;

        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save(PackageService $packageService): void
    {
        $validated = $this->validate();

        $server = $this->activeServer();

        $data = [
            'name' => $validated['name'],
            'rate_limit' => $validated['rateLimit'],
            'shared_users' => $validated['sharedUsers'],
            'validity' => $validated['validity'],
            'base_price' => $validated['basePrice'],
            'selling_price' => $validated['sellingPrice'],
            'is_active' => $validated['isActive'],
            'type' => $this->type, // Gunakan tipe dinamis
        ];

        if ($this->isEditMode) {
            $package = $this->findPackage($this->packageId);

            $packageService->update($server, $package, $data);

            $message = 'Paket berhasil diperbarui.';
        } else {
            $packageService->create($server, $data);

            $message = 'Paket berhasil ditambahkan.';
        }

        $this->closeModal();

        unset($this->packages);

        $this->dispatch('toast', message: $message, type: 'success');
    }

    public function confirmDelete(int $id): void
    {
        $this->activeServer();

        $this->findPackage($id); // Validasi eksistensi via findPackage

        $this->deletePackageId = $id;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->deletePackageId = null;
        $this->showDeleteModal = false;
    }

    public function deletePackage(PackageService $packageService): void
    {
        if (! $this->deletePackageId) {
            return;
        }

        try {
            $server = $this->activeServer();

            $package = $this->findPackage($this->deletePackageId);

            $packageService->delete($server, $package);

            unset($this->packages);

            $this->dispatch(
                'notify',
                message: 'Paket berhasil dihapus.',
                type: 'success'
            );
        } catch (Throwable $e) {
            report($e);

            $this->dispatch(
                'notify',
                message: 'Gagal menghapus paket. Silakan coba lagi.',
                type: 'error'
            );
        } finally {
            $this->showDeleteModal = false;
            $this->deletePackageId = null;
        }
    }

    protected function findPackage(?int $id): Package
    {
        if (! $id) {
            abort(404);
        }

        return Package::query()
            ->where('server_id', $this->activeServer()->id)
            ->where('type', $this->type) // Kunci pencarian sesuai tipe
            ->findOrFail($id);
    }

    public function closeModal(): void
    {
        $this->isModalOpen = false;

        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset([
            'packageId',
            'name',
            'rateLimit',
            'validity',
        ]);

        $this->sharedUsers = 1;
        $this->basePrice = '0';
        $this->sellingPrice = '0';
        $this->isActive = true;

        $this->resetValidation();
    }
};
