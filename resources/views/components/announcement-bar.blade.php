{{-- Promotion bar above the menu. Messages, link and dates: Admin > Content & Media > Announcement Bar. --}}
@if (\App\Services\AnnouncementBar::isVisible())
    @php
        $bar = \App\Services\AnnouncementBar::settings();
        $barMessages = \App\Services\AnnouncementBar::messages();
        $barLink = str_starts_with($bar['button_link'], '/') ? url($bar['button_link']) : $bar['button_link'];
    @endphp
    <style>
        /* All messages share one grid cell, so the bar keeps the height of the longest one. */
        .announce-item { grid-area: 1 / 1; opacity: 0; visibility: hidden; transform: translateY(100%); }
        .announce-item.is-active { opacity: 1; visibility: visible; transform: none; transition: transform .5s ease, opacity .5s ease; }
        .announce-item.is-leaving { transform: translateY(-100%); transition: transform .5s ease, opacity .5s ease, visibility 0s .5s; }
        .announce-item.is-active .announce-icon { animation: announce-wiggle .7s ease .4s; }
        @keyframes announce-wiggle { 20%, 60% { transform: rotate(-14deg); } 40%, 80% { transform: rotate(14deg); } }
        @media (prefers-reduced-motion: reduce) {
            .announce-item, .announce-item.is-active, .announce-item.is-leaving { transition: none; }
            .announce-item.is-active .announce-icon { animation: none; }
        }
    </style>
    <div role="region" aria-label="Announcement" class="bg-accent text-gray-900"
         x-data="{
            current: 0, leaving: null, paused: false, count: {{ count($barMessages) }}, timer: null,
            init() {
                if (this.count < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                this.timer = setInterval(() => { if (! this.paused && ! document.hidden) this.next(); }, 5000);
            },
            destroy() { clearInterval(this.timer); },
            next() {
                this.leaving = this.current;
                this.current = (this.current + 1) % this.count;
                setTimeout(() => { this.leaving = null; }, 550);
            },
         }"
         @mouseenter="paused = true" @mouseleave="paused = false" @focusin="paused = true" @focusout="paused = false">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 flex items-center justify-center gap-x-3 sm:gap-x-4 text-xs sm:text-sm leading-snug">
            <div class="grid items-center overflow-hidden text-center min-w-0">
                @foreach ($barMessages as $i => $item)
                    <p class="announce-item {{ $i === 0 ? 'is-active' : '' }}" :class="{ 'is-active': current === {{ $i }}, 'is-leaving': leaving === {{ $i }} }">
                        @if ($item['icon'] !== '')
                            <span class="announce-icon inline-block" aria-hidden="true">{{ $item['icon'] }}</span>
                        @endif
                        <strong class="font-bold">{{ $item['headline'] }}</strong>
                        {{ $item['text'] }}
                    </p>
                @endforeach
            </div>
            @if ($bar['button_label'] !== '' && $barLink !== '')
                <a href="{{ $barLink }}" class="group shrink-0 whitespace-nowrap rounded-full border border-gray-900 px-3 py-1 text-xs font-semibold hover:bg-gray-900 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900 focus-visible:ring-offset-2 focus-visible:ring-offset-accent transition-colors">{{ $bar['button_label'] }} <span aria-hidden="true" class="inline-block transition-transform group-hover:translate-x-1 motion-reduce:transform-none">→</span></a>
            @endif
        </div>
    </div>
@endif
