@props([
    'tabs' => [],
    'active' => '',
])

<div>
    <div class="flex gap-1 overflow-x-auto border-b border-zinc-200 dark:border-zinc-700">
        @foreach ($tabs as $key => $tab)
            <button type="button" wire:click="setTab('{{ $key }}')" @class([
                'inline-flex shrink-0 items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition',
                'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' =>
                    $active === $key,
                'border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200' =>
                    $active !== $key,
            ])>
                @if (!empty($tab['icon']))
                    <flux:icon :name="$tab['icon']" class="size-4" />
                @endif

                {{ $tab['label'] }}
            </button>
        @endforeach
    </div>
</div>
