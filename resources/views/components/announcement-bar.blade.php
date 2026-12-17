{{-- Promotion bar above the menu. Text, link and dates: Admin > Content & Media > Announcement Bar. --}}
@if (\App\Services\AnnouncementBar::isVisible())
    @php
        $bar = \App\Services\AnnouncementBar::settings();
        $barLink = str_starts_with($bar['button_link'], '/') ? url($bar['button_link']) : $bar['button_link'];
    @endphp
    <div role="region" aria-label="Announcement" class="bg-accent text-gray-900">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 flex flex-col sm:flex-row items-center justify-center gap-x-4 gap-y-2 text-center text-xs sm:text-sm leading-snug">
            <p>
                <span aria-hidden="true">📢</span>
                <strong class="font-bold">{{ $bar['headline'] }}</strong>
                {{ $bar['message'] }}
            </p>
            @if ($bar['button_label'] !== '' && $barLink !== '')
                <a href="{{ $barLink }}" class="shrink-0 whitespace-nowrap rounded-full border border-gray-900 px-3 py-1 text-xs font-semibold hover:bg-gray-900 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900 focus-visible:ring-offset-2 focus-visible:ring-offset-accent transition-colors">{{ $bar['button_label'] }} <span aria-hidden="true">→</span></a>
            @endif
        </div>
    </div>
@endif
