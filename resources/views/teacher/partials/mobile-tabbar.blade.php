{{-- Phone navigation: five tabs; "More" opens the rest of the menu. --}}
@php
    $tabs = [
        ['Home', 'home', route('teacher.dashboard'), request()->routeIs('teacher.dashboard')],
        ['Classes', 'classes', route('teacher.classes'), request()->routeIs('teacher.classes*')],
        ['Tasks', 'tasks', route('teacher.tasks'), request()->routeIs('teacher.tasks*')],
        ['Students', 'students', route('teacher.students'), request()->routeIs('teacher.students*')],
    ];
    $onMorePage = ! collect($tabs)->contains(fn ($tab) => $tab[3]);
    $teachingLinks = [
        ['Timetable', 'calendar', route('teacher.timetable')],
        ['Learning materials', 'book', route('teacher.materials')],
        ['Class recordings', 'play', route('teacher.recordings')],
        ['Student monitoring', 'chart', route('teacher.monitoring')],
    ];
@endphp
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

    <a href="{{ route('teacher.profile') }}" class="m-list m-row">
        <span class="m-avatar"><x-mobile-icon name="user" /></span>
        <span class="m-row-body">
            <span class="m-row-title">{{ auth()->user()->name ?? 'Teacher' }}</span>
            <span class="m-row-sub">My profile and documents</span>
        </span>
        <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
    </a>

    <p class="m-group">Teaching</p>
    <div class="m-list shrink-0 -mt-2">
        @foreach($teachingLinks as [$label, $icon, $url])
            <a href="{{ $url }}" class="m-row">
                <span class="m-avatar m-avatar--square"><x-mobile-icon :name="$icon" /></span>
                <span class="m-row-body m-row-title">{{ $label }}</span>
                <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
            </a>
        @endforeach
    </div>

    <p class="m-group">Payments</p>
    <a href="{{ route('teacher.claims') }}" class="m-list m-row -mt-2">
        <span class="m-avatar m-avatar--square"><x-mobile-icon name="fee" /></span>
        <span class="m-row-body m-row-title">Class fee claims</span>
        <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
    </a>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="m-btn m-btn--danger"><x-mobile-icon name="logout" /> Log out</button>
    </form>
</x-mobile-sheet>

@push('scripts')
<script>
    // Phones: the tab you pick slides fully into view.
    document.addEventListener('click', event => {
        const chip = window.innerWidth < 768 && event.target.closest('.m-chips > button');
        if (chip) chip.parentElement.scrollTo({ left: chip.offsetLeft - (chip.parentElement.clientWidth - chip.offsetWidth) / 2 });
    });
</script>
@endpush
