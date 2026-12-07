<div>
    <flux:card class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <flux:heading size="lg">Voucher Hotspot</flux:heading>
                <flux:subheading>
                    Kelola dan cetak voucher hotspot.
                </flux:subheading>
            </div>

            <div class="flex items-center gap-2">
                <flux:button variant="filled" icon="printer" wire:click="openPrintModal" size="sm">
                    Print
                </flux:button>

                <flux:button variant="primary" icon="plus" wire:click="openCreateModal" size="sm">
                    Generate
                </flux:button>
            </div>
        </div>

        {{-- Filters --}}
        <div class="flex flex-col items-center justify-between gap-3 md:flex-row">
            <div class="w-full md:w-auto">
                <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari username..."
                    icon="magnifying-glass" />
            </div>

            <div class="flex items-center gap-3">
                <flux:select wire:model.live="statusFilter">
                    <flux:select.option value="">All Status</flux:select.option>
                    <flux:select.option value="used">Used</flux:select.option>
                    <flux:select.option value="unused">Unused</flux:select.option>
                    <flux:select.option value="active">Active</flux:select.option>
                    <flux:select.option value="expired">Expired</flux:select.option>
                    <flux:select.option value="disabled">Disabled</flux:select.option>
                </flux:select>

                <flux:select wire:model.live="packageFilter">
                    <flux:select.option value="">All Package</flux:select.option>
                    @foreach ($this->packages as $package)
                        <flux:select.option value="{{ $package->id }}">
                            {{ $package->name }}
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="resellerFilter">
                    <flux:select.option value="">All Reseller</flux:select.option>
                    <flux:select.option value="0">Stok Admin</flux:select.option>
                    @foreach ($this->resellers as $reseller)
                        <flux:select.option value="{{ $reseller->id }}">
                            {{ $reseller->name }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        {{-- Voucher List --}}
        <div class="mt-6">
            <flux:table bleed container:class="mb-0">
                <flux:table.columns>
                    <flux:table.column>Username</flux:table.column>
                    <flux:table.column>Package</flux:table.column>
                    <flux:table.column>Reseller</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    <flux:table.column>Sync</flux:table.column>
                    <flux:table.column>Batch</flux:table.column>
                    <flux:table.column>Created at</flux:table.column>
                    <flux:table.column>Used at</flux:table.column>
                    <flux:table.column>Expired at</flux:table.column>
                    <flux:table.column align="end">Action</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->vouchers as $voucher)
                        <flux:table.row wire:key="voucher-{{ $voucher->id }}">
                            <flux:table.cell>
                                <flux:text class="font-mono font-medium">
                                    {{ $voucher->username }}
                                </flux:text>
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $voucher->package?->name ?? '-' }}
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $voucher->reseller?->name ?? 'Admin' }}
                            </flux:table.cell>

                            <flux:table.cell>
                                @php
                                    $statusColor = match ($voucher->status) {
                                        'unused' => 'zinc',
                                        'active' => 'green',
                                        'used' => 'blue',
                                        'expired' => 'amber',
                                        'disabled' => 'red',
                                        default => 'zinc',
                                    };
                                @endphp

                                <flux:badge color="{{ $statusColor }}" size="sm">
                                    {{ ucfirst($voucher->status) }}
                                </flux:badge>
                            </flux:table.cell>

                            {{-- Kolom Sync (indikator visual saja) --}}
                            <flux:table.cell>
                                @if ($voucher->synced_at)
                                    <flux:badge color="green" size="sm" icon="check">
                                        Synced
                                    </flux:badge>
                                @elseif ($voucher->sync_error)
                                    <flux:badge color="red" size="sm" icon="exclamation-triangle"
                                        title="{{ $voucher->sync_error }}">
                                        Gagal
                                    </flux:badge>
                                @else
                                    <flux:badge color="amber" size="sm" icon="clock">
                                        Pending
                                    </flux:badge>
                                @endif
                            </flux:table.cell>

                            <flux:table.cell>
                                <flux:text class="font-mono">
                                    {{ $voucher->batch_id ? substr($voucher->batch_id, 0, 8) : '-' }}
                                </flux:text>
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $voucher->created_at?->format('d M Y H:i') ?? '-' }}
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $voucher->activated_at?->format('d M Y H:i') ?? '-' }}
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $voucher->expired_at?->format('d M Y H:i') ?? '-' }}
                            </flux:table.cell>

                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost"
                                    wire:click="showDetail({{ $voucher->id }})"
                                    wire:target='showDetail({{ $voucher->id }})'>
                                    Detail
                                </flux:button>

                                <flux:button size="sm" variant="ghost" color="red"
                                    wire:click="confirmDelete({{ $voucher->id }})">
                                    Hapus
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="10">
                                <x-ui.empty-state icon="inbox" title="Tidak ada voucher ditemukan"
                                    description="Belum ada voucher yang tersedia." />
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>

            <div class="mt-4">
                {{ $this->vouchers->links() }}
            </div>
        </div>
    </flux:card>

    {{-- Print Modal --}}
    <flux:modal wire:model="isPrintModalOpen" class="md:w-[450px]">
        <form wire:submit="print" class="space-y-6">
            <div>
                <flux:heading size="lg">Print Voucher</flux:heading>
                <flux:subheading>
                    Pilih batch, warna, dan opsi cetak voucher hotspot.
                </flux:subheading>
            </div>

            <flux:select label="Pilih Batch" wire:model="printBatchId" required>
                <flux:select.option value="">Pilih Batch</flux:select.option>
                @foreach ($this->printBatches as $batch)
                    <flux:select.option value="{{ $batch }}">
                        {{ substr($batch, 0, 8) }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:select label="Pilih Warna" wire:model="printColor" required>
                @foreach ($printColorOptions as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:checkbox wire:model="printShowQr" label="Tampilkan Barcode (QR)" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">Batal</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="print">
                    <span wire:loading.remove wire:target="print">Cetak</span>
                    <span wire:loading wire:target="print">Menyiapkan...</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.modal.voucher-form wire:model="isModalOpen" :packages="$this->packages" :resellers="$this->resellers" />

    <x-ui.modal.voucher-detail wire:model="isDetailModalOpen" :voucher="$this->selectedVoucher" :voucher-monitor="$voucherMonitor" :monitor-error="$monitorError" />

    <x-ui.confirm-modal wire:model="showDeleteModal" title="Hapus voucher?"
        description="Voucher akan dihapus dari database. Jika sudah tersinkron, voucher juga akan dihapus dari User Manager MikroTik. Tindakan ini tidak dapat dibatalkan."
        confirm-text="Hapus" confirm-action="deleteVoucher" loading-target="deleteVoucher" />
</div>

@script
    <script>
        Livewire.on('open-print-window', ({
            url
        }) => {
            window.open(url, '_blank', 'noopener');
        });
    </script>
@endscript
