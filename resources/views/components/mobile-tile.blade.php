{{-- Coloured icon square at the start of a phone row.
     subject: the subject name picks the icon and colour; or give icon and color yourself. --}}
@props(['subject' => null, 'icon' => null, 'color' => null])
@php
    if ($subject !== null) {
        $name = strtolower($subject);
        [$icon, $color] = match (true) {
            str_contains($name, 'math') || str_contains($name, 'matematik') => ['calc', '#2563eb'],
            Str::contains($name, ['science', 'sains', 'physics', 'fizik', 'chemistry', 'kimia', 'biology', 'biologi']) => ['flask', '#059669'],
            str_contains($name, 'english') => ['book', '#d97706'],
            Str::contains($name, ['melayu', 'malay']) => ['edit', '#7c3aed'],
            Str::contains($name, ['sejarah', 'history']) => ['clock', '#4f46e5'],
            Str::contains($name, ['diagnostic', 'test', 'quiz']) => ['tasks', '#d97706'],
            default => ['book', '#1e40af'],
        };
    }
@endphp
<span {{ $attributes->merge(['class' => 'm-tile']) }} style="--tile: {{ $color ?? '#1e40af' }}" aria-hidden="true"><x-mobile-icon :name="$icon" /></span>
