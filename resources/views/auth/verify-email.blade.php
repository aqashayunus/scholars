<x-guest-layout>
    <div class="text-center">
        <div class="w-14 h-14 bg-primary-50 text-primary rounded-2xl flex items-center justify-center mx-auto mb-4">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
        </div>
        <h1 class="font-heading font-bold text-xl text-charcoal">Verify your email address</h1>
        <p class="text-sm text-muted mt-2 leading-relaxed">
            We sent a verification link to
            <span class="font-semibold text-charcoal">{{ auth()->user()->email }}</span>.
            Click the link in that email to open your portal.
        </p>
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mt-5 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800 text-center">
            A new verification link has been sent. Please check your inbox.
        </div>
    @endif

    <div class="mt-5 p-3 rounded-xl bg-gray-50 border border-gray-100 text-xs text-muted leading-relaxed">
        Can't find it? Check your Spam or Promotions folder, or send a new link below. If this email address is wrong, contact us at
        <a href="mailto:{{ config('company.email') }}" class="text-primary font-semibold">{{ config('company.email') }}</a>
        or {{ config('company.phone') }} and we will correct it.
    </div>

    <div class="mt-6 flex items-center justify-between gap-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-primary-button>Resend Verification Email</x-primary-button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="text-sm text-gray-600 hover:text-gray-900 underline">Log Out</button>
        </form>
    </div>
</x-guest-layout>
