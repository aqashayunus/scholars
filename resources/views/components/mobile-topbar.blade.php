{{-- Phone top bar of a portal: page title, messages, notifications.
     The slot is the notification list; unread: any unread; mark-all: JS that clears them;
     list-class: the class that JS looks for;
     large: big title under the bar that shrinks into it on scroll (student portal);
     avatar: url of the profile page, shown as a round picture at the top left (large only). --}}
@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => 'Back', 'unread' => false, 'markAll' => null, 'listClass' => 'notifications-list', 'dotClass' => 'notification-dot', 'large' => false, 'avatar' => null])
{{-- "contents": the panel must not sit inside the sticky bar, or the tab bar would cover it --}}
<div class="contents" x-data="{ showNotifications: false, unreadChats: 0 }" @chat-unread.window="unreadChats = $event.detail">
<header class="m-only m-topbar" @if($large) x-data="{ scrolled: false }" x-init="scrolled = window.scrollY > 44" @scroll.window.passive="scrolled = window.scrollY > 44" :class="{ 'is-scrolled': scrolled }" @endif>
    @if($back && $large)
        <a href="{{ $back }}" class="m-back"><x-mobile-icon name="back" /> {{ $backLabel }}</a>
    @elseif($avatar)
        <a href="{{ $avatar }}" class="m-me" aria-label="My profile">
            @if(auth()->user()->avatar)
                <img src="{{ asset('storage/'.auth()->user()->avatar) }}" alt="">
            @else
                {{ strtoupper(substr(trim((string) auth()->user()->name), 0, 1)) }}
            @endif
        </a>
    @elseif($back)
        <a href="{{ $back }}" class="m-icon-btn -ml-3" aria-label="{{ $backLabel }}"><x-mobile-icon name="back" /></a>
    @endif
    @if($large)
        <p class="m-bar-title" aria-hidden="true">{{ $title }}</p>
        <div class="flex-1"></div>
    @else
    <div class="flex-1 min-w-0 py-2">
        <h1 class="font-heading truncate">{{ $title }}</h1>
        @if($subtitle)
            <p>{{ $subtitle }}</p>
        @endif
    </div>
    @endif
    <button type="button" class="m-icon-btn" onclick="document.getElementById('chat-fab')?.click()" aria-label="Messages"
            :aria-label="unreadChats > 0 ? 'Messages, ' + unreadChats + ' unread' : 'Messages'">
        <x-mobile-icon name="chat" />
        @if($large)
            <span x-show="unreadChats > 0" x-cloak class="m-badge" x-text="unreadChats > 99 ? '99+' : unreadChats"></span>
        @else
        <span x-show="unreadChats > 0" x-cloak class="m-dot"></span>
        @endif
    </button>
    <button type="button" class="m-icon-btn" @click="showNotifications = true" aria-label="Notifications">
        <x-mobile-icon name="bell" />
        @if($unread)
            <span class="m-dot {{ $dotClass }}"></span>
        @endif
    </button>
</header>
@if($large)
    <div class="m-only m-large">
        @if($subtitle)
            <p>{{ $subtitle }}</p>
        @endif
        <h1>{{ $title }}</h1>
    </div>
@endif

    <x-mobile-sheet show="showNotifications" close="showNotifications = false" label="Notifications">
        <div class="flex items-center justify-between gap-3">
            <h2 class="m-sheet-title">Notifications</h2>
            <button type="button" class="m-icon-btn" @click="showNotifications = false" aria-label="Close"><x-mobile-icon name="close" /></button>
        </div>
        <div class="{{ $listClass }} divide-y divide-gray-100 -mx-4">
            {{ $slot }}
        </div>
        @if($unread && $markAll)
            <button type="button" class="m-btn" onclick="{{ $markAll }}" @click="$el.remove()">Mark all as read</button>
        @endif
    </x-mobile-sheet>
</div>
