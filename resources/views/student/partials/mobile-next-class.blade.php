{{-- Phone card of the live or next class. class: a LiveClass --}}
@php
    $start = $class->scheduled_at;
    $end = $start->copy()->addMinutes($class->duration_minutes ?: 60);
    $opens = $start->copy()->subMinutes(15);
    $isLive = now()->between($start, $end);
    $canJoin = now()->between($opens, $end);
    $day = match (true) {
        $start->isToday() => 'Today',
        $start->isTomorrow() => 'Tomorrow',
        default => $start->format('D j M'),
    };
@endphp
<section class="m-only m-hero" aria-label="Next class">
    <div class="flex items-center justify-between gap-3">
        <span class="m-hero-label">{{ $isLive ? 'Happening now' : 'Next class' }}</span>
        <span class="m-hero-time">{{ $isLive ? 'Live until '.$end->format('g:i A') : $day.', '.$start->format('g:i A') }}</span>
    </div>
    <div>
        <h2 class="m-hero-title">{{ $class->title }}</h2>
        <p class="m-hero-sub">{{ $class->teacherName() ?? 'Teacher to be confirmed' }}, {{ $class->duration_minutes ?: 60 }} minutes</p>
    </div>
    @if($canJoin)
        <form action="{{ route('student.classes.join', $class->id) }}" method="POST" target="_blank">
            @csrf
            <button type="submit" class="m-hero-btn m-hero-btn--go">Join class</button>
        </form>
    @else
        <p class="m-hero-note">The Join button opens {{ $opens->isToday() ? 'at' : $opens->format('D j M').' at' }} {{ $opens->format('g:i A') }}</p>
    @endif
</section>
