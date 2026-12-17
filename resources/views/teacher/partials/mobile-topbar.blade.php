{{-- Phone top bar: page title, messages, notifications. --}}
@php
    $mobileTitle = match (true) {
        request()->routeIs('teacher.dashboard') => 'Hi, '.\Illuminate\Support\Str::of((string) auth()->user()?->name)
            ->replaceMatches('/^\s*(cikgu|encik|puan|cik|tuan|mr|mrs|ms|miss|dr|ustaz|ustazah)\.?\s+/i', '')->trim()->before(' ')->lower()->title(),
        request()->routeIs('teacher.classes.show') => 'Class',
        request()->routeIs('teacher.classes*') => 'Classes',
        request()->routeIs('teacher.tasks*') => 'Tasks',
        request()->routeIs('teacher.students*') => 'Students',
        request()->routeIs('teacher.timetable') => 'Timetable',
        request()->routeIs('teacher.materials*') => 'Learning materials',
        request()->routeIs('teacher.recordings*') => 'Class recordings',
        request()->routeIs('teacher.monitoring*', 'teacher.progress*') => 'Student monitoring',
        request()->routeIs('teacher.claims*') => 'Class fee claims',
        request()->routeIs('teacher.profile*') => 'My profile',
        default => $fallbackTitle,
    };
@endphp
{{-- "contents": the panel must not sit inside the sticky bar, or the tab bar would cover it --}}
<div class="contents" x-data="{ showNotifications: false, unreadChats: 0 }" @chat-unread.window="unreadChats = $event.detail">
<header class="m-only m-topbar">
    @if(request()->routeIs('teacher.classes.show'))
        <a href="{{ route('teacher.classes') }}" class="m-icon-btn -ml-3" aria-label="Back to classes"><x-mobile-icon name="back" /></a>
    @endif
    <div class="flex-1 min-w-0 py-2">
        <h1 class="font-heading truncate">{{ $mobileTitle }}</h1>
        @if(request()->routeIs('teacher.dashboard'))
            <p>{{ now()->format('l j F') }}</p>
        @endif
    </div>
    <button type="button" class="m-icon-btn" onclick="document.getElementById('chat-fab')?.click()" aria-label="Messages"
            :aria-label="unreadChats > 0 ? 'Messages, ' + unreadChats + ' unread' : 'Messages'">
        <x-mobile-icon name="chat" />
        <span x-show="unreadChats > 0" x-cloak class="m-dot"></span>
    </button>
    <button type="button" class="m-icon-btn" @click="showNotifications = true" aria-label="Notifications">
        <x-mobile-icon name="bell" />
        @if($teacherNotifications->isNotEmpty())
            <span class="m-dot teacher-notification-dot"></span>
        @endif
    </button>
</header>

    <x-mobile-sheet show="showNotifications" close="showNotifications = false" label="Notifications">
        <div class="flex items-center justify-between gap-3">
            <h2 class="m-sheet-title">Notifications</h2>
            <button type="button" class="m-icon-btn" @click="showNotifications = false" aria-label="Close"><x-mobile-icon name="close" /></button>
        </div>
        <div class="teacher-notifications-list divide-y divide-gray-100 -mx-4">
            @include('teacher.partials.notification-list')
        </div>
        @if($teacherNotifications->isNotEmpty())
            <button type="button" class="m-btn" onclick="markAllTeacherNotificationsAsRead()">Mark all as read</button>
        @endif
    </x-mobile-sheet>
</div>
