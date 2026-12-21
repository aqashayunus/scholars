{{-- Phone top bar of the teacher portal: page title, messages, notifications. --}}
@php
    // Pages one step below a tab get a back arrow.
    [$mobileTitle, $mobileBack, $mobileBackLabel] = array_pad(match (true) {
        request()->routeIs('teacher.dashboard') => ['Hi, '.\App\Support\ShortName::teacher(auth()->user()->name), null],
        request()->routeIs('teacher.classes.show') => ['Class', route('teacher.classes'), 'Classes'],
        request()->routeIs('teacher.classes*') => ['Classes', null],
        request()->routeIs('teacher.tasks*') => ['Tasks', null],
        request()->routeIs('teacher.students*') => ['Students', null],
        request()->routeIs('teacher.timetable') => ['Timetable', null],
        request()->routeIs('teacher.materials*') => ['Materials', null],
        request()->routeIs('teacher.recordings*') => ['Recordings', null],
        request()->routeIs('teacher.monitoring*', 'teacher.progress*') => ['Monitoring', null],
        request()->routeIs('teacher.claims*') => ['Fee claims', null],
        request()->routeIs('teacher.profile*') => ['My profile', null],
        default => [$fallbackTitle, null],
    }, 3, 'Back');
@endphp
<x-mobile-topbar large :title="$mobileTitle" :back="$mobileBack" :back-label="$mobileBackLabel"
                 :avatar="request()->routeIs('teacher.dashboard') ? route('teacher.profile') : null"
                 :subtitle="request()->routeIs('teacher.dashboard') ? now()->format('l j F') : null"
                 :unread="$teacherNotifications->isNotEmpty()" mark-all="markAllTeacherNotificationsAsRead()"
                 list-class="notifications-list teacher-notifications-list" dot-class="teacher-notification-dot">
    @include('teacher.partials.notification-list')
</x-mobile-topbar>
