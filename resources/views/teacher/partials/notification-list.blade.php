{{-- The unread notifications, shared by the desktop dropdown and the phone panel. --}}
@forelse($teacherNotifications as $n)
    @php
        $bgColor = match ($n->type) {
            'submission' => 'bg-emerald-50 text-emerald-600',
            'grade' => 'bg-purple-50 text-purple-600',
            'material' => 'bg-amber-50 text-amber-700',
            default => 'bg-blue-50 text-blue-600',
        };
    @endphp
    <div class="px-4 py-3 hover:bg-gray-50/80 transition-colors">
        <div class="flex items-start gap-3">
            <div class="w-8 h-8 rounded-xl {{ $bgColor }} flex items-center justify-center shrink-0 font-bold shadow-2xs">
                @if($n->type === 'submission')
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                @elseif($n->type === 'grade')
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                @else
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 00-5-5.917V4a1 1 0 10-2 0v1.083A6 6 0 006 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                @endif
            </div>
            <div class="flex-1 min-w-0">
                <span class="text-sm md:text-[11px] font-black text-gray-900 block leading-tight">{{ $n->title }}</span>
                <p class="text-sm md:text-xs text-gray-600 mt-0.5 leading-snug font-medium break-words">{{ $n->message }}</p>
                <span class="text-xs md:text-[10px] text-gray-500 md:text-gray-400 font-bold block mt-1">{{ $n->created_at->diffForHumans() }}</span>
            </div>
        </div>
    </div>
@empty
    <div class="px-4 py-8 text-center text-gray-500 md:text-gray-400 text-sm md:text-xs font-semibold">No new notifications.</div>
@endforelse
