<x-dashboard-layout>
    <x-slot name="title">Family & Children Timetable</x-slot>

    <x-slot name="sidebar">
        @include('parent.partials.sidebar')
    </x-slot>

    <div class="space-y-4 sm:space-y-6">
        {{-- ── PAGE HEADER ── --}}
        <div class="max-md:hidden flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="font-heading font-black text-xl sm:text-2xl md:text-3xl text-charcoal tracking-tight">Family Academic Timetable</h2>
                <p class="text-xs sm:text-sm text-muted font-medium mt-0.5">
                    Interactive Google Calendar view for your children's classes, attendance tracking, public holidays, and reschedule notices.
                </p>
            </div>

            <div class="flex items-center gap-2 self-start sm:self-auto">
                <a href="{{ route('parent.classes') }}" class="btn-secondary py-2 px-3.5 text-xs font-bold rounded-xl flex items-center gap-1.5 shadow-2xs">
                    <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                    <span>Child Classes List</span>
                </a>
            </div>
        </div>

        {{-- ── CHILDREN HIDDEN FOR UNPAID FEES ── --}}
        @php $restrictedChildren = $children->filter(fn ($ch) => $ch->is_restricted); @endphp
        @if ($restrictedChildren->isNotEmpty())
            <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <p class="text-xs text-amber-800 font-medium">
                    <strong>{{ $restrictedChildren->map(fn ($ch) => $ch->user->name ?? 'Your child')->join(', ', ' and ') }}</strong>:
                    classes and tasks are hidden from this timetable until the outstanding fees are settled.
                </p>
                <a href="{{ route('parent.fees') }}" class="shrink-0 text-xs font-extrabold text-amber-900 underline hover:text-amber-700">View Fees →</a>
            </div>
        @endif

        {{-- ── GOOGLE CALENDAR COMPONENT ── --}}
        <x-calendar.google-calendar 
            role="parent"
            :children="$children"
        />
    </div>
</x-dashboard-layout>
