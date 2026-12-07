<?php

use App\Models\Router;
use App\Services\MikrotikService;
use Livewire\Component;
use Livewire\Attributes\Computed;

new class extends Component
{
    public ?array $systemResource = null;
    public bool $isOnline = false;

    #[Computed]
    public function server(): Router
    {
        return app('activeServer');
    }

    public function mount(): void
    {
        $this->fetchSystemResource();
    }

    public function fetchSystemResource(): void
    {
        try {
            $mikrotik = new MikrotikService($this->server, true);

            $response = $mikrotik->get('/system/resource');

            $this->systemResource = $response[0] ?? $response;
            $this->isOnline = true;
        } catch (\Throwable $e) {
            report($e);

            $this->systemResource = null;
            $this->isOnline = false;
        }
    }
};
