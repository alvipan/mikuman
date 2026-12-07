<?php

namespace App\Livewire\Pages\Routers\Hotspot;

use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component
{
    #[Url]
    public string $tab = 'sessions';

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['sessions', 'vouchers', 'packages'], true)) {
            return;
        }

        $this->tab = $tab;
    }
};
