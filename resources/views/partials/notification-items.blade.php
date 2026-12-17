{{-- The unread notifications of a student or parent, shared by the desktop dropdown and the phone panel. --}}
@if($userNotifications->count() > 0)
    @foreach($userNotifications as $n)
        @php
            $cleanMsg = preg_replace('/\[(Quiz|LiveClass) ID: \d+\](\s*\[Status: [^\]]+\])?/', '', $n->message);
            $bgColor = 'bg-blue-100';
            $textColor = 'text-blue-600';
            $borderColor = 'bg-blue-50/30';
            if ($n->type === 'class_live') {
                $bgColor = 'bg-red-100';
                $textColor = 'text-red-600';
                $borderColor = 'bg-red-50/40';
            } elseif ($n->type === 'class_reminder') {
                $bgColor = 'bg-amber-100';
                $textColor = 'text-amber-700';
                $borderColor = 'bg-amber-50/40';
            } elseif ($n->type === 'quiz') {
                $bgColor = 'bg-purple-100';
                $textColor = 'text-purple-600';
                $borderColor = 'bg-purple-50/30';
            } elseif ($n->type === 'grade') {
                $bgColor = 'bg-emerald-100';
                $textColor = 'text-emerald-700';
                $borderColor = 'bg-emerald-50/30';
            } elseif ($n->type === 'task') {
                $bgColor = 'bg-blue-100';
                $textColor = 'text-blue-700';
                $borderColor = 'bg-blue-50/30';
            } elseif ($n->type === 'material') {
                $bgColor = 'bg-amber-100';
                $textColor = 'text-amber-700';
                $borderColor = 'bg-amber-50/30';
            } elseif ($n->type === 'invoice') {
                $bgColor = 'bg-blue-100';
                $textColor = 'text-blue-700';
                $borderColor = 'bg-blue-50/30';
            } elseif ($n->type === 'payment') {
                $bgColor = 'bg-emerald-100';
                $textColor = 'text-emerald-700';
                $borderColor = 'bg-emerald-50/30';
            }

            $clickTarget = match($n->type) {
                'invoice', 'payment' => auth()->check() && (auth()->user()->isParent() || auth()->user()->role === 'parent') ? route('parent.fees') : route('student.fees'),
                'task' => route('student.tasks'),
                'quiz' => route('student.quiz'),
                'enrolment' => route('student.learning'),
                default => '#',
            };
        @endphp
        <div @if($clickTarget !== '#') onclick="window.location.href='{{ $clickTarget }}'" @endif class="px-4 py-3 hover:bg-surface transition-colors cursor-pointer border-b border-gray-50 {{ $borderColor }}">
            <div class="flex items-start gap-3">
                <div class="w-8 h-8 rounded-xl {{ $bgColor }} {{ $textColor }} flex items-center justify-center shrink-0">
                    @if($n->type === 'class_live')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.069A1 1 0 0121 8.882v6.236a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    @elseif($n->type === 'grade')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    @elseif($n->type === 'task' || $n->type === 'material')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    @elseif($n->type === 'invoice')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    @elseif($n->type === 'payment')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    @else
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 01-6 0v-1m6 0H9"/></svg>
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <span class="text-xs md:text-[10px] font-black uppercase {{ $textColor }} block">{{ $n->title }}</span>
                    <p class="text-sm md:text-xs text-gray-800 mt-0.5 leading-snug font-medium break-words">{{ trim($cleanMsg) }}</p>
                    <span class="text-xs md:text-[10px] text-muted block mt-1">{{ $n->created_at->diffForHumans() }}</span>
                </div>
            </div>
        </div>
    @endforeach
@else
    <div class="px-4 py-8 text-center text-gray-500 md:text-gray-400 text-sm md:text-xs">
        No new notifications.
    </div>
@endif
