{{-- Phone navigation of the parent portal. --}}
<x-mobile-tabbar
    :tabs="[
        ['Home', 'home', route('parent.dashboard'), request()->routeIs('parent.dashboard')],
        ['Progress', 'chart', route('parent.progress'), request()->routeIs('parent.progress*', 'parent.children.progress', 'parent.children.results')],
        ['Timetable', 'calendar', route('parent.timetable'), request()->routeIs('parent.timetable')],
        ['Fees', 'fee', route('parent.fees'), request()->routeIs('parent.fees*', 'parent.payments*')],
    ]"
    :groups="[
        'My child' => [
            ['Classes', 'classes', route('parent.classes')],
            ['Attendance', 'check', route('parent.attendance')],
            ['Tasks', 'tasks', route('parent.tasks')],
        ],
        'Payments' => [
            ['Payment history', 'fee', route('parent.payments')],
        ],
    ]"
    :profile="route('parent.profile')" profile-text="My profile, password and subscriptions" />
