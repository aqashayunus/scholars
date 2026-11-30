<x-app-layout>
    <x-slot name="title">Pricing</x-slot>
    @php
        $p = config('pricing');
        $rm = $p['currency'];
        // one colour per level, matching the pricing sheet
        $tone = [
            'primary' => ['ring' => 'border-amber-200', 'soft' => 'bg-amber-50', 'chip' => 'bg-amber-100 text-amber-800'],
            'lower_secondary' => ['ring' => 'border-sky-200', 'soft' => 'bg-sky-50', 'chip' => 'bg-sky-100 text-sky-800'],
            'upper_secondary' => ['ring' => 'border-violet-200', 'soft' => 'bg-violet-50', 'chip' => 'bg-violet-100 text-violet-800'],
        ];
        $perSubjectTone = ['text-amber-700', 'text-sky-700', 'text-violet-700'];
        $icons = [
            'gift' => 'M20 12v10H4V12M2 7h20v5H2zM12 22V7M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z',
            'tag' => 'M7 7h.01M7 3h5a1.99 1.99 0 011.41.59l7 7a2 2 0 010 2.82l-7 7a2 2 0 01-2.82 0l-7-7A1.99 1.99 0 013 12V7a4 4 0 014-4z',
            'clipboard' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            'calendar' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
        ];
        $promoTone = ['bg-rose-50 text-rose-600', 'bg-amber-50 text-amber-600', 'bg-emerald-50 text-emerald-600', 'bg-sky-50 text-sky-600'];
    @endphp

    <section class="bg-gradient-to-br from-primary-950 via-primary-900 to-navy text-white py-10 md:py-12 text-center relative overflow-hidden">
        <div class="absolute -bottom-1 left-0 right-0 overflow-hidden leading-none pointer-events-none z-10">
            <svg viewBox="0 0 1440 48" fill="none" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" class="w-full h-8 md:h-10 block">
                <path d="M0,20 Q720,48 1440,20 L1440,48 L0,48 Z" fill="#ffffff"/>
            </svg>
        </div>
        <div class="relative max-w-3xl mx-auto px-4">
            <h1 class="font-heading font-bold text-3xl md:text-4xl text-white mb-2">Simple, Transparent Pricing</h1>
            <p class="text-white/80 text-sm md:text-base">Choose a full monthly package, or pay only for the subjects you need.</p>
        </div>
    </section>

    {{-- ── Monthly packages + pay per subject ── --}}
    <section class="py-14 md:py-20 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-10">
                <h2 class="font-heading font-bold text-2xl md:text-3xl text-charcoal">Monthly Packages</h2>
                <p class="text-muted text-sm mt-2">All core subjects for your child's level, with live classes every week.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 items-stretch">
                @foreach ($p['packages'] as $pkg)
                    @php $t = $tone[$pkg['key']] ?? $tone['primary']; @endphp
                    <div class="card border {{ $t['ring'] }} flex flex-col">
                        <div>
                            <span class="inline-block mb-2 text-xs font-bold px-2.5 py-1 rounded-full {{ $t['chip'] }}">{{ count($pkg['subjects']) }} subjects</span>
                            <h3 class="font-heading font-bold text-xl text-charcoal whitespace-nowrap">{{ $pkg['name'] }}</h3>
                            <p class="text-muted text-sm">{{ $pkg['levels'] }}</p>
                        </div>

                        <div class="mt-5">
                            <span class="font-stats font-bold text-4xl text-primary">{{ $rm }}{{ $pkg['standard'] }}</span><span class="text-muted text-sm">/month</span>
                        </div>
                        <div class="mt-3 rounded-xl {{ $t['soft'] }} px-3.5 py-2.5 text-sm">
                            <span class="font-bold text-rose-600">Early Bird {{ $rm }}{{ $pkg['early_bird'] }}</span>
                            <span class="text-gray-600">for your first month</span>
                        </div>

                        <p class="mt-5 mb-2 text-xs font-bold uppercase tracking-wider text-gray-500">Subjects included</p>
                        <ul class="space-y-2 mb-6 flex-1">
                            @foreach ($pkg['subjects'] as $s)
                                <li class="flex items-center gap-2 text-sm text-charcoal">
                                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    {{ $s }}
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('register') }}" class="btn-primary w-full justify-center">Get Started</a>
                    </div>
                @endforeach

                {{-- Pay per subject --}}
                <div class="card border-2 border-emerald-300 flex flex-col relative">
                    <div class="absolute -top-3.5 left-1/2 -translate-x-1/2">
                        <span class="bg-emerald-600 text-white text-xs font-bold px-4 py-1 rounded-full whitespace-nowrap">Flexible</span>
                    </div>
                    <span class="inline-block mb-2 text-xs font-bold px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 self-start">Any subjects</span>
                    <h3 class="font-heading font-bold text-xl text-charcoal whitespace-nowrap">Pay Per Subject</h3>
                    <p class="text-muted text-sm">Only the subjects you need</p>

                    <ul class="mt-5 space-y-3 flex-1">
                        @foreach ($p['per_subject'] as $i => $row)
                            <li class="flex items-center justify-between gap-3 rounded-xl bg-gray-50 border border-gray-100 px-3.5 py-3">
                                <div class="min-w-0">
                                    <p class="font-semibold text-sm text-charcoal">{{ $row['name'] }}</p>
                                    <p class="text-xs text-muted">{{ $row['levels'] }}</p>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="font-stats font-bold text-2xl {{ $perSubjectTone[$i] ?? 'text-primary' }}">{{ $rm }}{{ $row['price'] }}</span>
                                    <p class="text-[11px] text-muted leading-tight">per subject / month</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-xs text-muted mt-4 mb-6">Pick any subjects for your Form / Year. Taking all of them? The monthly package costs less.</p>
                    <a href="{{ route('register') }}" class="btn-secondary w-full justify-center">Choose Subjects</a>
                </div>
            </div>
        </div>
    </section>

    {{-- ── Early bird promotion ── --}}
    <section class="py-14 md:py-16 bg-surface">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-8">
                <h2 class="font-heading font-bold text-2xl md:text-3xl text-charcoal">Early Bird Promotion</h2>
                <p class="text-muted text-sm mt-2">For families who register early.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach ($p['promotions'] as $i => $promo)
                    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex items-start gap-4">
                        <span class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 {{ $promoTone[$i] ?? 'bg-gray-50 text-gray-600' }}">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icons[$promo['icon']] ?? $icons['gift'] }}"/></svg>
                        </span>
                        <div>
                            <h3 class="font-heading font-bold text-base text-charcoal">{{ $promo['title'] }}</h3>
                            <p class="text-sm text-muted mt-0.5">{{ $promo['text'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="text-center text-muted text-sm mt-10">Questions? <a href="{{ route('faq') }}" class="text-primary font-semibold hover:underline">See our FAQ</a>.</p>
        </div>
    </section>
</x-app-layout>
