@props([
    'open' => false,
    'title' => 'Setup',
    'subtitle' => null,
    'contextLabel' => null, // 'Router' atau 'NAS'
    'contextName' => null,
    'serverName' => null, // hanya untuk NAS
    'steps' => [],
    'error' => null,
    'completed' => false,
    'eventName' => 'setup-next-step',
    'successTitle' => 'Setup berhasil',
    'successText' => null,
    'loadingText' => 'Memproses...',
    'closeAction' => 'closeSetupModal',
    'retryAction' => 'retrySetupStep',
    'runAction' => 'runSetupStep',
    'keyPrefix' => 'setup-step',
    'icon' => 'server',
])

<flux:modal wire:model="{{ $open }}" class="md:w-[500px]" :closable="false">
    <div class="space-y-6" x-data x-on:{{ $eventName }}.window="$wire.{{ $runAction }}()">

        {{-- Header --}}
        <div>
            <div class="mb-3 flex size-11 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                <flux:icon :name="$icon" class="size-6" />
            </div>

            <flux:heading size="lg">{{ $title }}</flux:heading>

            @if ($subtitle)
                <flux:subheading>{!! $subtitle !!}</flux:subheading>
            @endif
        </div>

        {{-- Context info (NAS + Server) --}}
        @if ($contextLabel && $contextName && $serverName)
            <div class="grid grid-cols-2 gap-3 rounded-xl border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                <div>
                    <div class="text-xs text-zinc-500">{{ $contextLabel }}</div>
                    <div class="truncate font-medium">{{ $contextName }}</div>
                </div>

                <div>
                    <div class="text-xs text-zinc-500">RADIUS Server</div>
                    <div class="truncate font-medium">{{ $serverName }}</div>
                </div>
            </div>
        @endif

        {{-- Progress --}}
        @php
            $completedSteps = collect($steps)->where('status', 'success')->count();
            $totalSteps = count($steps);
            $progress = $totalSteps > 0 ? ($completedSteps / $totalSteps) * 100 : 0;
        @endphp

        <div class="space-y-2">
            <div class="flex items-center justify-between text-sm">
                <span class="text-zinc-500">Progress setup</span>

                <span class="font-medium tabular-nums">
                    {{ $completedSteps }} / {{ $totalSteps }}
                </span>
            </div>

            <div class="h-2 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                <div class="h-full rounded-full bg-green-500 transition-all duration-300"
                    style="width: {{ $progress }}%"></div>
            </div>
        </div>

        {{-- Steps --}}
        <div class="space-y-4">
            @foreach ($steps as $step)
                <div wire:key="{{ $keyPrefix }}-{{ $step['key'] }}" class="flex gap-3">
                    <div class="mt-0.5 shrink-0">
                        @switch($step['status'])
                            @case('success')
                                <flux:icon.check-circle class="size-5 text-green-500" />
                            @break

                            @case('running')
                                <flux:icon.arrow-path class="size-5 animate-spin text-blue-500" />
                            @break

                            @case('failed')
                                <flux:icon.x-circle class="size-5 text-red-500" />
                            @break

                            @default
                                <flux:icon.ellipsis-horizontal-circle class="size-5 text-zinc-300" />
                        @endswitch
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-medium">
                            {{ $step['label'] }}
                        </div>

                        <div @class([
                            'mt-1 break-words text-xs',
                            'text-green-600' => $step['status'] === 'success',
                            'text-blue-600' => $step['status'] === 'running',
                            'text-red-600' => $step['status'] === 'failed',
                            'text-zinc-500' => $step['status'] === 'pending',
                        ])>
                            {{ $step['message'] }}
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Error --}}
        @if ($error)
            <flux:callout variant="danger" icon="exclamation-triangle">
                <flux:callout.heading>Setup gagal</flux:callout.heading>

                <flux:callout.text>{{ $error }}</flux:callout.text>
            </flux:callout>
        @endif

        {{-- Completed --}}
        @if ($completed)
            <flux:callout variant="success" icon="check-circle">
                <flux:callout.heading>{{ $successTitle }}</flux:callout.heading>

                @if ($successText)
                    <flux:callout.text>{{ $successText }}</flux:callout.text>
                @endif
            </flux:callout>
        @endif

        {{-- Footer --}}
        <div class="flex justify-end gap-2">
            @if ($error)
                <flux:button variant="ghost" wire:click="{{ $closeAction }}">
                    Tutup
                </flux:button>

                <flux:button variant="primary" wire:click="{{ $retryAction }}" wire:loading.attr="disabled"
                    wire:target="{{ $retryAction }}">
                    Coba Lagi
                </flux:button>
            @elseif ($completed)
                <flux:button variant="primary" wire:click="{{ $closeAction }}">
                    Selesai
                </flux:button>
            @else
                <flux:button variant="ghost" disabled>
                    <flux:icon.arrow-path class="size-4 animate-spin" />
                    {{ $loadingText }}
                </flux:button>
            @endif
        </div>
    </div>
</flux:modal>
