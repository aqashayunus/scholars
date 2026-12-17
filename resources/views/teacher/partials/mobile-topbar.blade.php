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
<x-mobile-topbar :title="$mobileTitle"
                 :subtitle="request()->routeIs('teacher.dashboard') ? now()->format('l j F') : null"
                 :back="request()->routeIs('teacher.classes.show') ? route('teacher.classes') : null" back-label="Back to classes"
                 :unread="$teacherNotifications->isNotEmpty()" mark-all="markAllTeacherNotificationsAsRead()"
                 list-class="teacher-notifications-list" dot-class="teacher-notification-dot">
    @include('teacher.partials.notification-list')
</x-mobile-topbar>
