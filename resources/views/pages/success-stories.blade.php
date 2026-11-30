<x-app-layout>
    <x-slot name="title">Success Stories</x-slot>
    <section class="bg-gradient-to-br from-primary-950 via-primary-900 to-navy text-white py-20 text-center relative overflow-hidden">
        <div class="absolute -bottom-1 left-0 right-0 overflow-hidden leading-none pointer-events-none z-10">
            <svg viewBox="0 0 1440 48" fill="none" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" class="w-full h-10 block">
                <path d="M0,20 Q720,48 1440,20 L1440,48 L0,48 Z" fill="#ffffff"/>
            </svg>
        </div>
        <div class="relative max-w-3xl mx-auto px-4">
            <h1 class="font-heading font-bold text-4xl md:text-5xl text-white mb-4">Student Success Stories</h1>
            <p class="text-white/80 text-lg">Stories from our students and parents.</p>
        </div>
    </section>
    <section class="py-20 bg-white">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            @if ($testimonials->isNotEmpty())
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                @foreach ($testimonials as $s)
                <div class="card relative overflow-hidden">
                    <div class="absolute top-4 right-5 text-8xl text-primary-50 font-serif leading-none select-none">"</div>
                    <div class="w-16 h-16 bg-gradient-brand rounded-full flex items-center justify-center text-white font-bold text-2xl mx-auto mb-3">{{ mb_substr($s->name, 0, 1) }}</div>
                    <h3 class="font-heading font-bold text-center text-charcoal">{{ $s->name }}</h3>
                    @if ($s->role || $s->subject)
                        <span class="block text-center badge badge-gold mx-auto mt-1 mb-3">{{ collect([$s->role, $s->subject])->filter()->join(' · ') }}</span>
                    @endif
                    <p class="text-muted text-sm text-center leading-relaxed italic">"{{ $s->quote }}"</p>
                </div>
                @endforeach
            </div>
            @else
            <div class="max-w-xl mx-auto text-center py-8">
                <h2 class="font-heading font-bold text-2xl text-charcoal mb-3">Our first stories are on their way</h2>
                <p class="text-muted">Olympian Scholars started in {{ config('company.since') }}. As our students progress, we will share their stories here, with their permission.</p>
            </div>
            @endif
            <div class="text-center mt-12">
                <a href="{{ route('register') }}" class="btn-primary">Start Your Success Story</a>
            </div>
        </div>
    </section>
</x-app-layout>
