<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ filled($title ?? null) ? $title.' · ' : '' }}{{ config('app.name', 'Alpha ERP') }}</title>

        {{-- Polices et styles servis par l'application : aucune requête vers un service externe. --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-fond font-sans text-sm text-encre antialiased">
        <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow">
            Aller au contenu
        </a>

        <div class="flex min-h-screen">
            <livewire:layout.navigation />

            <main id="contenu" class="min-w-0 flex-1 px-10 py-8">
                <div class="max-w-screen-2xl">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </body>
</html>
