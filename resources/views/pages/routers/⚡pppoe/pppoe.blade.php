<div class="space-y-6">
    <div>
        <flux:heading size="xl">PPPoE</flux:heading>
        <flux:subheading>
            Kelola paket dan voucher PPPoE.
        </flux:subheading>
    </div>

    <x-ui.tabs :tabs="[
        'sessions' => ['label' => 'Sessions'],
        'packages' => ['label' => 'Packages'],
        'secrets' => ['label' => 'Secrets'],
    ]" :active="$tab" />

    @if ($tab === 'sessions')
        <div>
            <livewire:router.sessions type="pppoe" lazy />
        </div>
    @elseif ($tab === 'packages')
        <div>
            <livewire:router.packages type="pppoe" lazy />
        </div>
    @elseif ($tab === 'secrets')
        <div>
            <livewire:pppoe.secrets lazy />
        </div>
    @endif
</div>
