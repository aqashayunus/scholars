{{--
    One link in the admin sidebar (layouts/admin-layout).
    - tab="users"   dashboard tab: href …#users and switchTab('tab-users'); the
                    id is nav-{tab}, which switchTab() uses to mark it active
    - :icon         one or more SVG path "d" strings (24×24 outline)
    - :badge        red count; shown as a dot when the sidebar is collapsed
    When collapsed, the label becomes a tooltip on the right.
--}}
@props([
    'label',
    'icon',
    'tab' => null,
    'href' => null,
    'id' => null,
    'badge' => 0,
    'badgeTitle' => null,
    'active' => false,
])
@php
    $id ??= $tab;
    $href ??= route('admin.dashboard').'#'.$tab;
    $tooltip = $label.($badge > 0 ? " ({$badge})" : '');
@endphp
<a href="{{ $href }}" id="nav-{{ $id }}"
   @if ($tab) onclick="if (typeof switchTab === 'function') switchTab('tab-{{ $tab }}')" @endif
   class="sidebar-admin-link {{ $active ? 'active' : '' }}"
   aria-label="{{ $tooltip }}" data-tooltip="{{ $tooltip }}" data-tooltip-side="right" data-tooltip-when=".nav-collapsed">
    <span class="nav-icon">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            @foreach ((array) $icon as $d)
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $d }}" />
            @endforeach
        </svg>
        @if ($badge > 0)
            <span class="nav-dot"></span>
        @endif
    </span>
    <span class="nav-label">{{ $label }}</span>
    @if ($badge > 0)
        <span class="nav-badge" @if ($badgeTitle) title="{{ $badgeTitle }}" @endif>{{ $badge }}</span>
    @endif
</a>
