<!DOCTYPE html>
<html lang="id">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login - Mikuman</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
        @fluxAppearance
    </head>

    <body class="flex min-h-screen items-center justify-center bg-zinc-50 dark:bg-zinc-900">
        {{ $slot }}

        @livewireScripts
        @fluxScripts
    </body>

</html>
