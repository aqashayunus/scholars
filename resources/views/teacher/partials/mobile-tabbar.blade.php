{{-- Phone navigation of the teacher portal. --}}
<x-mobile-tabbar
    :tabs="[
        ['Home', 'home', route('teacher.dashboard'), request()->routeIs('teacher.dashboard')],
        ['Classes', 'classes', route('teacher.classes'), request()->routeIs('teacher.classes*')],
        ['Tasks', 'tasks', route('teacher.tasks'), request()->routeIs('teacher.tasks*')],
        ['Students', 'students', route('teacher.students'), request()->routeIs('teacher.students*')],
    ]"
    :groups="[
        'Teaching' => [
            ['Timetable', 'calendar', route('teacher.timetable')],
            ['Learning materials', 'book', route('teacher.materials')],
            ['Class recordings', 'play', route('teacher.recordings')],
            ['Student monitoring', 'chart', route('teacher.monitoring')],
        ],
        'Payments' => [
            ['Class fee claims', 'fee', route('teacher.claims')],
        ],
    ]"
    :profile="route('teacher.profile')" profile-text="My profile and documents" />
