<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-50 font-sans text-slate-900 antialiased">
        @auth
            {{-- Sidebar and top bar on every signed-in page; `menu` opens the sidebar as a drawer on narrow screens. --}}
            <div class="min-h-screen lg:grid lg:grid-cols-[240px_minmax(0,1fr)]" x-data="{ menu: false }" @keydown.escape.window="if (menu) { menu = false; $refs.menuButton.focus() }">
                @include('layouts.sidebar')
                <div x-show="menu" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-slate-900/30 lg:hidden" @click="menu = false; $refs.menuButton.focus()" aria-hidden="true"></div>

                <div class="min-w-0">
                    @include('layouts.navigation')

                    @isset($header)
                        <header class="border-b border-slate-200 bg-white">
                            <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                                {{ $header }}
                            </div>
                        </header>
                    @endisset

                    <main>
                        {{ $slot }}
                    </main>
                </div>
            </div>
        @else
            <main>
                {{ $slot }}
            </main>
        @endauth
    </body>
</html>
