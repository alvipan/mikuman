<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>{{ $title ?? 'Mikuman - Manajemen MikroTik' }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
    </head>

    <body class="min-h-screen bg-white text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-200">

        @php
            $activeServer = app()->bound('activeServer') ? app('activeServer') : null;

            $inServerArea = request()->routeIs('router.*') && $activeServer;
        @endphp

        <flux:sidebar stashable sticky class="bg-zinc-50 dark:bg-zinc-900">

            <flux:sidebar.header class="ms-2">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <flux:icon.server class="size-6 text-indigo-600 dark:text-indigo-400" />
                    <span class="text-lg font-bold tracking-tight text-zinc-900 dark:text-white">
                        Mikuman
                    </span>
                </a>

                <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />
            </flux:sidebar.header>

            <flux:navlist>

                @if ($inServerArea)
                    <flux:navlist.group heading="Server Aktif">
                        <flux:navlist.item href="{{ route('router.dashboard') }}"
                            :current="request()->routeIs('router.dashboard')" wire:navigate>
                            <div class="flex items-center gap-3 py-3">
                                <span class="icon-[tabler--layout-dashboard] size-5"></span>
                                Dashboard
                            </div>
                        </flux:navlist.item>

                        <flux:navlist.item href="{{ route('router.nas.index') }}"
                            :current="request()->routeIs('router.nas*')" wire:navigate>
                            <div class="flex items-center gap-3 py-3">
                                <span class="icon-[tabler--router] size-5"></span>
                                NAS
                            </div>
                        </flux:navlist.item>

                        <flux:navlist.item href="{{ route('router.hotspot') }}"
                            :current="request()->routeIs('router.hotspot*')" wire:navigate>
                            <div class="flex items-center gap-3 py-3">
                                <span class="icon-[tabler--wifi] size-5"></span>
                                Hotspot
                            </div>
                        </flux:navlist.item>

                        <flux:navlist.item href="{{ route('router.pppoe') }}"
                            :current="request()->routeIs('router.pppoe*')" wire:navigate>
                            <div class="flex items-center gap-3 py-3">
                                <span class="icon-[tabler--network] size-5"></span>
                                PPPoE
                            </div>
                        </flux:navlist.item>

                        <flux:navlist.item href="{{ route('router.resellers.index') }}"
                            :current="request()->routeIs('router.resellers*')" wire:navigate>
                            <div class="flex items-center gap-3 py-3">
                                <span class="icon-[tabler--users] size-5"></span>
                                Resellers
                            </div>
                        </flux:navlist.item>

                        <flux:navlist.item href="#" :current="request()->routeIs('router.reports*')">
                            <div class="flex items-center gap-3 py-3">
                                <span class="icon-[tabler--chart-bar] size-5"></span>
                                Report
                            </div>
                        </flux:navlist.item>
                    </flux:navlist.group>

                    <flux:navlist.item href="{{ route('routers.index') }}" wire:navigate>
                        <div class="flex items-center gap-3 py-3">
                            <span class="icon-[tabler--arrow-left] size-5"></span>
                            Ganti Server
                        </div>
                    </flux:navlist.item>
                @else
                    <flux:navlist.item icon="home" href="{{ route('dashboard') }}"
                        :current="request()->routeIs('dashboard')" wire:navigate>
                        Dashboard
                    </flux:navlist.item>

                    <flux:navlist.item icon="server-stack" href="{{ route('routers.index') }}"
                        :current="request()->routeIs('routers.*')" wire:navigate>
                        Manajemen Router
                    </flux:navlist.item>
                @endif

            </flux:navlist>

            <flux:spacer />

            @if ($inServerArea)
                <div class="mx-3 mb-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                    <flux:text size="xs" class="text-zinc-500">Server Aktif</flux:text>
                    <flux:heading size="sm">{{ $activeServer->name }}</flux:heading>
                    <flux:text size="xs" class="font-mono">
                        {{ $activeServer->address }}:{{ $activeServer->port }}
                    </flux:text>
                </div>
            @endif

        </flux:sidebar>

        <flux:header class="!block bg-zinc-50 dark:bg-zinc-900">
            <flux:navbar class="gap-2 lg:ps-4">
                <flux:sidebar.toggle icon="bars-2" inset="left" class="lg:hidden" />

                @if ($inServerArea)
                    <div>
                        <flux:heading>{{ $activeServer->name }}</flux:heading>
                        <flux:text class="font-mono text-xs">
                            {{ $activeServer->protocol }}://{{ $activeServer->address }}:{{ $activeServer->port }}
                        </flux:text>
                    </div>
                @endif

                <flux:spacer />

                <flux:dropdown position="bottom" align="end">
                    <flux:profile initials="{{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 2)) }}" />

                    <flux:menu>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle">
                                Keluar
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </flux:navbar>
        </flux:header>

        <flux:main inset>
            {{ $slot }}
        </flux:main>

        <x-ui.toast />

        @livewireScripts
        @fluxScripts

    </body>

</html>
