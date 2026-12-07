@props([
    'voucher' => null,
    'voucherMonitor' => [],
    'monitorError' => null,
])

@php
    $formatBytes = function ($bytes) {
        $bytes = (float) ($bytes ?? 0);

        if ($bytes < 1024) {
            return number_format($bytes, 0, ',', '.') . ' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $size = $bytes / 1024;

        foreach ($units as $unit) {
            if ($size < 1024 || $unit === 'TB') {
                return number_format($size, 2, ',', '.') . ' ' . $unit;
            }

            $size /= 1024;
        }
    };
@endphp

<flux:modal name="voucher-detail" {{ $attributes->class('md:w-[600px]') }}>
    @if ($voucher)
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Detail Voucher</flux:heading>
                <flux:text class="mt-1">
                    Informasi voucher dan statistik.
                </flux:text>
            </div>

            {{-- Informasi Voucher --}}
            <div class="space-y-3">
                <flux:heading size="sm">Informasi Voucher</flux:heading>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <flux:text size="sm" class="text-zinc-500">Username</flux:text>
                        <flux:text class="font-medium">
                            {{ $voucher->username }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Password</flux:text>
                        <flux:text class="font-medium">
                            {{ $voucher->password }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Paket</flux:text>
                        <flux:text class="font-medium">
                            {{ $voucher->package?->name ?? '-' }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Reseller</flux:text>
                        <flux:text class="font-medium">
                            {{ $voucher->reseller?->name ?? 'Stok Admin' }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Status</flux:text>
                        <flux:badge
                            color="{{ match ($voucher->status) {
                                'unused' => 'zinc',
                                'active' => 'green',
                                'expired' => 'amber',
                                'disabled' => 'red',
                                default => 'zinc',
                            } }}">
                            {{ ucfirst($voucher->status) }}
                        </flux:badge>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Batch</flux:text>
                        <flux:text class="font-mono">
                            {{ $voucher->batch_id ? substr($voucher->batch_id, 0, 8) : '-' }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Harga Dasar</flux:text>
                        <flux:text class="font-medium">
                            Rp{{ number_format($voucher->base_price, 0, ',', '.') }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Harga Jual</flux:text>
                        <flux:text class="font-medium">
                            Rp{{ number_format($voucher->selling_price, 0, ',', '.') }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Dibuat</flux:text>
                        <flux:text>
                            {{ $voucher->created_at?->format('d M Y H:i') ?? '-' }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Diaktifkan</flux:text>
                        <flux:text>
                            {{ $voucher->activated_at?->format('d M Y H:i') ?? '-' }}
                        </flux:text>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">Kedaluwarsa</flux:text>
                        <flux:text>
                            {{ $voucher->expired_at?->format('d M Y H:i') ?? '-' }}
                        </flux:text>
                    </div>
                </div>
            </div>

            <flux:separator />

            {{-- User Manager Statistics --}}
            <div class="space-y-3">
                <div>
                    <flux:heading size="sm">Statistik User</flux:heading>
                    <flux:text size="xs" class="mt-1">
                        Data aktual dari router.
                    </flux:text>
                </div>

                @if ($monitorError)
                    <flux:callout variant="warning" icon="exclamation-triangle">
                        {{ $monitorError }}
                    </flux:callout>
                @else
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <flux:text size="sm" class="text-zinc-500">
                                Total Uptime
                            </flux:text>
                            <flux:heading size="lg">
                                {{ $voucherMonitor['total-uptime'] ?? '-' }}
                            </flux:heading>
                        </div>

                        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <flux:text size="sm" class="text-zinc-500">
                                Active Sessions
                            </flux:text>
                            <flux:heading size="lg">
                                {{ $voucherMonitor['active-sessions'] ?? 0 }}
                            </flux:heading>
                        </div>

                        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <flux:text size="sm" class="text-zinc-500">
                                Total Download
                            </flux:text>
                            <flux:heading size="lg">
                                {{ $formatBytes($voucherMonitor['total-download'] ?? 0) }}
                            </flux:heading>
                        </div>

                        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <flux:text size="sm" class="text-zinc-500">
                                Total Upload
                            </flux:text>
                            <flux:heading size="lg">
                                {{ $formatBytes($voucherMonitor['total-upload'] ?? 0) }}
                            </flux:heading>
                        </div>
                    </div>
                @endif
            </div>

            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="ghost">
                        Tutup
                    </flux:button>
                </flux:modal.close>
            </div>
        </div>
    @endif
</flux:modal>
