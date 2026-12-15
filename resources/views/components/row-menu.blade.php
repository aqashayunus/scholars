{{--
    The "⋯" button and its menu of secondary actions. The menu floats on
    <body>, so a sideways-scrolling table never cuts it off. Items:
    <x-row-menu-item>, and <div class="row-menu-divider"></div> between groups.
--}}
@props(['label' => 'More actions'])
<div x-data="rowMenu" class="inline-flex" @keydown.escape.window="open && close(true)">
    <button type="button" x-ref="trigger" class="row-action" aria-haspopup="menu" :aria-expanded="open"
            aria-label="{{ $label }}" data-tooltip="{{ $label }}" @click.stop="toggle()">
        <x-row-icon name="more" />
    </button>

    <template x-teleport="body">
        <div x-show="open" x-cloak x-ref="menu" role="menu" class="row-menu"
             :style="`top:${top}px;left:${left}px`"
             x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-75" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             @click.outside="close()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.tab="close()">
            {{ $slot }}
        </div>
    </template>
</div>
