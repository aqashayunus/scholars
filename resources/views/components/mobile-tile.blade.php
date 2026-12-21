{{-- Coloured icon square at the start of a phone row.
     subject: the subject name picks the icon and colour; or give icon and color yourself. --}}
@props(['subject' => null, 'icon' => null, 'color' => null])
@php
    if ($subject !== null) {
        $name = strtolower($subject);
        [$icon, $color] = match (true) {
            str_contains($name, 'math') || str_contains($name, 'matematik') => ['calc', '#0a6ddb'],
            Str::contains($name, ['science', 'sains', 'physics', 'fizik', 'chemistry', 'kimia', 'biology', 'biologi']) => ['flask', '#1f8a43'],
            str_contains($name, 'english') => ['book', '#b95a00'],
            Str::contains($name, ['melayu', 'malay']) => ['edit', '#8a43b5'],
            Str::contains($name, ['sejarah', 'history']) => ['clock', '#5a55c9'],
            Str::contains($name, ['diagnostic', 'test', 'quiz']) => ['tasks', '#b95a00'],
            default => ['book', '#2f6fce'],
        };
    }
@endphp
<span {{ $attributes->merge(['class' => 'm-tile']) }} style="--tile: {{ $color ?? '#6d6d74' }}" aria-hidden="true"><x-mobile-icon :name="$icon" /></span>
