{{-- Phone top bar of the student portal. --}}
@php
    // "MUHAMMAD HARIZ" is called Hariz, not Muhammad.
    $firstName = \Illuminate\Support\Str::of((string) auth()->user()->name)->trim()
        ->replaceMatches('/^(muhammad|mohammad|mohamad|mohamed|mohd|muhd|md|nur|nurul|siti)\.?\s+(?!(bin|binti|bt|a\/l|a\/p)\b)/i', '')
        ->before(' ')->lower()->title();
    // Pages one step below a tab get a back arrow.
    [$mobileTitle, $mobileBack] = match (true) {
        request()->routeIs('student.dashboard') => ['Hi, '.$firstName, null],
        request()->routeIs('student.classes*') => ['Classes', null],
        request()->routeIs('student.tasks*') => ['Tasks', null],
        request()->routeIs('student.learning*', 'student.courses') => ['Learning', null],
        request()->routeIs('student.timetable') => ['Timetable', null],
        request()->routeIs('student.progress*') => ['Progress', null],
        request()->routeIs('student.achievements*') => ['Achievements', null],
        request()->routeIs('student.recordings.show') => ['Recording', route('student.recordings')],
        request()->routeIs('student.recordings*') => ['Class recordings', null],
        request()->routeIs('student.fees.show') => ['Invoice', route('student.fees')],
        request()->routeIs('student.fees*') => ['Fees', null],
        request()->routeIs('student.profile*', 'student.settings*') => ['My profile', null],
        request()->routeIs('student.quiz*') => ['Quiz', route('student.learning', ['tab' => 'practice'])],
        request()->routeIs('student.diagnostic*') => ['Diagnostic test', route('student.tasks')],
        default => [$title ?? 'Student Portal', null],
    };
@endphp
<x-mobile-topbar :title="$mobileTitle" :back="$mobileBack"
                 :subtitle="request()->routeIs('student.dashboard') ? now()->format('l j F') : null"
                 :unread="$userNotifications->isNotEmpty()" mark-all="markAllNotificationsAsRead()">
    @include('partials.notification-items')
</x-mobile-topbar>
