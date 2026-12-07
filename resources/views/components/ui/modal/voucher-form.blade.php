@props([
    'packages' => [],
    'resellers' => [],
])

<flux:modal name="create-voucher" {{ $attributes->class('md:w-[480px]') }}>
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">Buat Voucher</flux:heading>
            <flux:text class="mt-1">
                Voucher akan dibuat melalui User Manager.
            </flux:text>
        </div>

        <flux:field>
            <flux:label>Paket</flux:label>

            <flux:select wire:model="packageId">
                <flux:select.option value="">Pilih paket</flux:select.option>

                @foreach ($packages as $package)
                    <flux:select.option value="{{ $package->id }}">
                        {{ $package->name }}
                        (Rp{{ number_format($package->selling_price, 0, ',', '.') }})
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:error name="packageId" />
        </flux:field>

        <flux:field>
            <flux:label>Reseller</flux:label>

            <flux:select wire:model="resellerId">
                <flux:select.option value="">Stok Admin</flux:select.option>

                @foreach ($resellers as $reseller)
                    <flux:select.option value="{{ $reseller->id }}">
                        {{ $reseller->name }} ({{ $reseller->username }})
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:description>
                Kosongkan jika voucher masuk stok admin.
            </flux:description>

            <flux:error name="resellerId" />
        </flux:field>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <flux:field>
                <flux:label>Jumlah Voucher</flux:label>
                <flux:input type="number" min="1" max="200" wire:model="quantity" />

                <flux:description>
                    Maksimal 200 voucher.
                </flux:description>

                <flux:error name="quantity" />
            </flux:field>

            <flux:field>
                <flux:label>Panjang Username</flux:label>
                <flux:input type="number" min="4" max="16" wire:model="usernameLength" />
                <flux:error name="usernameLength" />
            </flux:field>
        </div>

        <flux:field>
            <flux:label>Prefix (Opsional)</flux:label>
            <flux:input wire:model="usernamePrefix" placeholder="Contoh: WIFI" />

            <flux:description>
                Prefix menggunakan huruf dan angka uppercase.
            </flux:description>

            <flux:error name="usernamePrefix" />
        </flux:field>

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">
                    Batal
                </flux:button>
            </flux:modal.close>

            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">
                    Buat Voucher
                </span>

                <span wire:loading wire:target="save">
                    Memproses...
                </span>
            </flux:button>
        </div>
    </form>
</flux:modal>
