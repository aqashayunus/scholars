{{-- Progress rings with their figures (up to four).
     items: [percentage or null, label, url, text]; an item with a text is a plain figure without a ring. --}}
@props(['items'])
@php
    $colors = ['#d63a55', '#2f8f46', '#1789c9', '#8a43b5'];
    $rings = array_values(array_filter($items, fn ($item) => ! isset($item[3])));
@endphp
<div class="m-rings">
    <svg viewBox="0 0 128 128" fill="none" stroke-width="11" aria-hidden="true">
        @foreach($rings as $i => [$value])
            @php $radius = 57 - $i * 14; $pct = min(100, max(0, (int) $value)); @endphp
            <circle cx="64" cy="64" r="{{ $radius }}" stroke="{{ $colors[$i] }}" stroke-opacity="0.16" />
            @if($pct > 0)
                <circle cx="64" cy="64" r="{{ $radius }}" stroke="{{ $colors[$i] }}" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ $pct }} 100" />
            @endif
        @endforeach
    </svg>
    <ul>
        @foreach($items as $i => $item)
            <li><a href="{{ $item[2] }}" @if(isset($item[3])) class="is-plain" @else style="--ring: {{ $colors[$i] }}" @endif><b>{{ $item[3] ?? ($item[0] === null ? '–' : $item[0].'%') }}</b><span>{{ $item[1] }}</span></a></li>
        @endforeach
    </ul>
</div>
