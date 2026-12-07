<div class="space-y-6">
    <div>
        <flux:heading size="xl">Hotspot</flux:heading>
        <flux:subheading>
            Kelola paket dan voucher hotspot.
        </flux:subheading>
    </div>

    <x-ui.tabs :tabs="[
        'sessions' => ['label' => 'Sessions'],
        'packages' => ['label' => 'Packages'],
        'vouchers' => ['label' => 'Vouchers'],
    ]" :active="$tab" />

    @if ($tab === 'sessions')
        <div>
            <livewire:router.sessions lazy />
        </div>
    @elseif ($tab === 'packages')
        <div>
            <livewire:router.packages lazy />
        </div>
    @elseif ($tab === 'vouchers')
        <div>
            <livewire:hotspot.vouchers lazy />
        </div>
    @endif
</div>
