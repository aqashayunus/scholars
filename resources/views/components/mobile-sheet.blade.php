{{--
    Phone-only panel that slides up from the bottom (details + actions of a row).
    show:  the Alpine expression that opens it; it is set to a falsy value to close
    close: the Alpine statement that closes it (default: "<show> = null")
    label: the accessible name
    The content goes in the slot; hidden from 768px up.
--}}
@props(['show', 'label', 'close' => null])
@php $close ??= $show.' = null'; @endphp
<div x-show="{{ $show }}" x-cloak class="m-only m-sheet-backdrop"
     x-effect="document.documentElement.classList.toggle('overflow-hidden', !!({{ $show }}) && window.innerWidth < 768)"
     @keydown.escape.window="{{ $close }}" @click.self="{{ $close }}"
     x-transition.opacity.duration.150ms>
    <section role="dialog" aria-modal="true" aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'm-sheet']) }}>
        {{ $slot }}
    </section>
</div>
