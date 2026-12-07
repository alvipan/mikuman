<div class="space-y-6">
    <flux:card class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                {{-- Judul dan subjudul dinamis --}}
                <flux:heading size="lg">
                    Paket {{ $type === 'pppoe' ? 'PPPoE' : 'Hotspot' }}
                </flux:heading>
                <flux:subheading>
                    Kelola paket {{ $type === 'pppoe' ? 'PPPoE' : 'hotspot' }}.
                </flux:subheading>
            </div>

            <flux:button size="sm" wire:click="openCreateModal" variant="primary" icon="plus">
                Tambah
            </flux:button>
        </div>

        <flux:table :paginate="$this->packages" bleed container:class="mb-0">
            <flux:table.columns>
                <flux:table.column>Nama Paket</flux:table.column>
                <flux:table.column>Kecepatan</flux:table.column>
                <flux:table.column>Masa Aktif</flux:table.column>
                <flux:table.column align="end">Shared Users</flux:table.column>
                <flux:table.column align="end">Harga Modal</flux:table.column>
                <flux:table.column align="end">Harga Jual</flux:table.column>
                <flux:table.column align="center">Status</flux:table.column>
                <flux:table.column align="end">Aksi</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->packages as $package)
                    <flux:table.row wire:key="package-{{ $package->id }}">
                        <flux:table.cell>
                            <div class="font-medium">
                                {{ $package->name }}
                            </div>

                            <div class="text-xs text-zinc-500">
                                {{ $package->shared_users }} perangkat
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $package->rate_limit ?: '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $package->validity ?: 'Unlimited' }}
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            {{ $package->shared_users }}
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            Rp{{ number_format((float) $package->base_price, 0, ',', '.') }}
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            Rp{{ number_format((float) $package->selling_price, 0, ',', '.') }}
                        </flux:table.cell>

                        <flux:table.cell align="center">
                            @if ($package->is_active)
                                <flux:badge color="green" size="sm">Aktif</flux:badge>
                            @else
                                <flux:badge color="zinc" size="sm">Nonaktif</flux:badge>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            <div class="flex justify-end gap-1">
                                <flux:button size="sm" variant="ghost"
                                    wire:click="openEditModal({{ $package->id }})">
                                    Edit
                                </flux:button>

                                <flux:button size="sm" variant="ghost" color="danger"
                                    wire:click="confirmDelete({{ $package->id }})">
                                    Hapus
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="8">
                            <x-ui.empty-state icon="inbox" title="Tidak ada paket ditemukan"
                                description="Belum ada paket yang tersedia." />
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="isModalOpen" class="md:w-[550px]">
        <form wire:submit="save" class="space-y-6">
            <div>
                {{-- Judul form dinamis --}}
                <flux:heading size="lg">
                    {{ $isEditMode ? 'Edit' : 'Tambah' }} Paket {{ $type === 'pppoe' ? 'PPPoE' : 'Hotspot' }}
                </flux:heading>

                <flux:subheading>
                    Informasi paket {{ $type === 'pppoe' ? 'PPPoE' : 'Hotspot' }}.
                </flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <flux:input wire:model="name" label="Nama Paket" placeholder="Contoh: Voucher Harian" />
                </div>

                <flux:input wire:model="rateLimit" label="Rate Limit" placeholder="Contoh: 5M/5M" />

                <flux:input wire:model="sharedUsers" type="number" min="1" label="Batas Perangkat" />

                <flux:input wire:model="basePrice" type="number" min="0" step="0.01" label="Harga Modal" />

                <flux:input wire:model="sellingPrice" type="number" min="0" step="0.01" label="Harga Jual" />

                <flux:input wire:model="validity" label="Masa Aktif" placeholder="Contoh: 1d, 7d, 30d" />

                <div class="flex items-end pb-2">
                    <flux:checkbox wire:model="isActive" label="Paket aktif" />
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="closeModal">
                    Batal
                </flux:button>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                    {{ $isEditMode ? 'Simpan Perubahan' : 'Simpan Paket' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-modal wire:model="showDeleteModal" title="Hapus paket?"
        description="Paket akan dihapus secara permanen. Tindakan ini tidak dapat dibatalkan." confirm-text="Hapus"
        confirm-action="deletePackage" loading-target="deletePackage" />
</div>
