<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registration Successful | Olympian Scholars</title>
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

        <h1 class="font-heading font-bold text-2xl text-charcoal mb-2">Account Created Successfully!</h1>
        <p class="text-muted text-sm mb-8">Your parent account and your child's account are ready.</p>

        {{-- Parent Info --}}
        <div class="card mb-4 text-left">
            <p class="text-xs font-semibold text-muted uppercase tracking-wide mb-3">Your Parent Account</p>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">Name</span>
                    <span class="font-medium text-charcoal">{{ $data['parent_name'] }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Email</span>
                    <span class="font-medium text-charcoal">{{ $data['parent_email'] }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Relationship</span>
                    <span class="font-medium text-charcoal">{{ $data['relationship'] }}</span>
                </div>
            </div>
        </div>

        {{-- Child Info --}}
        <div class="card mb-6 text-left">
            <p class="text-xs font-semibold text-muted uppercase tracking-wide mb-3">Child Account</p>

            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">Child's Name</span>
                    <span class="font-medium text-charcoal">{{ $data['child_name'] }}</span>
                </div>
                @if(!empty($data['child_level']))
                <div class="flex justify-between">
                    <span class="text-muted">Level</span>
                    <span class="font-medium text-charcoal">{{ $data['child_level'] }}</span>
                </div>
                @endif
                @if(!empty($data['child_school']))
                <div class="flex justify-between">
                    <span class="text-muted">School</span>
                    <span class="font-medium text-charcoal">{{ $data['child_school'] }}</span>
                </div>
                @endif
                @if(!empty($data['masked_ic']))
                <div class="flex justify-between">
                    <span class="text-muted">Child IC</span>
                    <span class="font-mono text-charcoal">{{ $data['masked_ic'] }}</span>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-muted">Account Type</span>
                    <span class="font-medium text-charcoal">{{ $data['is_new_child'] ? 'New Account Created' : 'Linked to Existing Account' }}</span>
                </div>
            </div>
        </div>

        @if(!empty($data['child_password']))
        <div class="card mb-6 text-left border border-primary-200/80 bg-primary-50/30">
            <p class="text-xs font-semibold text-primary uppercase tracking-wide mb-2">Child's Login Details — Save This Now</p>
            <p class="text-xs text-muted mb-3">This password is shown only once. Your child will be asked to set their own password on first login.</p>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">Login Email</span>
                    <span class="font-mono text-charcoal">{{ $data['child_email'] }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Temporary Password</span>
                    <span class="font-mono font-bold text-charcoal">{{ $data['child_password'] }}</span>
                </div>
            </div>
        </div>
        @endif

        @if(!empty($data['link_pending']))
        <div class="card mb-6 text-left border border-amber-200/80 bg-amber-50/40">
            <p class="text-xs text-amber-800 font-medium">
                This student already has a guardian on file. We've sent them a request to approve your access —
                you'll be able to view {{ $data['child_name'] }}'s information once they approve it.
            </p>
        </div>
        @endif

        {{-- No invoice, price or pay button here (2026-12-01): fees are handled later in the portal. --}}
        @include('auth.partials.registration-next-steps', ['forParent' => true])

        <a href="{{ route('parent.dashboard') }}"
           class="block w-full py-3 px-4 rounded-xl bg-primary hover:bg-primary-900 text-white text-sm font-semibold text-center shadow-sm transition-colors">
            Go to Parent Dashboard
        </a>
        <p class="text-xs text-muted mt-4">Need help? Email <a href="mailto:{{ config('company.email') }}" class="text-primary font-semibold">{{ config('company.email') }}</a> or call {{ config('company.phone') }}.</p>
    </div>
</body>
</html>
