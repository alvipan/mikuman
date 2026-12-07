<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">Reseller</flux:heading>
            <flux:text class="mt-1">
                Kelola akun reseller dan batas kredit.
            </flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="openCreateModal">
            Tambah Reseller
        </flux:button>
    </div>

    <flux:card class="space-y-6">
        <flux:table bleed container:class="mb-0">
            <flux:table.columns>
                <flux:table.column>Reseller</flux:table.column>
                <flux:table.column>Phone</flux:table.column>
                <flux:table.column>Credit</flux:table.column>
                <flux:table.column>Balance</flux:table.column>
                <flux:table.column>Voucher</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column align="end">Aksi</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->resellers as $reseller)
                    <flux:table.row wire:key="reseller-{{ $reseller->id }}">
                        <flux:table.cell>
                            <div class="font-medium">
                                {{ $reseller->name }}
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $reseller->phone ?: '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            Rp {{ number_format($reseller->credit_limit, 0, ',', '.') }}
                        </flux:table.cell>

                        <flux:table.cell>
                            Rp {{ number_format($reseller->balance, 0, ',', '.') }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ number_format($reseller->vouchers_count) }}
                        </flux:table.cell>

                        <flux:table.cell>
                            @if ($reseller->is_active)
                                <flux:badge color="green" size="sm">Aktif</flux:badge>
                            @else
                                <flux:badge color="zinc" size="sm">Nonaktif</flux:badge>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            <div class="flex justify-end gap-1">
                                <flux:button size="sm" variant="ghost"
                                    wire:click="openEditModal({{ $reseller->id }})"
                                    wire:target="openEditModal({{ $reseller->id }})">
                                    Edit
                                </flux:button>

                                <flux:button size="sm" variant="ghost" color="red"
                                    wire:click="delete({{ $reseller->id }})"
                                    wire:confirm="Yakin ingin menghapus reseller ini?">
                                    Hapus
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7">
                            <div class="py-8 text-center">
                                <flux:text>
                                    Belum ada reseller.
                                </flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        @if ($this->resellers->hasPages())
            {{ $this->resellers->links() }}
        @endif
    </flux:card>

    <flux:modal name="reseller-form" wire:model="isModalOpen" class="md:w-[500px]">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ $isEditMode ? 'Edit Reseller' : 'Tambah Reseller' }}
                </flux:heading>

                <flux:text class="mt-1">
                    Masukkan informasi akun reseller.
                </flux:text>
            </div>

            <flux:field>
                <flux:label>Nama</flux:label>
                <flux:input wire:model="name" placeholder="Nama reseller" />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>Username</flux:label>
                <flux:input wire:model="username" placeholder="Username login" />
                <flux:error name="username" />
            </flux:field>

            <flux:field>
                <flux:label>
                    Password
                    @if ($isEditMode)
                        <span class="text-zinc-500">(Kosongkan jika tidak diubah)</span>
                    @endif
                </flux:label>

                <flux:input type="password" wire:model="password" autocomplete="new-password"
                    placeholder="Minimal 8 karakter" />

                <flux:error name="password" />
            </flux:field>

            <flux:field>
                <flux:label>Nomor Telepon</flux:label>
                <flux:input wire:model="phone" placeholder="08xxxxxxxxxx" />
                <flux:error name="phone" />
            </flux:field>

            <flux:field>
                <flux:label>Alamat</flux:label>
                <flux:textarea wire:model="address" rows="2" placeholder="Alamat reseller" />
                <flux:error name="address" />
            </flux:field>

            <flux:field>
                <flux:label>Credit Limit</flux:label>
                <flux:input type="number" min="0" step="1000" wire:model="creditLimit" />
                <flux:description>
                    Default Rp500.000. Batas kredit reseller.
                </flux:description>
                <flux:error name="creditLimit" />
            </flux:field>

            <flux:field>
                <flux:label>Status</flux:label>
                <flux:select wire:model="isActive">
                    <flux:select.option value="1">Aktif</flux:select.option>
                    <flux:select.option value="0">Nonaktif</flux:select.option>
                </flux:select>
                <flux:error name="isActive" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="closeModal">
                    Batal
                </flux:button>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">
                        {{ $isEditMode ? 'Simpan Perubahan' : 'Tambah Reseller' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Menyimpan...
                    </span>
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
