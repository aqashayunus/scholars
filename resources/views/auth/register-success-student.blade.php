<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Welcome to Olympian Scholars!</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="m-form bg-surface min-h-screen flex items-center justify-center py-12 px-4">
    <div class="w-full max-w-md text-center">
        {{-- Celebration --}}
        <div class="w-16 h-16 bg-primary rounded-2xl flex items-center justify-center mx-auto mb-6 shadow-md">
            <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>

        <h1 class="font-heading font-bold text-2xl text-charcoal mb-2">Welcome to Olympian Scholars!</h1>
        <p class="text-muted text-sm mb-8">Your student account has been created successfully.</p>

        {{-- Account Info Card --}}
        <div class="card mb-6 text-left">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-primary-50 rounded-xl flex items-center justify-center">
                    <svg class="w-5 h-5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted uppercase tracking-wide">Your Account</p>
                    <p class="font-heading font-bold text-lg text-charcoal">{{ $student->user->name }}</p>
                </div>
            </div>

            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">Email</span>
                    <span class="font-medium text-charcoal">{{ $student->user->email }}</span>
                </div>
                @if($maskedIc)
                <div class="flex justify-between">
                    <span class="text-muted">IC Number</span>
                    <span class="font-mono text-charcoal">{{ $maskedIc }}</span>
                </div>
                @endif
                @if($student->level)
                <div class="flex justify-between">
                    <span class="text-muted">Level</span>
                    <span class="font-medium text-charcoal">{{ $student->level }}</span>
                </div>
                @endif
                @if($student->school_name)
                <div class="flex justify-between">
                    <span class="text-muted">School</span>
                    <span class="font-medium text-charcoal">{{ $student->school_name }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- No invoice, price or pay button here (2026-12-01): fees are handled later in the portal. --}}
        @include('auth.partials.registration-next-steps', ['forParent' => false])

        <a href="{{ route('student.dashboard') }}"
           class="block w-full py-3 px-4 rounded-xl bg-primary hover:bg-primary-900 text-white text-sm font-semibold text-center shadow-sm transition-colors">
            Go to My Dashboard
        </a>
        <p class="text-xs text-muted mt-4">Need help? Email <a href="mailto:{{ config('company.email') }}" class="text-primary font-semibold">{{ config('company.email') }}</a> or call {{ config('company.phone') }}.</p>
    </div>
</body>
</html>
