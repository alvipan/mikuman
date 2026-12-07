<?php

use App\Models\Package;
use App\Models\Router;
use App\Models\Secret;
use App\Services\SecretService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    // Form secret
    public ?string $secretId = null;
    public string $username = '';
    public string $password = '';
    public string $name = '';
    public ?int $packageId = null;
    public string $startedAt = '';

    public bool $isModalOpen = false;
    public bool $isEditMode = false;

    // Filter
    public string $search = '';
    public string $statusFilter = '';
    public string $packageFilter = '';

    // Detail
    public ?string $selectedSecretId = null;
    public bool $isDetailModalOpen = false;

    // Delete
    public bool $showDeleteModal = false;
    public ?string $deleteSecretId = null;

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
            ->pppoe()
            ->active()
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function secrets()
    {
        return Secret::query()
            ->with('package')
            ->where('server_id', $this->activeServer()->id)
            ->where('service', 'pppoe')
            ->when($this->search, function (Builder $query) {
                $query->where(function (Builder $query) {
                    $query->where('username', 'like', "%{$this->search}%")
                        ->orWhere('name', 'like', "%{$this->search}%");
                });
            })
            ->when(
                $this->packageFilter,
                fn(Builder $query) =>
                $query->where('package_id', $this->packageFilter)
            )
            ->when($this->statusFilter, function (Builder $query) {
                match ($this->statusFilter) {
                    'active' => $query
                        ->where('is_active', true)
                        ->whereNull('isolated_at')
                        ->whereDate('next_due_at', '>=', today()),

                    'overdue' => $query
                        ->where('is_active', true)
                        ->whereNull('isolated_at')
                        ->whereDate('next_due_at', '<', today()),

                    'isolated' => $query
                        ->whereNotNull('isolated_at'),

                    'inactive' => $query
                        ->where('is_active', false),

                    default => null,
                };
            })
            ->orderByDesc('created_at')
            ->paginate(15);
    }

    #[Computed]
    public function selectedSecret(): ?Secret
    {
        if (! $this->selectedSecretId) {
            return null;
        }

        return Secret::query()
            ->with('package')
            ->where('server_id', $this->activeServer()->id)
            ->where('service', 'pppoe')
            ->find($this->selectedSecretId);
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

    // -------------------------------------------------
    // Create & edit secret
    // -------------------------------------------------

    public function openCreateModal(): void
    {
        $this->resetValidation();

        $this->reset([
            'secretId',
            'username',
            'password',
            'name',
            'packageId',
        ]);

        $this->startedAt = today()->format('Y-m-d');
        $this->isEditMode = false;
        $this->isModalOpen = true;
    }

    public function openEditModal(string $id): void
    {
        $this->resetValidation();

        $secret = Secret::query()
            ->where('server_id', $this->activeServer()->id)
            ->where('service', 'pppoe')
            ->findOrFail($id);

        $this->secretId = $secret->id;
        $this->username = $secret->username;
        $this->password = '';
        $this->name = $secret->name ?? '';
        $this->packageId = $secret->package_id;
        $this->startedAt = $secret->started_at->format('Y-m-d');

        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save(): void
    {
        $this->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => [$this->isEditMode ? 'nullable' : 'required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'packageId' => ['required', 'integer'],
            'startedAt' => ['required', 'date'],
        ]);

        try {
            $server = $this->activeServer();

            $data = [
                'username' => $this->username,
                'password' => $this->password,
                'name' => $this->name,
                'package_id' => $this->packageId,
                'started_at' => $this->startedAt,
            ];

            $service = app(SecretService::class);

            if ($this->isEditMode) {
                $secret = Secret::query()
                    ->where('server_id', $server->id)
                    ->where('service', 'pppoe')
                    ->findOrFail($this->secretId);

                $service->update($server, $secret, $data);

                $message = "Secret {$this->username} berhasil diperbarui.";
            } else {
                $service->create($server, $data);

                $message = "Secret {$this->username} berhasil dibuat.";
            }

            $this->isModalOpen = false;

            unset($this->secrets, $this->packages);

            $this->resetPage();

            $this->notify($message, 'success');
        } catch (Throwable $e) {
            report($e);
            $this->notify('Gagal menyimpan secret: ' . $e->getMessage(), 'error');
        }
    }

    // -------------------------------------------------
    // Detail secret
    // -------------------------------------------------

    public function showDetail(string $id): void
    {
        $secret = Secret::query()
            ->where('server_id', $this->activeServer()->id)
            ->where('service', 'pppoe')
            ->findOrFail($id);

        $this->selectedSecretId = $secret->id;

        unset($this->selectedSecret);

        $this->isDetailModalOpen = true;
    }

    // -------------------------------------------------
    // Delete secret
    // -------------------------------------------------

    public function confirmDelete(string $id): void
    {
        Secret::query()
            ->where('server_id', $this->activeServer()->id)
            ->where('service', 'pppoe')
            ->findOrFail($id);

        $this->deleteSecretId = $id;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->deleteSecretId = null;
    }

    public function deleteSecret(): void
    {
        if (! $this->deleteSecretId) {
            return;
        }

        try {
            $server = $this->activeServer();

            $secret = Secret::query()
                ->where('server_id', $server->id)
                ->where('service', 'pppoe')
                ->findOrFail($this->deleteSecretId);

            $username = $secret->username;

            app(SecretService::class)->delete($server, $secret);

            unset($this->secrets);

            $this->notify("Secret {$username} berhasil dihapus.", 'success');
        } catch (Throwable $e) {
            report($e);
            $this->notify('Gagal menghapus secret: ' . $e->getMessage(), 'error');
        } finally {
            $this->cancelDelete();
        }
    }

    // -------------------------------------------------
    // Sync secret
    // -------------------------------------------------

    public function syncSecret(string $id): void
    {
        try {
            $server = $this->activeServer();

            $secret = Secret::query()
                ->where('server_id', $server->id)
                ->where('service', 'pppoe')
                ->findOrFail($id);

            app(SecretService::class)->sync($server, $secret);

            $this->notify("Secret {$secret->username} berhasil disinkronkan.", 'success');
        } catch (Throwable $e) {
            report($e);
            $this->notify('Gagal menyinkronkan secret: ' . $e->getMessage(), 'error');
        }
    }

    // -------------------------------------------------
    // Notification helper
    // -------------------------------------------------

    protected function notify(string $message, string $type = 'success'): void
    {
        $this->dispatch('notify', message: $message, type: $type);
    }
};
