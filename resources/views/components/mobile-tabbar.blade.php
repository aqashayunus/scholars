{{-- Phone navigation of a portal: four tabs plus "More", which opens the rest of the menu.
     tabs:   [label, icon, url, is active]
     groups: ['Group title' => [[label, icon, url], …]]
     profile: url of the profile page, profile-text: the line under the name --}}
@props(['tabs', 'groups', 'profile', 'profileText' => 'My profile'])
@php $onMorePage = ! collect($tabs)->contains(fn ($tab) => $tab[3]); @endphp
<nav class="m-only m-tabbar" aria-label="Main menu">
    @foreach($tabs as [$label, $icon, $url, $active])
        <a href="{{ $url }}" class="m-tab {{ $active ? 'is-active' : '' }}" @if($active) aria-current="page" @endif>
            <span><x-mobile-icon :name="$icon" /></span>
            <span>{{ $label }}</span>
        </a>
    @endforeach
    <button type="button" class="m-tab {{ $onMorePage ? 'is-active' : '' }}" @click="mobileMenuOpen = true" aria-haspopup="dialog" :aria-expanded="mobileMenuOpen">
        <span><x-mobile-icon name="more" /></span>
        <span>More</span>
    </button>
</nav>

<x-mobile-sheet show="mobileMenuOpen" close="mobileMenuOpen = false" label="More">
    <div class="flex items-center justify-between gap-3">
        <h2 class="m-sheet-title">More</h2>
        <button type="button" class="m-icon-btn" @click="mobileMenuOpen = false" aria-label="Close"><x-mobile-icon name="close" /></button>
    </div>

    <a href="{{ $profile }}" class="m-list m-row">
        <span class="m-avatar"><x-mobile-icon name="user" /></span>
        <span class="m-row-body">
            <span class="m-row-title">{{ auth()->user()->name }}</span>
            <span class="m-row-sub">{{ $profileText }}</span>
        </span>
        <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
    </a>

    @foreach($groups as $groupTitle => $links)
        <p class="m-group">{{ $groupTitle }}</p>
        <div class="m-list -mt-2">
            @foreach($links as [$label, $icon, $url])
                <a href="{{ $url }}" class="m-row">
                    <span class="m-avatar m-avatar--square"><x-mobile-icon :name="$icon" /></span>
                    <span class="m-row-body m-row-title">{{ $label }}</span>
                    <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
                </a>
            @endforeach
        </div>
    @endforeach

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="m-btn m-btn--danger"><x-mobile-icon name="logout" /> Log out</button>
    </form>
</x-mobile-sheet>

@push('scripts')
<script>
    // Phones: the active tab slides fully into view, when you tap it and when the page opens on it.
    const centerChip = chip => {
        const row = chip.parentElement;
        row.scrollLeft += chip.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - chip.offsetWidth) / 2;
    };
    document.addEventListener('click', event => {
        const chip = window.innerWidth < 768 && event.target.closest('.m-chips > button');
        if (chip) centerChip(chip);
    });
    document.addEventListener('alpine:initialized', () => {
        if (window.innerWidth < 768) {
            document.querySelectorAll('.m-chips > :is(.text-blue-600, .bg-blue-600, .bg-indigo-600, .bg-primary)').forEach(centerChip);
        }
    });
</script>
@endpush
