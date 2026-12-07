@props([
    'title' => 'Konfirmasi tindakan',
    'description' => 'Apakah kamu yakin ingin melanjutkan?',
    'confirmText' => 'Ya, lanjutkan',
    'cancelText' => 'Batal',
    'confirmAction',
    'variant' => 'danger',
])

<flux:modal {{ $attributes->class('md:w-96') }}>
    <div class="space-y-4">
        <div>
            <flux:heading size="lg">
                {{ $title }}
            </flux:heading>

            <flux:text class="mt-2">
                {{ $description }}
            </flux:text>
        </div>

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost">
                    {{ $cancelText }}
                </flux:button>
            </flux:modal.close>

            <flux:button :variant="$variant" wire:click="{{ $confirmAction }}" wire:loading.attr="disabled"
                wire:target="{{ $confirmAction }}">
                {{ $confirmText }}
            </flux:button>
        </div>
    </div>
</flux:modal>
