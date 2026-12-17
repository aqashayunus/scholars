{{-- Phone navigation of the student portal. Hidden while a quiz or test is open,
     so a stray tap does not leave it. --}}
@unless(request()->routeIs('student.quiz.show', 'student.diagnostic.take'))
    <x-mobile-tabbar
        :tabs="[
            ['Home', 'home', route('student.dashboard'), request()->routeIs('student.dashboard')],
            ['Classes', 'classes', route('student.classes'), request()->routeIs('student.classes*')],
            ['Tasks', 'tasks', route('student.tasks'), request()->routeIs('student.tasks*')],
            ['Learning', 'book', route('student.learning'), request()->routeIs('student.learning*', 'student.courses')],
        ]"
        :groups="[
            'My studies' => [
                ['Timetable', 'calendar', route('student.timetable')],
                ['Class recordings', 'play', route('student.recordings')],
                ['Progress', 'chart', route('student.progress')],
                ['Achievements', 'star', route('student.achievements')],
            ],
            'Payments' => [
                ['Fees and invoices', 'fee', route('student.fees')],
            ],
        ]"
        :profile="route('student.profile')" profile-text="My profile and settings" />
@endunless
