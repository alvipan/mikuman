<div class="space-y-6">
    <!-- Header Tenant Aktif -->
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Dashboard</flux:heading>
        <flux:button variant="subtle" icon="arrow-path" wire:click="fetchSystemResource">
            Refresh Status
        </flux:button>
    </div>

    <!-- Status Cards -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <flux:subheading>Status Koneksi</flux:subheading>
            <div class="mt-2 flex items-center gap-2">
                @if ($isOnline)
                    <span class="size-3 animate-pulse rounded-full bg-emerald-500"></span>
                    <span class="text-lg font-semibold text-emerald-600 dark:text-emerald-400">Online</span>
                @else
                    <span class="size-3 rounded-full bg-rose-500"></span>
                    <span class="text-lg font-semibold text-rose-600 dark:text-rose-400">Offline</span>
                @endif
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <flux:subheading>Versi RouterOS</flux:subheading>
            <div class="mt-2 font-mono text-xl font-bold">
                {{ $systemResource['version'] ?? '-' }}
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <flux:subheading>Uptime</flux:subheading>
            <div class="mt-2 font-mono text-xl font-bold">
                {{ formatValidity($systemResource['uptime']) }}
            </div>
        </div>
    </div>
</div>
