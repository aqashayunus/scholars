{{-- Phone navigation of the admin portal (below 768px; resources/css/mobile-portal.css, mobile-app.css).
     The dashboard is one page with sections ("tabs") switched by switchTab(), which
     announces the open section with the "admin-tab" event; the top bar title and the
     active tab follow it. Counts come from the layout, the same ones as the sidebar. --}}
@php
    // section => [label, icon, red count]
    $adminSections = [
        'overview' => ['Home', 'home', 0],
        'users' => ['People', 'students', 0],
        'courses' => ['Classes', 'classes', $curriculumAlertTotal],
        'financials' => ['Finance', 'fee', $pendingVerificationsCount],
        'timetable' => ['Master timetable', 'calendar', 0],
        'attendance' => ['Attendance', 'check', $pendingAttendanceCorrectionsCount],
        'class-requests' => ['Class requests', 'calendar', $pendingClassRequestsNavCount],
        'teachers' => ['Teachers', 'students', $pendingTeachersCount],
        'student' => ['Students', 'user', 0],
        'students' => ['Engagement', 'chart', 0],
        'parent-accounts' => ['Parent accounts', 'students', 0],
        'teacher-claims' => ['Teacher claims', 'fee', 0],
        'reports' => ['Full reports', 'chart', 0],
        'logs' => ['Recent logs', 'clock', 0],
        'records' => ['Company records', 'book', 0],
        'content' => ['Content and media', 'play', 0],
        'emailsettings' => ['Email settings', 'mail', $failedEmailsCount],
    ];
    $moreGroups = [
        'Teaching' => ['timetable', 'attendance', 'class-requests'],
        'People' => ['teachers', 'student', 'students', 'parent-accounts'],
        'Finance' => ['teacher-claims'],
        'Insights' => ['reports', 'logs', 'records'],
        'System' => ['content', 'emailsettings'],
    ];
    $onDashboard = request()->routeIs('admin.dashboard');
    $pageTitle = match (true) {
        $onDashboard => 'Home',
        request()->routeIs('admin.settings') => 'Settings',
        request()->routeIs('*email-settings*') => 'Email settings',
        default => trim(strip_tags((string) ($title ?? 'Admin'))),
    };
    $titles = collect($adminSections)->map(fn ($s) => $s[0]);
    $moreBadge = collect($moreGroups)->flatten()->sum(fn ($key) => $adminSections[$key][2]);
@endphp

