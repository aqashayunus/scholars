{{-- Phone top bar of the parent portal. --}}
@php
    // Pages one step below a tab get a back arrow.
    [$mobileTitle, $mobileBack] = match (true) {
        request()->routeIs('parent.dashboard') => ['Home', null],
        request()->routeIs('parent.progress*', 'parent.children.progress', 'parent.children.results') => ['Progress', null],
        request()->routeIs('parent.timetable') => ['Timetable', null],
        request()->routeIs('parent.classes*', 'parent.children.classes') => ['Classes', null],
        request()->routeIs('parent.attendance*', 'parent.children.attendance') => ['Attendance', null],
        request()->routeIs('parent.tasks*') => ['Tasks', null],
        request()->routeIs('parent.fees.show') => ['Invoice', route('parent.fees')],
        request()->routeIs('parent.fees*') => ['Fees', null],
        request()->routeIs('parent.payments*') => ['Payment history', route('parent.fees')],
        request()->routeIs('parent.profile*') => ['My profile', null],
        default => [$title ?? 'Parent Portal', null],
    };
@endphp
<x-mobile-topbar :title="$mobileTitle" :back="$mobileBack"
                 :subtitle="request()->routeIs('parent.dashboard') ? now()->format('l j F') : null"
                 :unread="$userNotifications->isNotEmpty()" mark-all="markAllNotificationsAsRead()">
    @include('partials.notification-items')
</x-mobile-topbar>
