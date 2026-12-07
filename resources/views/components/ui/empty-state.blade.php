@props([
    'icon' => 'inbox',
    'title' => 'Tidak ada data ditemukan',
    'description' => 'Belum ada data yang tersedia.',
])

<div class="py-8 text-center">
    <flux:icon :name="$icon" class="mx-auto mb-2 size-8 text-zinc-400" />

    <flux:heading size="sm">
        {{ $title }}
    </flux:heading>

    <flux:text class="text-zinc-500">
        {{ $description }}
    </flux:text>
</div>