<div class="contents"
     x-data="{ tab: {{ $onDashboard ? "'overview'" : "''" }}, more: false, unreadChats: 0, titles: @js($titles) }"
     x-init="$nextTick(() => { const open = document.querySelector('.admin-tab-content:not(.hidden)'); if (open) tab = open.id.replace('tab-', ''); })"
     @admin-tab.window="tab = $event.detail" @chat-unread.window="unreadChats = $event.detail">

    <header class="m-only m-topbar" x-data="{ scrolled: false }" x-init="scrolled = window.scrollY > 44" @scroll.window.passive="scrolled = window.scrollY > 44" :class="{ 'is-scrolled': scrolled }">
        @if($onDashboard)
            <a href="{{ route('admin.settings') }}" class="m-me" x-show="tab === 'overview'" aria-label="Settings">{{ strtoupper(substr(trim((string) auth()->user()->name), 0, 1)) }}</a>
        @else
            <a href="{{ route('admin.dashboard') }}" class="m-back" aria-label="Back to the dashboard"><x-mobile-icon name="back" /> Home</a>
        @endif
        <p class="m-bar-title" aria-hidden="true" @if($onDashboard) x-text="titles[tab] ?? 'Admin'" @endif>{{ $pageTitle }}</p>
        <div class="flex-1"></div>
        @if($onDashboard)
            <button type="button" class="m-icon-btn" x-show="tab === 'users'" x-cloak onclick="openCreateUserModal()" aria-label="Add user">
                <x-mobile-icon name="plus" />
            </button>
        @endif
        <button type="button" class="m-icon-btn" onclick="document.getElementById('chat-fab')?.click()" aria-label="Messages"
                :aria-label="unreadChats > 0 ? 'Messages, ' + unreadChats + ' unread' : 'Messages'">
            <x-mobile-icon name="chat" />
            <span x-show="unreadChats > 0" x-cloak class="m-badge" x-text="unreadChats > 99 ? '99+' : unreadChats"></span>
        </button>
    </header>
    <div class="m-only m-large">
        @if($onDashboard)
            <p x-show="tab === 'overview'">{{ now()->format('l j F') }}</p>
        @endif
        <h1 @if($onDashboard) x-text="titles[tab] ?? 'Admin'" @endif>{{ $pageTitle }}</h1>
    </div>

    @if($onDashboard)
        {{-- Home starts with what is waiting for the admin; the figures are in admin/dashboard --}}
        @php
            $toDo = collect([
                ['financials', 'fee', $pendingVerificationsCount, 'Payments to verify'],
                ['courses', 'classes', $classesWithoutTeacherCount, 'Classes without a teacher'],
                ['teachers', 'students', $pendingTeachersCount, 'Teacher applications'],
                ['class-requests', 'calendar', $pendingClassRequestsNavCount, 'Class change requests'],
                ['attendance', 'check', $pendingAttendanceCorrectionsCount, 'Attendance appeals'],
                ['courses', 'tasks', $pendingTasksToGrade, 'Tasks waiting to be marked'],
                ['courses', 'book', $missingSubjectDiagCount, 'Subjects without a diagnostic test'],
                ['emailsettings', 'mail', $failedEmailsCount, 'Emails that failed this week'],
            ])->filter(fn ($item) => $item[2] > 0);
        @endphp
        <section class="m-only m-todo" x-show="tab === 'overview'" aria-label="To do">
            <h2 class="m-sheet-title">To do</h2>
            <div class="m-list">
                @forelse($toDo as [$key, $icon, $count, $label])
                    <a href="#{{ $key }}" class="m-row" onclick="switchTab('tab-{{ $key }}'); window.scrollTo(0, 0)">
                        <span class="m-avatar m-avatar--square"><x-mobile-icon :name="$icon" /></span>
                        <span class="m-row-body m-row-title">{{ $label }}</span>
                        <b class="m-count">{{ $count }}</b>
                        <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
                    </a>
                @empty
                    <p class="m-row m-row-sub">Nothing is waiting for you.</p>
                @endforelse
            </div>
        </section>
    @endif

    <nav class="m-only m-tabbar" aria-label="Main menu">
        @foreach(['overview', 'users', 'courses', 'financials'] as $key)
            @php [$label, $icon, $badge] = $adminSections[$key]; @endphp
            <a href="{{ route('admin.dashboard') }}#{{ $key }}" class="m-tab"
               :class="tab === '{{ $key }}' && 'is-active'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
               @if($onDashboard) onclick="switchTab('tab-{{ $key }}'); window.scrollTo(0, 0)" @endif>
                <span class="relative"><x-mobile-icon :name="$icon" />@if($badge > 0)<span class="m-dot" aria-hidden="true"></span>@endif</span>
                <span>{{ $label }}</span>
            </a>
        @endforeach
        <button type="button" class="m-tab" :class="(! ['overview', 'users', 'courses', 'financials'].includes(tab)) && 'is-active'"
                @click="more = true" aria-haspopup="dialog" :aria-expanded="more">
            <span class="relative"><x-mobile-icon name="more" />@if($moreBadge > 0)<span class="m-dot" aria-hidden="true"></span>@endif</span>
            <span>More</span>
        </button>
    </nav>

    <x-mobile-sheet show="more" close="more = false" label="More">
        <div class="flex items-center justify-between gap-3">
            <h2 class="m-sheet-title">More</h2>
            <button type="button" class="m-icon-btn" @click="more = false" aria-label="Close"><x-mobile-icon name="close" /></button>
        </div>

        @foreach($moreGroups as $groupTitle => $keys)
            <p class="m-group">{{ $groupTitle }}</p>
            <div class="m-list -mt-2">
                @foreach($keys as $key)
                    @php [$label, $icon, $badge] = $adminSections[$key]; @endphp
                    <a href="{{ route('admin.dashboard') }}#{{ $key }}" class="m-row" @click="more = false"
                       @if($onDashboard) onclick="switchTab('tab-{{ $key }}'); window.scrollTo(0, 0)" @endif>
                        <span class="m-avatar m-avatar--square"><x-mobile-icon :name="$icon" /></span>
                        <span class="m-row-body m-row-title">{{ $label }}</span>
                        @if($badge > 0)
                            <span class="m-pill m-pill--bad">{{ $badge }}</span>
                        @endif
                        <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
                    </a>
                @endforeach
            </div>
        @endforeach

        <p class="m-group">Account</p>
        <div class="m-list -mt-2">
            <a href="{{ route('admin.settings') }}" class="m-row">
                <span class="m-avatar m-avatar--square"><x-mobile-icon name="settings" /></span>
                <span class="m-row-body">
                    <span class="m-row-title">Settings</span>
                    <span class="m-row-sub">{{ auth()->user()->name }}</span>
                </span>
                <x-mobile-icon name="next" class="w-[18px] h-[18px] shrink-0 text-gray-500" />
            </a>
        </div>

        <form method="POST" action="{{ route('logout') }}" onsubmit="try { localStorage.removeItem('adminActiveTab'); localStorage.removeItem('adminActiveSubTab'); } catch(e) {}">
            @csrf
            <button type="submit" class="m-btn m-btn--danger"><x-mobile-icon name="logout" /> Log out</button>
        </form>
    </x-mobile-sheet>
</div>
