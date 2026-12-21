{{-- The phone layout is on for the student and parent portals. --}}
@php $phoneLayout = request()->routeIs('student.*', 'parent.*'); $phonePortal = request()->routeIs('parent.*') ? 'parent' : 'student'; @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1{{ $phoneLayout ? ', viewport-fit=cover' : '' }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} | Olympian Scholars</title>
    
    {{-- Favicon --}}
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v={{ time() }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v={{ time() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/logo-icon.png') }}?v={{ time() }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v={{ time() }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ time() }}">

    <style>
        [x-cloak] { display: none !important; }
        select.appearance-none, select[class*="appearance-none"] { background-image: none !important; }
        @if($phoneLayout && $phonePortal === 'student')
            /* Phones: the next page fades in while the tab bar stays in place */
            @media (max-width: 767.98px) and (prefers-reduced-motion: no-preference) { @@view-transition { navigation: auto; } }
        @endif
    </style>
    @vite($phoneLayout && $phonePortal === 'student'
        ? ['resources/css/app.css', 'resources/css/mobile-student.css', 'resources/js/app.js']
        : ['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
</head>
<body class="{{ $phoneLayout ? 'm-portal' : '' }} {{ $phoneLayout && $phonePortal === 'student' ? 'm-student' : '' }} bg-surface text-charcoal" x-data="{ sidebarOpen: window.innerWidth >= 1024, mobileMenuOpen: false }">

<div class="flex min-h-screen relative overflow-x-hidden">

    {{-- ── MOBILE BACKDROP OVERLAY ── --}}
    <div x-show="mobileMenuOpen"
         x-cloak
         @click="mobileMenuOpen = false"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 {{ $phoneLayout ? 'max-md:hidden' : '' }} lg:hidden">
    </div>

    {{-- ── SIDEBAR ── --}}
    <aside :class="{
               '-translate-x-full lg:translate-x-0': !mobileMenuOpen,
               'translate-x-0 w-64': mobileMenuOpen,
               'lg:w-64': sidebarOpen,
               'lg:w-20': !sidebarOpen
           }"
           class="{{ $phoneLayout ? 'max-md:hidden' : '' }} fixed inset-y-0 left-0 z-50 lg:z-30 flex flex-col bg-white border-r border-gray-100 shadow-card transition-all duration-300 ease-in-out overflow-x-hidden no-scrollbar">
        {{-- Logo --}}
        <div class="relative flex items-center justify-center px-4 py-4 border-b border-gray-100 min-h-[73px]">
            <a href="{{ route('home') }}" class="flex items-center justify-center w-full group">
                <img x-show="sidebarOpen || mobileMenuOpen" src="{{ asset('images/logo-horizontal.png') }}" alt="Olympian Scholars" class="h-12 w-auto max-w-[210px] object-contain transition-transform group-hover:scale-105">
                <img x-show="!sidebarOpen && !mobileMenuOpen" src="{{ asset('images/logo-icon.png') }}" alt="Olympian Scholars" class="h-11 w-11 object-contain transition-transform group-hover:scale-105 mx-auto">
            </a>
            {{-- Mobile close button --}}
            <button @click="mobileMenuOpen = false" class="lg:hidden absolute right-3 top-1/2 -translate-y-1/2 p-1.5 text-muted hover:text-charcoal rounded-lg focus:outline-none">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Nav items --}}
        <nav class="flex-1 overflow-y-auto overflow-x-hidden no-scrollbar py-4 px-3 space-y-1" @click="if (window.innerWidth < 1024) mobileMenuOpen = false">
            {{ $sidebar }}
        </nav>

        {{-- Collapse toggle (Desktop only) --}}
        <div class="hidden lg:block px-3 py-4 border-t border-gray-100">
            <button @click="sidebarOpen = !sidebarOpen"
                    class="w-full flex items-center justify-center p-2 rounded-xl text-muted hover:bg-surface hover:text-primary transition-colors duration-150"
                    :title="sidebarOpen ? 'Collapse sidebar' : 'Expand sidebar'">
                <svg x-show="sidebarOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/>
                </svg>
                <svg x-show="!sidebarOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7"/>
                </svg>
            </button>
        </div>
    </aside>

    {{-- ── MAIN CONTENT ── --}}
    <div :class="sidebarOpen ? 'lg:ml-64' : 'lg:ml-20'" class="flex-1 flex flex-col min-w-0 transition-all duration-300 min-h-screen ml-0">
        @php
            $userNotifications = \App\Models\UserNotification::where('user_id', auth()->id())
                ->whereNull('read_at')->latest()->take(5)->get();
        @endphp

        {{-- Phone top bar (the bar below it is for tablets and computers) --}}
        @if($phoneLayout)
            @include($phonePortal.'.partials.mobile-topbar')
        @endif

        {{-- Top bar --}}
        <header class="{{ $phoneLayout ? 'max-md:hidden' : '' }} sticky top-0 z-20 bg-white border-b border-gray-100 shadow-sm">
            <div class="flex items-center justify-between gap-3 px-4 sm:px-6 py-3">
                <div class="flex items-center gap-3 min-w-0">
                    {{-- Mobile menu toggle --}}
                    <button @click="mobileMenuOpen = !mobileMenuOpen"
                            class="lg:hidden p-2 -ml-1 text-charcoal hover:text-primary rounded-xl hover:bg-surface transition-colors focus:outline-none"
                            aria-label="Toggle Menu">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <h1 class="text-base sm:text-lg font-heading font-bold text-charcoal truncate">{{ $title ?? 'Dashboard' }}</h1>
                        <p class="text-xs text-muted hidden sm:block">{{ now()->format('l, d F Y') }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-4">
                    {{-- Notifications --}}
                    {{-- Notifications --}}
                    <div x-data="{ openNotifications: false }" class="relative">
                        <button @click="openNotifications = !openNotifications" class="relative p-2 text-muted hover:text-primary rounded-xl hover:bg-surface transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 00-5-5.917V4a1 1 0 10-2 0v1.083A6 6 0 006 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                            @if($userNotifications->count() > 0)
                                <span class="absolute top-1.5 right-1.5 w-2 h-2 bg-accent rounded-full notification-dot"></span>
                            @endif
                        </button>
                        
                        <div x-show="openNotifications" @click.away="openNotifications = false" x-cloak
                             class="absolute right-0 mt-2 w-80 bg-white rounded-2xl shadow-card-hover border border-gray-100 py-3 z-50">
                            <div class="px-4 pb-2 border-b border-gray-50 flex justify-between items-center">
                                <h4 class="text-sm font-bold text-charcoal">Notifications</h4>
                                <button onclick="markAllNotificationsAsRead()" class="text-xs text-primary hover:underline cursor-pointer">Mark all read</button>
                            </div>
                            
                            {{-- Notification Items --}}
                            <div class="max-h-80 overflow-y-auto no-scrollbar notifications-list">
                                @include('partials.notification-items')
                            </div>
                            
                            <div class="px-4 pt-2 text-center">
                                <a href="#" class="text-xs font-bold text-primary hover:underline">View All Notifications</a>
                            </div>
                        </div>
                    </div>
                    {{-- User --}}
                    <div x-data="{ open: false }" class="relative">
                        <button @click="open = !open" class="flex items-center gap-2 text-sm font-medium text-charcoal hover:text-primary transition-colors">
                            @if(auth()->user()->avatar)
                                <img src="{{ asset('storage/' . auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}" class="w-9 h-9 rounded-full object-cover border border-gray-200">
                            @else
                                <div class="w-9 h-9 bg-primary-100 rounded-full flex items-center justify-center">
                                    <span class="text-primary font-bold text-sm">{{ substr(auth()->user()->name, 0, 1) }}</span>
                                </div>
                            @endif
                            <span class="hidden md:block">{{ auth()->user()->name }}</span>
                            <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>
                        <div x-show="open" @click.away="open = false" x-cloak
                             class="absolute right-0 mt-2 w-52 bg-white rounded-2xl shadow-card-hover border border-gray-100 py-2 z-50">
                            <div class="px-4 py-2 border-b border-gray-50">
                                <p class="text-xs text-muted">Signed in as</p>
                                <p class="text-sm font-semibold text-charcoal truncate">{{ auth()->user()->email }}</p>
                            </div>
                            @if(auth()->user()->isStudent())
                                <a href="{{ route('student.profile') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                                    Profile & Settings
                                </a>
                                <a href="{{ route('student.profile', ['tab' => 'subscription']) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                                    Manage Subscription
                                </a>
                            @elseif(auth()->user()->isParent())
                                <a href="{{ route('parent.profile') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                                    Profile & Settings
                                </a>
                                <a href="{{ route('parent.profile', ['tab' => 'subscription']) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                                    Manage Subscription
                                </a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50 transition-colors">
                                    Sign Out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        {{-- Page content --}}
        <main class="flex-1 p-3.5 sm:p-5 md:p-6 min-w-0">
            {{ $slot }}
        </main>
    </div>
</div>

@if($phoneLayout)
    @include($phonePortal.'.partials.mobile-tabbar')
@endif

@auth
    <x-floating-chatbox />
@endauth

@stack('scripts')
    <script>
        function markAllNotificationsAsRead() {
            fetch('{{ route(auth()->user()?->isParent() ? 'parent.notifications.readAll' : 'student.notifications.readAll') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    document.querySelectorAll('.notification-dot').forEach(dot => dot.remove());
                    
                    document.querySelectorAll('.notifications-list').forEach(list => {
                        list.innerHTML = `
                            <div class="px-4 py-8 text-center text-gray-400 text-xs">
                                No new notifications.
                            </div>
                        `;
                    });
                }
            })
            .catch(err => console.error('Error marking notifications as read:', err));
        }
    </script>
</body>
</html>
