<x-dashboard-layout>
    <x-slot name="title">Tasks</x-slot>

    <x-slot name="sidebar">
        @include('parent.partials.sidebar')
    </x-slot>

    @php
        $subjectOf = fn ($sa) => $sa->assignment?->course?->subject?->display_name
            ?? $sa->assignment?->course?->subject?->name
            ?? ($sa->assignment?->type === 'Diagnostic Test' ? 'Diagnostic Test' : 'General');
    @endphp

    <div class="space-y-6">

        {{-- ── PHONE ── --}}
        @include('parent.partials.mobile-child', ['route' => 'parent.tasks'])

        {{-- ── HEADER ── --}}
        <div class="max-md:hidden bg-white rounded-3xl p-6 border border-gray-100 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="font-heading font-black text-2xl text-gray-900">Tasks</h1>
                <p class="text-xs text-gray-500 font-medium mt-0.5">
                    {{ $child ? ($child->user->name ?? 'Your child')."'s" : "Your child's" }} homework and assessments: what's due, what's handed in, and the teacher's marks.
                </p>
            </div>
            @if ($children->count() > 1)
                <div class="flex items-center gap-2 bg-gray-50 px-3.5 py-2.5 rounded-2xl border border-gray-200/70 w-full sm:w-auto min-w-0">
                    <span class="text-xs font-bold text-gray-500 shrink-0">Viewing:</span>
                    <select onchange="window.location.href='{{ route('parent.tasks') }}?child_id=' + this.value" class="bg-transparent border-0 text-xs font-extrabold text-gray-900 focus:ring-0 cursor-pointer py-0 pl-1 pr-6 outline-none truncate w-full sm:max-w-[220px]">
                        @foreach ($children as $ch)
                            <option value="{{ $ch->id }}" {{ $child && $child->id === $ch->id ? 'selected' : '' }}>
                                {{ $ch->user->name ?? 'Student' }} – {{ $ch->level ?? 'N/A' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        @if (! $child)
            <div class="bg-white rounded-3xl p-10 border border-gray-100 shadow-sm text-center">
                <p class="text-sm font-bold text-gray-700">No child linked yet.</p>
                <p class="text-xs text-gray-500 mt-1">Link your child from the Dashboard to see their tasks here.</p>
            </div>
        @else

        {{-- ── SUMMARY ── --}}
        <section class="m-only m-figs">
            <div><b>{{ $toDo->count() }}</b><span>To do</span></div>
            <div><b @class(['is-bad' => $overdueCount > 0])>{{ $overdueCount }}</b><span>Overdue</span></div>
            <div><b>{{ $waiting->count() }}</b><span>With teacher</span></div>
            <div><b>{{ $graded->count() }}</b><span>Graded</span></div>
        </section>
        <div class="max-md:hidden grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-3xl p-5 border border-gray-100 shadow-sm">
                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">To Do</p>
                <p class="text-2xl font-black text-gray-900">{{ $toDo->count() }}</p>
            </div>
            <div class="bg-white rounded-3xl p-5 border shadow-sm {{ $overdueCount > 0 ? 'border-rose-200 bg-rose-50/40' : 'border-gray-100' }}">
                <p class="text-xs font-bold uppercase tracking-wider {{ $overdueCount > 0 ? 'text-rose-500' : 'text-gray-400' }}">Overdue</p>
                <p class="text-2xl font-black {{ $overdueCount > 0 ? 'text-rose-600' : 'text-gray-900' }}">{{ $overdueCount }}</p>
            </div>
            <div class="bg-white rounded-3xl p-5 border border-gray-100 shadow-sm">
                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Waiting for Teacher</p>
                <p class="text-2xl font-black text-gray-900">{{ $waiting->count() }}</p>
            </div>
            <div class="bg-white rounded-3xl p-5 border border-gray-100 shadow-sm">
                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Graded</p>
                <p class="text-2xl font-black text-emerald-600">{{ $graded->count() }}</p>
            </div>
        </div>

        {{-- ── PHONE: one row per task ── --}}
        <div class="m-only flex flex-col gap-4">
            <section class="m-block">
                <h2 class="m-sheet-title">To do</h2>
                <div class="m-list">
                    @forelse ($toDo as $sa)
                        @php
                            $due = $sa->assignment?->dueAt();
                            $isCatchUp = (bool) ($sa->is_catch_up ?? false);
                            [$state, $pill] = match (true) {
                                $isCatchUp => ['Catch-up', ''],
                                $due && $due->isPast() => ['Overdue', 'm-pill--bad'],
                                default => ['To do', 'm-pill--warn'],
                            };
                        @endphp
                        <div class="m-row">
                            <x-mobile-tile :subject="$subjectOf($sa)" />
                            <span class="m-row-body">
                                <span class="m-row-title">{{ $sa->assignment?->title ?? 'Task' }}</span>
                                <span class="m-row-sub">{{ $subjectOf($sa) }}</span>
                            </span>
                            <span class="m-row-end">
                                @if ($due)<b>{{ $due->format('D j M') }}</b>@endif
                                <span class="m-pill {{ $pill }}">{{ $state }}</span>
                            </span>
                        </div>
                    @empty
                        <p class="m-empty">Nothing to do right now.</p>
                    @endforelse
                </div>
            </section>

            @if ($waiting->isNotEmpty())
                <section class="m-block">
                    <h2 class="m-sheet-title">Waiting for the teacher</h2>
                    <div class="m-list">
                        @foreach ($waiting as $sa)
                            <div class="m-row">
                                <x-mobile-tile :subject="$subjectOf($sa)" />
                                <span class="m-row-body">
                                    <span class="m-row-title">{{ $sa->assignment?->title ?? 'Task' }}</span>
                                    <span class="m-row-sub">{{ $subjectOf($sa) }}{{ $sa->submitted_at ? ', handed in '.$sa->submitted_at->format('j M') : '' }}</span>
                                </span>
                                <span class="m-pill {{ $sa->status === \App\Enums\StudentAssignmentStatus::Late ? 'm-pill--bad' : 'm-pill--info' }}">{{ $sa->status->label() }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="m-block">
                <h2 class="m-sheet-title">Graded</h2>
                <div class="m-list">
                    @forelse ($graded as $sa)
                        <div class="m-row">
                            <x-mobile-tile :subject="$subjectOf($sa)" class="self-start" />
                            <span class="m-row-body">
                                <span class="m-row-title">{{ $sa->assignment?->title ?? 'Task' }}</span>
                                <span class="m-row-sub">{{ $subjectOf($sa) }}{{ $sa->tahap_kepandaian ? ', '.$sa->tahap_kepandaian : '' }}</span>
                                @if ($sa->teacher_feedback)
                                    <span class="m-quote"><span class="sr-only">Teacher's feedback: </span>{{ $sa->teacher_feedback }}</span>
                                @endif
                                @if ($sa->graded_file_url)
                                    <a href="{{ $sa->graded_file_url }}" class="m-link inline-flex items-center gap-1.5 min-h-[44px]"><x-mobile-icon name="download" class="w-[18px] h-[18px]" /> Download graded work</a>
                                @endif
                            </span>
                            @if ($sa->score !== null)
                                <span class="m-row-end self-start"><b @class(['is-good' => $sa->score >= 70, 'is-warn' => $sa->score >= 50 && $sa->score < 70, 'is-bad' => $sa->score < 50])>{{ $sa->score }}%</b></span>
                            @endif
                        </div>
                    @empty
                        <p class="m-empty">No graded tasks yet.</p>
                    @endforelse
                </div>
            </section>
        </div>

        {{-- ── 1. TO DO ── --}}
        <section class="max-md:hidden bg-white rounded-3xl p-6 border border-gray-100 shadow-sm">
            <h2 class="font-heading font-black text-lg text-gray-900 mb-4">To Do</h2>
            @forelse ($toDo as $sa)
                @php
                    $due = $sa->assignment?->dueAt();
                    $isCatchUp = (bool) ($sa->is_catch_up ?? false);
                    $isOverdue = ! $isCatchUp && $due && $due->isPast();
                @endphp
                <div class="flex items-start justify-between gap-4 py-3 border-b border-gray-50 last:border-0">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-gray-900 truncate">{{ $sa->assignment?->title ?? 'Task' }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $subjectOf($sa) }} • {{ $due ? 'Due '.$due->format('d M Y, g:i A') : 'No due date' }}</p>
                    </div>
                    @if ($isOverdue)
                        <span class="shrink-0 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase bg-rose-50 text-rose-600 border border-rose-200">Overdue</span>
                    @elseif ($isCatchUp)
                        <span class="shrink-0 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase bg-slate-50 text-slate-600 border border-slate-200" title="Set before your child joined this class">Catch-up</span>
                    @else
                        <span class="shrink-0 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase bg-amber-50 text-amber-700 border border-amber-200">Pending</span>
                    @endif
                </div>
            @empty
                <p class="text-xs text-gray-500">Nothing to do right now. 🎉</p>
            @endforelse
        </section>

        {{-- ── 2. WAITING FOR TEACHER ── --}}
        <section class="max-md:hidden bg-white rounded-3xl p-6 border border-gray-100 shadow-sm">
            <h2 class="font-heading font-black text-lg text-gray-900 mb-4">Handed In – Waiting for Teacher</h2>
            @forelse ($waiting as $sa)
                <div class="flex items-start justify-between gap-4 py-3 border-b border-gray-50 last:border-0">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-gray-900 truncate">{{ $sa->assignment?->title ?? 'Task' }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">
                            {{ $subjectOf($sa) }}
                            @if ($sa->submitted_at) • Handed in {{ $sa->submitted_at->format('d M Y') }} @endif
                        </p>
                    </div>
                    <span class="shrink-0 px-2 py-0.5 rounded-lg text-[10px] font-black uppercase {{ $sa->status === \App\Enums\StudentAssignmentStatus::Late ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-blue-50 text-blue-700 border border-blue-200' }}">
                        {{ $sa->status->label() }}
                    </span>
                </div>
            @empty
                <p class="text-xs text-gray-500">Nothing waiting for the teacher.</p>
            @endforelse
        </section>

        {{-- ── 3. GRADED ── --}}
        <section class="max-md:hidden bg-white rounded-3xl p-6 border border-gray-100 shadow-sm">
            <h2 class="font-heading font-black text-lg text-gray-900 mb-4">Graded</h2>
            @forelse ($graded as $sa)
                <div class="py-4 border-b border-gray-50 last:border-0">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-gray-900 truncate">{{ $sa->assignment?->title ?? 'Task' }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $subjectOf($sa) }}</p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if ($sa->tahap_kepandaian)
                                <span class="px-2 py-0.5 rounded-lg text-[10px] font-black border {{ $sa->getTahapBadgeClass() }}">{{ $sa->tahap_kepandaian }}</span>
                            @endif
                            @if ($sa->score !== null)
                                <span class="text-lg font-black {{ $sa->score >= 70 ? 'text-emerald-600' : ($sa->score >= 50 ? 'text-amber-600' : 'text-rose-600') }}">{{ $sa->score }}%</span>
                            @endif
                        </div>
                    </div>
                    @if ($sa->teacher_feedback)
                        <div class="mt-3 bg-gray-50 rounded-2xl p-3.5 border border-gray-100">
                            <p class="text-[10px] font-black uppercase tracking-wider text-gray-400 mb-1">Teacher's Feedback</p>
                            <p class="text-xs text-gray-700 whitespace-pre-line">{{ $sa->teacher_feedback }}</p>
                        </div>
                    @endif
                    @if ($sa->graded_file_url)
                        <a href="{{ $sa->graded_file_url }}" class="tap-pad inline-flex items-center gap-1.5 mt-3 text-xs font-extrabold text-blue-600 hover:text-blue-800">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Download graded work{{ $sa->graded_file_name ? ' ('.$sa->graded_file_name.')' : '' }}
                        </a>
                    @endif
                </div>
            @empty
                <p class="text-xs text-gray-500">No graded tasks yet.</p>
            @endforelse
        </section>

        @endif
    </div>
</x-dashboard-layout>
