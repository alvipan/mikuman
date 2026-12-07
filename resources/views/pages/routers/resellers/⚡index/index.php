<?php

use App\Models\Reseller;
use App\Models\ResellerLedger;
use App\Models\Router;
use App\Services\ResellerService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public ?int $resellerId = null;

    public string $name = '';

    public string $username = '';

    public string $password = '';

    public string $phone = '';

    public string $address = '';

    public float $creditLimit = 500000;

    public bool $isActive = true;

    public bool $isModalOpen = false;

    public bool $isEditMode = false;

    protected function activeServer(): Router
    {
        return Router::query()
            ->server()
            ->active()
            ->findOrFail(session('active_server_id'));
    }

    #[Computed]
    public function resellers()
    {
        return Reseller::query()
            ->where('server_id', $this->activeServer()->id)
            ->withCount('vouchers')
            ->addSelect([
                'current_balance' => ResellerLedger::select('balance')
                    ->whereColumn('reseller_id', 'resellers.id')
                    ->orderByDesc('id')
                    ->limit(1)
            ])
            ->orderByDesc('created_at')
            ->paginate(10);
    }

    public function openCreateModal(): void
    {
        $this->resetForm();

        $this->isEditMode = false;
        $this->isModalOpen = true;
    }

    public function openEditModal(int $id): void
    {
        $reseller = $this->findReseller($id);

        $this->resetValidation();

        $this->resellerId = $reseller->id;
        $this->name = $reseller->name;
        $this->username = $reseller->username;
        $this->password = '';
        $this->phone = $reseller->phone ?? '';
        $this->address = $reseller->address ?? '';
        $this->creditLimit = (float) $reseller->credit_limit;
        $this->isActive = $reseller->is_active;

        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save(): void
    {
        $server = $this->activeServer();

        $this->validate([
            'name' => ['required', 'string', 'max:255'],

            'username' => [
                'required',
                'string',
                'alpha_dash',
                'min:4',
                'max:50',
                Rule::unique('resellers', 'username')
                    ->ignore($this->resellerId),
            ],

            'password' => [
                $this->isEditMode ? 'nullable' : 'required',
                'string',
                'min:8',
                'max:255',
            ],

            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
            'creditLimit' => ['required', 'numeric', 'min:0'],
            'isActive' => ['required', 'boolean'],
        ]);

        try {
            $service = new ResellerService($server);

            $data = [
                'name' => $this->name,
                'username' => $this->username,
                'password' => $this->password,
                'phone' => $this->phone ?: null,
                'address' => $this->address ?: null,
                'credit_limit' => $this->creditLimit,
                'is_active' => $this->isActive,
            ];

            if ($this->isEditMode) {
                $service->update(
                    $this->findReseller($this->resellerId),
                    $data
                );

                $message = 'Reseller berhasil diperbarui.';
            } else {
                $service->create($data);

                $message = 'Reseller berhasil ditambahkan.';
            }

            $this->closeModal();

            unset($this->resellers);

            $this->dispatch(
                'toast',
                message: $message,
                type: 'success'
            );
        } catch (Throwable $e) {
            report($e);

            $this->dispatch(
                'toast',
                message: 'Gagal menyimpan reseller: ' . $e->getMessage(),
                type: 'error'
            );
        }
    }

    public function delete(int $id): void
    {
        try {
            $service = new ResellerService($this->activeServer());

            $service->delete($this->findReseller($id));

            unset($this->resellers);

            $this->dispatch(
                'toast',
                message: 'Reseller berhasil dihapus.',
                type: 'success'
            );
        } catch (Throwable $e) {
            report($e);

            $this->dispatch(
                'toast',
                message: $e->getMessage(),
                type: 'error'
            );
        }
    }

    protected function findReseller(?int $id): Reseller
    {
        return Reseller::query()
            ->where('server_id', $this->activeServer()->id)
            ->findOrFail($id);
    }

    public function closeModal(): void
    {
        $this->isModalOpen = false;

        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->resetValidation();

        $this->reset([
            'resellerId',
            'name',
            'username',
            'password',
            'phone',
            'address',
            'isEditMode',
        ]);

        $this->creditLimit = 500000;
        $this->isActive = true;
    }
};
