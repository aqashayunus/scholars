<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Olympian Scholars' }} | Malaysia's Premium Digital Learning Platform</title>
    
    {{-- Favicon --}}
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v={{ time() }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v={{ time() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/logo-icon.png') }}?v={{ time() }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v={{ time() }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ time() }}">

    <style>
        [x-cloak] { display: none !important; }
        select.appearance-none, select[class*="appearance-none"] { background-image: none !important; }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- m-site: phone layout of the public pages (resources/css/mobile-site.css); has-cta: the Register bar below --}}
<body class="m-site @guest has-cta @endguest bg-white text-charcoal overflow-x-hidden antialiased relative">

    @if (request()->routeIs('home'))
        <x-announcement-bar />
    @endif

    {{-- ── NAVBAR ── --}}
    <x-navbar />

    {{-- ── MAIN CONTENT ── --}}
    <main class="overflow-hidden">
        {{ $slot }}
    </main>

    {{-- ── FOOTER ── --}}
    <x-footer />

    @if (request()->routeIs('home'))
        <x-intake-popup />
    @endif

    {{-- ── PHONE: Register bar fixed to the bottom, for visitors ── --}}
    @guest
        <div class="m-only m-cta">
            <a href="{{ route('register') }}">Register for 2027 intake</a>
        </div>
    @endguest

    {{-- ── GLOBAL SUBJECT PREVIEW POPUP MODAL ── --}}
    <x-subject-modal />

    @auth
        <x-floating-chatbox />
    @endauth

    {{-- Chart.js CDN (used on public pages that need it) --}}
    @stack('scripts')
</body>
</html>
