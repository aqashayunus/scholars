{{-- Phone top bar of the parent portal. --}}
@php
    // Pages one step below a tab get a back arrow.
    [$mobileTitle, $mobileBack, $mobileBackLabel] = array_pad(match (true) {
        request()->routeIs('parent.dashboard') => ['Hi, '.\App\Support\ShortName::own(auth()->user()->name), null],
        request()->routeIs('parent.progress*', 'parent.children.progress', 'parent.children.results') => ['Progress', null],
        request()->routeIs('parent.timetable') => ['Timetable', null],
        request()->routeIs('parent.classes*', 'parent.children.classes') => ['Classes', null],
        request()->routeIs('parent.attendance*', 'parent.children.attendance') => ['Attendance', null],
        request()->routeIs('parent.tasks*') => ['Tasks', null],
        request()->routeIs('parent.fees.show') => ['Invoice', route('parent.fees'), 'Fees'],
        request()->routeIs('parent.fees*') => ['Fees', null],
        request()->routeIs('parent.payments*') => ['Payment history', route('parent.fees'), 'Fees'],
        request()->routeIs('parent.profile*') => ['My profile', null],
        default => [$title ?? 'Parent Portal', null],
    }, 3, 'Back');
@endphp
<x-mobile-topbar large :title="$mobileTitle" :back="$mobileBack" :back-label="$mobileBackLabel"
                 :avatar="request()->routeIs('parent.dashboard') ? route('parent.profile') : null"
                 :subtitle="request()->routeIs('parent.dashboard') ? now()->format('l j F') : null"
                 :unread="$userNotifications->isNotEmpty()" mark-all="markAllNotificationsAsRead()">
    @include('partials.notification-items')
</x-mobile-topbar>
