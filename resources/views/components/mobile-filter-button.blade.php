{{-- Opens the filters of the surrounding .m-filters block on phones.
     active: Alpine expression, true while a filter is on (shows a dot). --}}
@props(['active' => 'false'])
<button type="button" x-data="{ filtersOpen: false }" :aria-expanded="filtersOpen" aria-expanded="false" aria-label="Filters"
        @click="filtersOpen = !filtersOpen; $el.closest('.m-filters').classList.toggle('is-open', filtersOpen)"
        class="m-only m-filter-btn">
    <svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="1.8" d="M4 7h16M7 12h10M10 17h4"/></svg>
    <span x-show="{{ $active }}" x-cloak class="m-dot"></span>
</button>
