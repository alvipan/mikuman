<div>
    <flux:card class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="lg">
                    Active Sessions {{ $type === 'pppoe' ? 'PPPoE' : 'Hotspot' }}
                </flux:heading>
                <flux:subheading>
                    Daftar koneksi {{ $type === 'pppoe' ? 'PPPoE' : 'hotspot' }} aktif.
                </flux:subheading>
            </div>
            <div class="flex items-center gap-2">
                <flux:button size="sm" wire:click="refreshSessions" wire:loading.attr="disabled"
                    wire:target="refreshSessions" variant="outline" icon="arrow-path">
                    Refresh
                </flux:button>
            </div>
        </div>

        @if ($error)
            <flux:callout variant="danger">{{ $error }}</flux:callout>
        @else
            <flux:table bleed container:class="mb-0">
                <flux:table.columns>
                    <flux:table.column>User</flux:table.column>
                    <flux:table.column>IP Address</flux:table.column>
                    <flux:table.column>MAC Address</flux:table.column>
                    <flux:table.column>Uptime</flux:table.column>
                    <flux:table.column>Download / Upload</flux:table.column>
                    <flux:table.column align="end">Aksi</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($sessions as $session)
                        <flux:table.row wire:key="session-{{ $session['user'] ?? $loop->index }}">
                            <flux:table.cell>
                                <flux:text class="font-mono font-medium">{{ $session['user'] ?? '-' }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell>{{ $session['user-address'] ?? ($session['address'] ?? '-') }}
                            </flux:table.cell>
                            <flux:table.cell>{{ $session['calling-station-id'] ?? ($session['caller-id'] ?? '-') }}
                            </flux:table.cell>
                            <flux:table.cell>{{ formatValidity($session['uptime'] ?? '0s') }}</flux:table.cell>
                            <flux:table.cell>
                                <span class="text-blue-500">{{ formatBytes($session['download'] ?? 0) }}</span> /
                                <span class="text-green-500">{{ formatBytes($session['upload'] ?? 0) }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost"
                                    wire:click="showDetail('{{ $session['user'] ?? '' }}')"
                                    wire:target="showDetail('{{ $session['user'] ?? '' }}')">
                                    Detail
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6">
                                <x-ui.empty-state icon="inbox" title="Tidak ada session ditemukan"
                                    description="Belum ada session yang tersedia." />
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        @endif

        <div wire:loading wire:target="refreshSessions">
            <flux:text size="sm" class="text-zinc-500">Memuat sessions...</flux:text>
        </div>
    </flux:card>

    {{-- Modal Detail Live Monitor --}}
    <flux:modal wire:model="isDetailModalOpen" class="md:w-[500px]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Detail Monitor</flux:heading>
                <flux:subheading>Voucher: {{ $selectedUsername }}</flux:subheading>
            </div>

            @if ($monitorError)
                <flux:callout variant="danger" icon="exclamation-triangle">
                    {{ $monitorError }}
                </flux:callout>
            @elseif (!empty($monitorData))
                <div class="grid grid-cols-2 gap-4">
                    <div class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800">
                        <flux:text class="text-sm text-zinc-500">Uptime</flux:text>
                        <flux:heading size="md">{{ formatValidity($monitorData['total-uptime'] ?? '0s') }}
                        </flux:heading>
                    </div>
                    <div class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800">
                        <flux:text class="text-sm text-zinc-500">Active Sessions</flux:text>
                        <flux:heading size="md">{{ $monitorData['active-sessions'] ?? '-' }}</flux:heading>
                    </div>
                    <div class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800">
                        <flux:text class="text-sm text-zinc-500">Download</flux:text>
                        <flux:heading size="md" class="text-blue-500">
                            {{ formatBytes($monitorData['total-download'] ?? 0) }}</flux:heading>
                    </div>
                    <div class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800">
                        <flux:text class="text-sm text-zinc-500">Upload</flux:text>
                        <flux:heading size="md" class="text-green-500">
                            {{ formatBytes($monitorData['total-upload'] ?? 0) }}</flux:heading>
                    </div>
                </div>
            @else
                <flux:text class="py-4 text-center text-zinc-500">Memuat data monitor...</flux:text>
            @endif

            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="ghost">Tutup</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
