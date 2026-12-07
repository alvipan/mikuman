<div>
    <div class="flex flex-col gap-6">
        {{-- Header --}}
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <flux:heading size="xl">Router Server</flux:heading>
                <flux:subheading>
                    Kelola MikroTik yang menjalankan User Manager sebagai RADIUS Server.
                </flux:subheading>
            </div>

            <flux:button variant="primary" icon="plus" wire:click="openCreateModal">
                Tambah Server
            </flux:button>
        </div>

        {{-- Router Table --}}
        <flux:card>
            <flux:table :paginate="$this->routers" bleed container:class="mb-0">
                <flux:table.columns>
                    <flux:table.column>Server</flux:table.column>
                    <flux:table.column>Alamat</flux:table.column>
                    <flux:table.column>Protocol</flux:table.column>
                    <flux:table.column align="center">NAS</flux:table.column>
                    <flux:table.column align="center">Status</flux:table.column>
                    <flux:table.column align="end">Aksi</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->routers as $router)
                        <flux:table.row :key="$router->id">
                            <flux:table.cell>
                                <div class="font-medium">{{ $router->name }}
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $router->address . ':' . $router->port }}
                            </flux:table.cell>

                            <flux:table.cell>
                                <flux:badge color="{{ $router->protocol === 'http' ? 'yellow' : 'green' }}"
                                    size="sm">
                                    {{ strtoupper($router->protocol) }}
                                </flux:badge>
                            </flux:table.cell>

                            <flux:table.cell align="center">
                                {{ $router->routers_count }}
                            </flux:table.cell>

                            <flux:table.cell align="center">
                                @if ($router->is_active)
                                    <flux:badge color="green">Aktif</flux:badge>
                                @else
                                    <flux:badge color="red">Nonaktif</flux:badge>
                                @endif
                            </flux:table.cell>

                            <flux:table.cell align="end">
                                <div class="flex justify-end gap-2">
                                    <flux:button size="sm" variant="ghost"
                                        wire:click="startRouterSetup('{{ $router->id }}')">
                                        Setup
                                    </flux:button>

                                    <flux:button size="sm" variant="ghost"
                                        wire:click="enterServer('{{ $router->id }}')">
                                        Kelola
                                    </flux:button>

                                    <flux:button size="sm" variant="ghost"
                                        wire:click="testConnection('{{ $router->id }}')" wire:loading.attr="disabled"
                                        wire:target="testConnection">
                                        Ping
                                    </flux:button>

                                    <flux:button size="sm" variant="ghost"
                                        wire:click="openEditModal('{{ $router->id }}')">
                                        Edit
                                    </flux:button>

                                    <flux:button size="sm" variant="ghost" color="red"
                                        wire:click="confirmDelete('{{ $router->id }}')">
                                        Hapus
                                    </flux:button>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6">
                                <div class="py-10 text-center">
                                    <flux:icon.server class="mx-auto mb-2 size-8 text-zinc-400" />

                                    <flux:heading size="lg">Belum ada server</flux:heading>

                                    <flux:text class="text-zinc-500">
                                        Tambahkan MikroTik User Manager untuk mulai mengelola NAS.
                                    </flux:text>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    </div>

    {{-- Create / Edit Modal --}}
    <flux:modal wire:model="isModalOpen" class="md:w-[500px]">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ $isEditMode ? 'Edit Server' : 'Tambah Server' }}
                </flux:heading>

                <flux:subheading>
                    Konfigurasi koneksi API MikroTik User Manager.
                </flux:subheading>
            </div>

            <div class="space-y-4">
                <flux:input label="Nama Server" placeholder="Contoh: RADIUS Server Utama" wire:model="name" required />

                <flux:input label="Alamat IP / Host" placeholder="192.168.1.1" wire:model="address" required />

                <div class="grid grid-cols-2 gap-4">
                    <flux:select label="Protocol" wire:model="protocol">
                        <flux:select.option value="http">HTTP</flux:select.option>
                        <flux:select.option value="https">HTTPS</flux:select.option>
                    </flux:select>

                    <flux:input label="Port API" type="number" wire:model="port" min="1" max="65535"
                        required />
                </div>

                <flux:input label="Username API" wire:model="username" required />

                <flux:input label="Password API" type="password" wire:model="password" viewable
                    placeholder="{{ $isEditMode ? 'Kosongkan jika tidak diubah' : 'Masukkan password API' }}"
                    autocomplete="new-password" />
            </div>

            <div class="flex justify-end gap-2">
                <flux:button variant="ghost" type="button" wire:click="closeModal">
                    Batal
                </flux:button>

                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">
                        {{ $isEditMode ? 'Simpan Perubahan' : 'Tambah Server' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Menyimpan...
                    </span>
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Router Setup Modal --}}
    <x-ui.modal.setup-progress open="isSetupModalOpen" title="Setup Router Server" :subtitle="'Menyiapkan User Manager pada ' . $setupRouterName . '.'" :steps="$setupSteps"
        :error="$setupError" :completed="$setupCompleted" event-name="router-setup-next-step" success-title="Setup berhasil"
        success-text="User Manager dan User Groups sudah siap digunakan." loading-text="Menyiapkan Router..."
        key-prefix="router-setup-step" icon="server" />

    {{-- Delete Confirmation --}}
    <x-ui.confirm-modal wire:model="showDeleteModal" title="Hapus router?"
        description="Router akan dihapus dari database. Tindakan ini tidak dapat dibatalkan." confirm-text="Hapus"
        confirm-action="deleteRouter" loading-target="deleteRouter" />
</div>
