<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <flux:heading size="xl">NAS Routers</flux:heading>
            <flux:subheading>
                Kelola router NAS yang terhubung ke
                {{ $this->server->name }}.
            </flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">
            Tambah NAS
        </flux:button>
    </div>

    {{-- NAS List --}}
    <flux:card class="space-y-6">
        <div class="flex items-center justify-between">
            <flux:heading size="lg">Daftar NAS</flux:heading>

            <flux:badge color="info">
                {{ $this->nases->count() }} NAS
            </flux:badge>
        </div>

        <flux:table bleed container:class="mb-0">
            <flux:table.columns>
                <flux:table.column>Nama</flux:table.column>
                <flux:table.column>Address</flux:table.column>
                <flux:table.column>Protocol</flux:table.column>
                <flux:table.column>CoA Port</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column align="end">Aksi</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->nases as $nas)
                    <flux:table.row wire:key="nas-row-{{ $nas->id }}">
                        <flux:table.cell variant="strong">
                            {{ $nas->name }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $nas->address . ':' . $nas->port }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge color="{{ $nas->protocol === 'http' ? 'yellow' : 'green' }}" size="sm">
                                {{ strtoupper($nas->protocol) }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $nas->coa_port ?? 3799 }}
                        </flux:table.cell>

                        <flux:table.cell>
                            @if ($nas->is_active)
                                <flux:badge color="green">Aktif</flux:badge>
                            @else
                                <flux:badge color="zinc">Nonaktif</flux:badge>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            <div class="flex justify-end gap-1">
                                <flux:button size="sm" variant="ghost" wire:key="nas-setup-{{ $nas->id }}"
                                    wire:click="startSetup('{{ $nas->id }}')" wire:loading.attr="disabled"
                                    wire:target="startSetup">
                                    Setup
                                </flux:button>

                                <flux:button size="sm" variant="ghost" wire:key="nas-sync-{{ $nas->id }}"
                                    wire:click="sync('{{ $nas->id }}')" wire:loading.attr="disabled"
                                    wire:target="sync">
                                    Sync
                                </flux:button>

                                <flux:button size="sm" variant="ghost" wire:key="nas-edit-{{ $nas->id }}"
                                    wire:click="edit('{{ $nas->id }}')">
                                    Edit
                                </flux:button>

                                <flux:button size="sm" variant="ghost" color="red"
                                    wire:key="nas-delete-{{ $nas->id }}"
                                    wire:click="confirmDelete('{{ $nas->id }}')">
                                    Hapus
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6">
                            <x-ui.empty-state icon="inbox" title="Tidak ada NAS ditemukan"
                                description="Belum ada router NAS yang tersedia." />
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Form Create / Edit --}}
    @if ($showForm)
        <flux:modal name="nas-form" class="md:w-[500px]" wire:model="showForm">
            <form wire:submit="save" class="space-y-6">
                <div>
                    <flux:heading size="lg">
                        {{ $nasId ? 'Edit NAS' : 'Tambah NAS' }}
                    </flux:heading>

                    <flux:subheading>
                        Konfigurasi koneksi API RouterOS dan RADIUS client.
                    </flux:subheading>
                </div>

                {{-- Koneksi API RouterOS --}}
                <div class="space-y-4">
                    <flux:heading size="sm">Koneksi API RouterOS</flux:heading>

                    <flux:input label="Nama NAS" placeholder="Contoh: Router Hotspot Utama" wire:model="form.name"
                        required />

                    <flux:input label="Address" placeholder="Contoh: 10.30.0.2" wire:model="form.address" required />

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:select label="Protocol" wire:model="form.protocol" required>
                            <flux:select.option value="http">HTTP</flux:select.option>
                            <flux:select.option value="https">HTTPS</flux:select.option>
                        </flux:select>

                        <flux:input label="Port" type="number" min="1" max="65535"
                            placeholder="80 atau 443" wire:model="form.port" required />
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:input label="Username" placeholder="Username admin MikroTik" wire:model="form.username"
                            required />

                        <flux:input label="Password" type="password" wire:model="form.password"
                            placeholder="{{ $nasId ? 'Kosongkan jika tidak ingin mengubah' : 'Masukkan password admin' }}"
                            viewable required="{{ !$nasId }}" />
                    </div>
                </div>

                <flux:separator />

                {{-- Konfigurasi RADIUS --}}
                <div class="space-y-4">
                    <flux:heading size="sm">Konfigurasi RADIUS</flux:heading>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:input label="CoA Port" type="number" min="1" max="65535"
                            wire:model="form.coa_port" required />

                        <flux:input label="Shared Secret" type="password" wire:model="form.shared_secret"
                            placeholder="{{ $nasId ? 'Kosongkan jika tidak ingin mengubah' : 'Masukkan shared secret' }}"
                            viewable required="{{ !$nasId }}" />
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:button type="button" variant="ghost" wire:click="closeForm">
                        Batal
                    </flux:button>

                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">Simpan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    {{-- Setup Progress Modal --}}
    <x-ui.modal.setup-progress open="isSetupModalOpen" title="Setup NAS" :subtitle="'Menyiapkan ' . $setupNasName . ' agar terhubung ke RADIUS Server ' . $this->server->name . '.'" context-label="NAS"
        :context-name="$setupNasName" :server-name="$this->server->name" :steps="$setupSteps" :error="$setupError" :completed="$setupCompleted"
        event-name="nas-setup-next-step" success-title="Setup berhasil" :success-text="'NAS ' .
            $setupNasName .
            ' siap mengirim autentikasi & accounting ke RADIUS Server ' .
            $this->server->name .
            ', termasuk CoA.'"
        loading-text="Menyiapkan NAS..." key-prefix="nas-setup-step" icon="server-stack" />

    <x-ui.modal.confirm wire:model="showDeleteModal" title="Hapus NAS" :description="'NAS ' .
        ($deleteNasId ? 'ini' : '') .
        ' akan dihapus dari RADIUS Server. Tindakan ini tidak dapat dibatalkan.'" confirm-text="Ya, hapus"
        cancel-text="Batal" confirm-action="delete" variant="danger" />
</div>
