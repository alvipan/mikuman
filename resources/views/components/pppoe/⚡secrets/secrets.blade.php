<div>
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="lg">PPPoE Secrets</flux:heading>
            <flux:text class="mt-1">
                Kelola akun pelanggan dan masa berlangganan PPPoE.
            </flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="openCreateModal">
            Tambah Secret
        </flux:button>
    </div>

    {{-- Filters --}}
    <div class="mt-6 grid gap-3 sm:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari username atau nama..."
            icon="magnifying-glass" clearable />

        <flux:select wire:model.live="statusFilter">
            <flux:select.option value="">Semua Status</flux:select.option>
            <flux:select.option value="active">Aktif</flux:select.option>
            <flux:select.option value="overdue">Terlambat</flux:select.option>
            <flux:select.option value="isolated">Terisolasi</flux:select.option>
            <flux:select.option value="inactive">Nonaktif</flux:select.option>
        </flux:select>

        <flux:select wire:model.live="packageFilter">
            <flux:select.option value="">Semua Paket</flux:select.option>
            @foreach ($this->packages as $package)
                <flux:select.option value="{{ $package->id }}">
                    {{ $package->name }}
                </flux:select.option>
            @endforeach
        </flux:select>
    </div>

    {{-- Table --}}
    <div class="mt-4 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-800/50 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium">Username</th>
                        <th class="px-4 py-3 text-left font-medium">Pelanggan</th>
                        <th class="px-4 py-3 text-left font-medium">Paket</th>
                        <th class="px-4 py-3 text-left font-medium">Jatuh Tempo</th>
                        <th class="px-4 py-3 text-left font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($this->secrets as $secret)
                        <tr wire:key="secret-{{ $secret->id }}">
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-white">
                                {{ $secret->username }}
                            </td>

                            <td class="px-4 py-3">
                                {{ $secret->name ?: '-' }}
                            </td>

                            <td class="px-4 py-3">
                                {{ $secret->package?->name ?: '-' }}
                            </td>

                            <td class="px-4 py-3">
                                {{ $secret->next_due_at?->format('d M Y') }}
                            </td>

                            <td class="px-4 py-3">
                                @if (!$secret->is_active)
                                    <flux:badge color="zinc">Nonaktif</flux:badge>
                                @elseif ($secret->isIsolated())
                                    <flux:badge color="warning">Terisolasi</flux:badge>
                                @elseif ($secret->isOverdue())
                                    <flux:badge color="danger">Terlambat</flux:badge>
                                @else
                                    <flux:badge color="success">Aktif</flux:badge>
                                @endif
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <flux:button size="sm" variant="ghost" icon="eye"
                                        wire:click="showDetail('{{ $secret->id }}')" tooltip="Detail" />

                                    <flux:button size="sm" variant="ghost" icon="refresh-cw"
                                        wire:click="syncSecret('{{ $secret->id }}')" wire:loading.attr="disabled"
                                        wire:target="syncSecret('{{ $secret->id }}')" tooltip="Sinkronisasi" />

                                    <flux:button size="sm" variant="ghost" icon="pencil"
                                        wire:click="openEditModal('{{ $secret->id }}')" tooltip="Edit" />

                                    <flux:button size="sm" variant="ghost" color="danger" icon="trash-2"
                                        wire:click="confirmDelete('{{ $secret->id }}')" tooltip="Hapus" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center">
                                <flux:icon.users class="mx-auto size-8 text-zinc-400" />

                                <flux:heading size="sm" class="mt-3">
                                    Belum ada secret
                                </flux:heading>

                                <flux:text class="mt-1">
                                    @if ($search || $statusFilter || $packageFilter)
                                        Tidak ditemukan secret sesuai filter.
                                    @else
                                        Tambahkan akun PPPoE untuk mulai mengelola pelanggan.
                                    @endif
                                </flux:text>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->secrets->hasPages())
            <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">
                {{ $this->secrets->links() }}
            </div>
        @endif
    </div>

    {{-- Create / Edit Modal --}}
    <flux:modal wire:model="isModalOpen" class="md:w-[500px]">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">
                    {{ $isEditMode ? 'Edit Secret' : 'Tambah Secret' }}
                </flux:heading>
                <flux:text class="mt-1">
                    Masukkan informasi akun PPPoE pelanggan.
                </flux:text>
            </div>

            <flux:input label="Username" wire:model="username" placeholder="username" required />

            <flux:input label="Password" type="password" wire:model="password"
                :placeholder="$isEditMode ? 'Kosongkan jika tidak diubah' : 'Password secret'"
                :required="!$isEditMode" />

            <flux:input label="Nama Pelanggan" wire:model="name" placeholder="Nama pelanggan" />

            <flux:select label="Paket PPPoE" wire:model="packageId" required>
                <flux:select.option value="">Pilih paket</flux:select.option>
                @foreach ($this->packages as $package)
                    <flux:select.option value="{{ $package->id }}">
                        {{ $package->name }} - {{ $package->rate_limit }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:input label="Tanggal Mulai" type="date" wire:model="startedAt" required />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">
                        Batal
                    </flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    {{ $isEditMode ? 'Simpan Perubahan' : 'Buat Secret' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Detail Modal --}}
    <flux:modal wire:model="isDetailModalOpen" class="md:w-[500px]">
        @if ($this->selectedSecret)
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">Detail Secret</flux:heading>
                    <flux:text class="mt-1">
                        Informasi akun dan langganan pelanggan.
                    </flux:text>
                </div>

                <div class="space-y-3">
                    <div class="flex justify-between gap-4">
                        <flux:text>Username</flux:text>
                        <flux:text class="font-medium">{{ $this->selectedSecret->username }}</flux:text>
                    </div>

                    <div class="flex justify-between gap-4">
                        <flux:text>Nama Pelanggan</flux:text>
                        <flux:text class="font-medium">{{ $this->selectedSecret->name ?: '-' }}</flux:text>
                    </div>

                    <div class="flex justify-between gap-4">
                        <flux:text>Paket</flux:text>
                        <flux:text class="font-medium">{{ $this->selectedSecret->package?->name ?: '-' }}</flux:text>
                    </div>

                    <div class="flex justify-between gap-4">
                        <flux:text>Profil User Manager</flux:text>
                        <flux:text class="font-medium">{{ $this->selectedSecret->profile ?: '-' }}</flux:text>
                    </div>

                    <div class="flex justify-between gap-4">
                        <flux:text>Tanggal Mulai</flux:text>
                        <flux:text class="font-medium">
                            {{ $this->selectedSecret->started_at?->format('d M Y') }}
                        </flux:text>
                    </div>

                    <div class="flex justify-between gap-4">
                        <flux:text>Jatuh Tempo</flux:text>
                        <flux:text class="font-medium">
                            {{ $this->selectedSecret->next_due_at?->format('d M Y') }}
                        </flux:text>
                    </div>

                    <div class="flex justify-between gap-4">
                        <flux:text>Hari Penagihan</flux:text>
                        <flux:text class="font-medium">
                            {{ $this->selectedSecret->billing_day }}
                        </flux:text>
                    </div>

                    <div class="flex justify-between gap-4">
                        <flux:text>Status</flux:text>
                        @if (!$this->selectedSecret->is_active)
                            <flux:badge color="zinc">Nonaktif</flux:badge>
                        @elseif ($this->selectedSecret->isIsolated())
                            <flux:badge color="warning">Terisolasi</flux:badge>
                        @elseif ($this->selectedSecret->isOverdue())
                            <flux:badge color="danger">Terlambat</flux:badge>
                        @else
                            <flux:badge color="success">Aktif</flux:badge>
                        @endif
                    </div>
                </div>

                <div class="flex justify-end">
                    <flux:modal.close>
                        <flux:button variant="ghost">Tutup</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Delete Confirmation --}}
    <flux:modal wire:model="showDeleteModal" class="md:w-[400px]">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Hapus Secret?</flux:heading>
                <flux:text class="mt-1">
                    Akun akan dihapus dari User Manager dan database Mikuman.
                    Tindakan ini tidak dapat dibatalkan.
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button variant="ghost" wire:click="cancelDelete">
                    Batal
                </flux:button>

                <flux:button variant="danger" wire:click="deleteSecret" wire:loading.attr="disabled">
                    Hapus Secret
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
