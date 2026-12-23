<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Admin Portal' }} | {{ \App\Models\Setting::get('platform_name', config('app.name')) }}</title>
    
    {{-- Favicon --}}
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v={{ time() }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v={{ time() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/logo-icon.png') }}?v={{ time() }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v={{ time() }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ time() }}">

    <style>
        [x-cloak] { display: none !important; }
        /* Phones: the next page fades in while the tab bar stays in place */
        @media (max-width: 767.98px) and (prefers-reduced-motion: no-preference) { @@view-transition { navigation: auto; } }
    </style>
    
    {{-- Google Font: Inter --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/css/mobile-app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
        // Sidebar collapsed/expanded, remembered per browser. Runs before the
        // first paint so a collapsed sidebar never flashes open on load.
        try { if (localStorage.getItem('adminNavCollapsed') === '1') document.documentElement.classList.add('nav-collapsed'); } catch (e) {}
        function toggleAdminNav() {
            const collapsed = document.documentElement.classList.toggle('nav-collapsed');
            try { localStorage.setItem('adminNavCollapsed', collapsed ? '1' : '0'); } catch (e) {}
            // Charts size to their box: let them catch up with the new width.
            setTimeout(() => window.dispatchEvent(new Event('resize')), 220);
        }
    </script>
    <style>
        /* ── Inter Typography Everywhere ──────────────── */
        *, html, body, button, input, select, textarea, table, th, td, h1, h2, h3, h4, h5, h6, p, span, a {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
        }

        /* ── Fix Double Dropdown Arrows on Custom Selects (@tailwindcss/forms collision) ── */
        select.appearance-none,
        select[class*="appearance-none"] {
            background-image: none !important;
        }

        /* ── Base & Scrollbars ────────────────────────── */
        .admin-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .admin-scrollbar::-webkit-scrollbar-track { background: #1e293b; border-radius: 9999px; }
        .admin-scrollbar::-webkit-scrollbar-thumb { background: #475569; border-radius: 9999px; }
        .admin-scrollbar::-webkit-scrollbar-thumb:hover { background: #64748b; }
        
        /* ── Header Styling ───────────────────────────── */
        .admin-header {
            background-color: #1e293b !important;
            color: #ffffff !important;
            height: 58px;
            position: sticky;
            top: 0;
            z-index: 50;
            border-bottom: 1px solid #334155;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.15);
        }

        /* ── Sidebar: floating dark panel, same colour as the top bar ──
           Expanded 248px; html.nav-collapsed (toggleAdminNav, remembered in
           localStorage) shrinks it to a 64px icon rail with tooltips.
           Below 1024px it is an off-canvas drawer and never collapsed. */
        :root { --nav-w: 248px; --nav-gap: 12px; }
        html.nav-collapsed { --nav-w: 64px; }

        .admin-sidebar {
            position: fixed;
            top: calc(58px + var(--nav-gap));
            bottom: var(--nav-gap);
            left: var(--nav-gap);
            width: var(--nav-w);
            z-index: 40;
            display: flex;
            flex-direction: column;
            color: #94a3b8;
            /* Same colour and border as the top bar (.admin-header). */
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 20px;
            box-shadow: 0 1px 0 rgba(255, 255, 255, 0.06) inset, 0 18px 40px -16px rgba(15, 23, 42, 0.55);
            overflow: hidden;
            transition: width 0.2s ease, transform 0.25s ease-in-out;
        }

        .nav-head {
            display: flex; align-items: center; justify-content: space-between;
            gap: 0.5rem; padding: 14px 12px 6px 20px; flex-shrink: 0;
        }
        .nav-head-title {
            font-size: 13px; font-weight: 600; color: #f1f5f9; white-space: nowrap;
        }
        .nav-collapse-btn {
            width: 30px; height: 30px; flex-shrink: 0;
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: 9px; color: #94a3b8; transition: background-color .15s, color .15s;
        }
        .nav-collapse-btn:hover { background: rgba(255, 255, 255, 0.08); color: #fff; }
        .nav-collapse-btn svg { width: 18px; height: 18px; }

        .nav-scroll {
            flex: 1; overflow-y: auto; overflow-x: hidden; padding: 0 10px 18px;
            /* soft fade at the bottom edge: hints there is more to scroll */
            -webkit-mask-image: linear-gradient(to bottom, #000 calc(100% - 22px), transparent);
            mask-image: linear-gradient(to bottom, #000 calc(100% - 22px), transparent);
        }
        .nav-foot { flex-shrink: 0; padding: 8px 10px 12px; border-top: 1px solid rgba(255, 255, 255, 0.06); }
        .nav-section {
            margin: 14px 10px 4px; font-size: 11px; font-weight: 500;
            color: #64748b; white-space: nowrap;
        }

        .sidebar-admin-link {
            position: relative;
            display: flex; align-items: center; gap: 10px;
            height: 36px; padding: 0 10px; margin: 1px 0;
            font-size: 13px; font-weight: 500; color: #cbd5e1;
            border-radius: 10px; white-space: nowrap;
            text-decoration: none; cursor: pointer;
            transition: background-color .15s, color .15s;
        }
        .sidebar-admin-link:hover { color: #fff; background: rgba(255, 255, 255, 0.06); }
        .sidebar-admin-link:focus-visible { outline: 2px solid #60a5fa; outline-offset: -2px; }
        .sidebar-admin-link.active {
            color: #fff;
            background: rgba(255, 255, 255, 0.11);
            box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.07) inset;
        }
        .sidebar-admin-link.active .nav-icon { color: #93c5fd; }
        .nav-icon { position: relative; display: inline-flex; flex-shrink: 0; color: #94a3b8; }
        .sidebar-admin-link:hover .nav-icon { color: #e2e8f0; }
        .nav-icon svg { width: 18px; height: 18px; }
        .nav-label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
        .nav-badge {
            min-width: 18px; height: 18px; padding: 0 5px;
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: 9999px; background: #ef4444; color: #fff;
            font-size: 10px; font-weight: 700; line-height: 1;
        }
        .nav-dot {
            display: none; position: absolute; top: -2px; right: -3px;
            width: 8px; height: 8px; border-radius: 9999px;
            background: #ef4444; box-shadow: 0 0 0 2px #1e293b;
        }

        /* Collapsed rail (desktop only) */
        @media (min-width: 1024px) {
            html.nav-collapsed .nav-head { justify-content: center; padding: 14px 0 6px; }
            html.nav-collapsed .nav-head-title,
            html.nav-collapsed .nav-label,
            html.nav-collapsed .nav-badge { display: none; }
            html.nav-collapsed .nav-dot { display: block; }
            html.nav-collapsed .nav-section {
                margin: 10px 14px; height: 1px; font-size: 0; background: rgba(255, 255, 255, 0.08);
            }
            html.nav-collapsed .sidebar-admin-link { justify-content: center; padding: 0; }
        }

        /* ── Main Content Area ────────────────────────── */
        .admin-main {
            margin-left: calc(var(--nav-w) + var(--nav-gap) * 2);
            width: calc(100% - var(--nav-w) - var(--nav-gap) * 2);
            min-height: calc(100vh - 58px);
            background-color: #f8fafc;
            padding: 1.5rem 2rem 1.5rem 1rem;
            box-sizing: border-box;
            transition: margin-left 0.2s ease, width 0.2s ease;
        }

        @media (max-width: 1023px) {
            .admin-sidebar {
                --nav-w: 264px;
                transform: translateX(calc(-100% - 2 * var(--nav-gap)));
            }
            .admin-sidebar.mobile-open { transform: translateX(0); }
            .nav-collapse-btn { display: none; }
            .admin-main {
                margin-left: 0 !important;
                width: 100% !important;
                padding: 1rem;
            }
        }

        /* ── Aligned Metric Cards ─────────────────────── */
        .admin-kpi-card {
            background-color: #ffffff;
            border: 1px solid #f1f5f9;
            border-radius: 1rem;
            padding: 1.125rem 1.25rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 135px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.03);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .admin-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.06);
        }

        /* ── Official Corporate Print Report Styling ── */
        @media print {
            @page {
                size: A4 portrait;
                margin: 12mm 12mm 15mm 12mm;
            }
            html, body, .corporate-report-inner, .corporate-report-inner * {
                background-color: #ffffff !important;
                color: #000000 !important;
                font-family: 'Calibri', 'Segoe UI', Candara, Arial, sans-serif !important;
                font-size: 9.5px !important;
                line-height: 1.35 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .admin-header,
            .admin-sidebar,
            .m-only,
            .screen-only,
            button,
            .no-print,
            header,
            aside,
            nav,
            .modal,
            [role="dialog"] {
                display: none !important;
            }
            .admin-main {
                margin-left: 0 !important;
                width: 100% !important;
                padding: 0 !important;
                background-color: #ffffff !important;
                min-height: auto !important;
            }
            .print-only {
                display: block !important;
            }
            .page-break {
                page-break-after: always !important;
                break-after: page !important;
            }
            .avoid-break {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }
            thead {
                display: table-header-group !important;
            }
            tr {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
        }
    </style>
</head>
{{-- m-portal m-app m-admin: phone layout below 768px (mobile-portal.css, mobile-app.css, admin/partials/mobile-nav) --}}
<body class="m-portal m-app m-admin bg-[#f8fafc] text-[#1e293b] antialiased" x-data="{ mobileMenuOpen: false }">

    {{-- ── 1. TOP HEADER BAR ── --}}
    <header class="admin-header max-md:hidden">
        <div class="flex items-center justify-between px-3 sm:px-6 h-full">
            
            {{-- Left: Admin Portal Title + Mobile Toggle + Quick Tabs --}}
            <div class="flex items-center gap-2 sm:gap-5">
                <button @click="mobileMenuOpen = !mobileMenuOpen" class="lg:hidden p-1.5 text-slate-300 hover:text-white rounded-lg hover:bg-slate-800 focus:outline-none">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>

                {{-- Left Text: Admin Portal --}}
                <div class="flex items-center gap-2.5">
                    <img src="{{ asset('images/logo-horizontal-white.png') }}" alt="Olympian Scholars" class="h-9 sm:h-10 w-auto object-contain">
                    <span class="text-[10px] font-bold text-blue-300 bg-blue-500/20 border border-blue-400/30 px-2 py-0.5 rounded-md uppercase tracking-wider">Admin</span>
                </div>


            </div>

            {{-- Right: Admin Profile & Menu --}}
            <div class="flex items-center gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="relative">
                        <img class="w-8 h-8 rounded-full ring-2 ring-blue-500/50 object-cover" src="https://ui-avatars.com/api/?name={{ urlencode(auth()->user()->name ?? 'Admin') }}&background=3b82f6&color=fff&bold=false" alt="Admin Avatar">
                        <span class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-emerald-500 rounded-full ring-2 ring-slate-900"></span>
                    </div>
                    <div class="hidden sm:block text-right">
                        <p class="text-xs font-medium text-white leading-tight">{{ auth()->user()->name ?? 'Company Administrator' }}</p>
                        <p class="text-[10px] text-slate-400 leading-tight">Master Admin</p>
                    </div>
                </div>

                {{-- Quick Actions / Logout --}}
                <div class="flex items-center pl-2 border-l border-slate-700/60">
                    <form method="POST" action="{{ route('logout') }}" onsubmit="try { localStorage.removeItem('adminActiveTab'); localStorage.removeItem('adminActiveSubTab'); } catch(e) {}">
                        @csrf
                        <button type="submit" class="p-1.5 text-slate-400 hover:text-red-400 hover:bg-slate-800 rounded-lg transition" title="Logout">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </header>

    {{-- ── 2. WORKSPACE WRAPPER ── --}}
    <div class="relative min-h-[calc(100vh-58px)]">

        {{-- Mobile Overlay --}}
        <div x-show="mobileMenuOpen"
             x-cloak
             @click="mobileMenuOpen = false"
             class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-30 lg:hidden">
        </div>

        {{-- ── 3. LEFT SIDEBAR: floating dark glass, collapses to an icon rail ── --}}
        @php
            $missingSubjectDiagCount = $missingSubjectDiagnosticCount ?? \App\Models\Subject::where('is_active', true)->whereNull('diagnostic_assignment_id')->count();
            $pendingTasksToGrade = \App\Models\StudentAssignment::where('status', 'submitted')->count();
            $classesWithoutTeacherCount = \App\Models\Course::needsTeacher()->count();
            $curriculumAlertTotal = $missingSubjectDiagCount + $pendingTasksToGrade + $classesWithoutTeacherCount;
            $pendingTeachersCount = \App\Models\TeacherApplication::where('status', 'pending')->count();
            $pendingClassRequestsNavCount = \App\Models\ClassRequest::where('status', 'pending')->count();
            $pendingAttendanceCorrectionsCount = \App\Models\AttendanceCorrectionRequest::where('status', 'pending')->count();
            $pendingVerificationsCount = \App\Models\Payment::where('status', 'pending')->count()
                + \App\Models\Invoice::where('status', 'pending_verification')
                    ->whereDoesntHave('payments', fn ($q) => $q->where('status', 'pending'))
                    ->count();
            $failedEmailsCount = \App\Models\EmailLog::where('status', \App\Models\EmailLog::STATUS_FAILED)->where('created_at', '>=', now()->subDays(7))->count();
        @endphp
        {{-- Phones: top bar and tabs instead of the header and the sidebar --}}
        @include('admin.partials.mobile-nav')

        <aside :class="{ 'mobile-open': mobileMenuOpen }" class="admin-sidebar max-md:hidden" aria-label="Admin navigation">

            <div class="nav-head">
                <span class="nav-head-title">Company Admin</span>
                <button type="button" class="nav-collapse-btn" onclick="toggleAdminNav()"
                        aria-label="Collapse or expand sidebar" data-tooltip="Expand sidebar" data-tooltip-side="right" data-tooltip-when=".nav-collapsed">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="3" stroke-width="1.8"/><path stroke-linecap="round" stroke-width="1.8" d="M9.5 4.5v15"/></svg>
                </button>
            </div>

            <nav class="nav-scroll admin-scrollbar" @click="if (window.innerWidth < 1024) mobileMenuOpen = false">
                <p class="nav-section">General</p>
                <x-admin-nav-link tab="overview" label="Dashboard" :active="request()->routeIs('admin.dashboard')"
                    :icon="'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'" />
                <x-admin-nav-link tab="timetable" label="Master Timetable"
                    :icon="'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'" />
                <x-admin-nav-link tab="courses" label="Curriculum & Classes" :badge="$curriculumAlertTotal"
                    :badge-title="$classesWithoutTeacherCount.' classes without a teacher, '.$missingSubjectDiagCount.' subjects missing diagnostic test, '.$pendingTasksToGrade.' tasks awaiting grading'"
                    :icon="'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'" />
                <x-admin-nav-link tab="attendance" label="Attendance" :badge="$pendingAttendanceCorrectionsCount"
                    :badge-title="$pendingAttendanceCorrectionsCount.' attendance appeals pending review'"
                    :icon="'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'" />
                <x-admin-nav-link tab="class-requests" label="Class Requests" :badge="$pendingClassRequestsNavCount"
                    :badge-title="$pendingClassRequestsNavCount.' teacher requests awaiting review'"
                    :icon="'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2zm5-6l2 2 4-4'" />

                <p class="nav-section">People</p>
                <x-admin-nav-link tab="users" label="Users & Staff"
                    :icon="'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'" />
                <x-admin-nav-link tab="teachers" label="Teachers & Applications" :badge="$pendingTeachersCount"
                    :badge-title="$pendingTeachersCount.' teacher applications pending'"
                    :icon="'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'" />
                <x-admin-nav-link tab="student" label="Student"
                    :icon="['M12 14l9-5-9-5-9 5 9 5z', 'M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z']" />
                <x-admin-nav-link tab="students" label="Engagement"
                    :icon="'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'" />
                <x-admin-nav-link tab="parent-accounts" label="Parent Accounts"
                    :icon="'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zM12 11a2 2 0 100-4 2 2 0 000 4z'" />

                <p class="nav-section">Finance</p>
                <x-admin-nav-link tab="financials" label="Financials & Sales" :badge="$pendingVerificationsCount"
                    :badge-title="$pendingVerificationsCount.' payments awaiting verification'"
                    :icon="'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'" />
                <x-admin-nav-link tab="teacher-claims" label="Teacher Claims"
                    :icon="'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'" />

                <p class="nav-section">Insights</p>
                <x-admin-nav-link tab="reports" label="Full Reports"
                    :icon="'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'" />
                <x-admin-nav-link tab="logs" label="Recent Logs"
                    :icon="'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'" />
                <x-admin-nav-link tab="records" label="Company Records"
                    :icon="'M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2'" />
            </nav>

            <div class="nav-foot" @click="if (window.innerWidth < 1024) mobileMenuOpen = false">
                <x-admin-nav-link tab="content" label="Content & Media"
                    :icon="'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'" />
                <x-admin-nav-link tab="emailsettings" label="Email Settings" :badge="$failedEmailsCount"
                    :badge-title="$failedEmailsCount.' failed email delivery logs in last 7 days'"
                    :icon="'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'" />
                <x-admin-nav-link id="settings" :href="route('admin.settings')" label="Settings" :active="request()->routeIs('admin.settings')"
                    :icon="['M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z', 'M15 12a3 3 0 11-6 0 3 3 0 016 0z']" />
            </div>
        </aside>

        {{-- ── 4. MAIN BODY CONTAINER ── --}}
        <main class="admin-main">
            {{ $slot }}
        </main>

    </div>

    @auth
        <x-floating-chatbox />
    @endauth

    @stack('scripts')

</body>
</html>
