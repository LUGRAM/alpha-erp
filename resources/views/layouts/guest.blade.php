<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Alpha ERP') }}</title>

        {{-- Polices et styles servis par l'application : aucune requête vers un service externe. --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-fond font-sans text-sm text-encre antialiased">
        <div class="flex min-h-screen flex-col items-center px-4 pt-6 sm:justify-center sm:pt-0">
            <a href="/" wire:navigate class="text-xl font-semibold">Alpha ERP</a>

            <div class="mt-6 w-full rounded-xl border border-bordure bg-white px-6 py-5 sm:max-w-md">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
