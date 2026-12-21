{{-- Line icons for the phone layout. --}}
@props(['name'])
@php
    $path = [
        'home' => 'M3 11l9-8 9 8v9a1 1 0 01-1 1h-5v-7H9v7H4a1 1 0 01-1-1z',
        'classes' => 'M3 6h12v12H3zM15 10l6-3v10l-6-3',
        'tasks' => 'M6 4h12v17H6zM9 2.500h6v3H9zM9 11h6M9 15h4',
        'students' => 'M9 11a4 4 0 100-8 4 4 0 000 8zM2 21c0-4 3-7 7-7s7 3 7 7M16 3.500a4 4 0 010 7M18 14.500c2.500 1 4 3.500 4 6.500',
        'more' => 'M4 6h16M4 12h16M4 18h16',
        'chat' => 'M4 5h16v11H10l-5 4v-4H4z',
        'bell' => 'M6 17V11a6 6 0 0112 0v6l2 1H4zM10 21h4',
        'calendar' => 'M4 6h16v15H4zM4 10h16M8 3v4M16 3v4',
        'book' => 'M12 6c-2-2-6-2-9-1v14c3-1 7-1 9 1 2-2 6-2 9-1V5c-3-1-7-1-9 1zM12 6v14',
        'play' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM10 8l6 4-6 4z',
        'chart' => 'M5 20V10M12 20V4M19 20v-7',
        'fee' => 'M3 6h18v12H3zM3 10h18M7 15h4',
        'star' => 'M12 3l2.700 5.600 6.100.900-4.400 4.300 1 6.100L12 17l-5.400 2.900 1-6.100L3.200 9.500l6.100-.900z',
        'user' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21c0-4 4-7 8-7s8 3 8 7',
        'logout' => 'M10 4H4v16h6M15 8l4 4-4 4M19 12H9',
        'next' => 'M9 5l7 7-7 7',
        'back' => 'M15 5l-7 7 7 7',
        'close' => 'M6 6l12 12M18 6L6 18',
        'edit' => 'M4 20h4L20 8l-4-4L4 16z',
        'compose' => 'M12 5H5v14h14v-7M10 14l1-4 8-8 3 3-8 8z',
        'calc' => 'M5 3h14v18H5zM8 7h8M8 12h.010M12 12h.010M16 12h.010M8 16h.010M12 16h.010M16 16h.010',
        'flask' => 'M9 3h6M10 3v6l-5 10a1.500 1.500 0 001.400 2h11.200A1.500 1.500 0 0019 19L14 9V3M8 15h8',
        'trash' => 'M5 7h14M9 7V4h6v3M7 7l1 14h8l1-14',
        'open' => 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
        'download' => 'M12 4v12M7 11l5 5 5-5M4 20h16',
        'check' => 'M5 12l5 5 9-10',
        'plus' => 'M12 5v14M5 12h14',
        'mail' => 'M3 6h18v12H3zM3 7l9 6 9-6',
        'clock' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 3',
        'settings' => 'M12 15a3 3 0 100-6 3 3 0 000 6zM19 12l2-1-1-3-2 .200-1.500-1.500L16.700 4.500l-3-1-1 2h-1.400l-1-2-3 1L7.500 6.700 6 8.200 4 8l-1 3 2 1v1.400l-2 1 1 3 2-.200 1.500 1.500-.200 2 3 1 1-2h1.400l1 2 3-1-.200-2 1.500-1.500 2 .200 1-3-2-1z',
    ][$name];
@endphp
<svg {{ $attributes }} fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $path }}"/></svg>
