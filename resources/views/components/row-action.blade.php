{{--
    One icon button in a table row, with a tooltip.
    - :href="…"        a link
    - :form="…"        a POST form to that URL (method: DELETE by default), with an
                       optional confirm="…" question; extra fields go in the slot
    - bind-href="js"   / bind-form="js": the same, for rows Alpine builds in the
                       browser (x-for): the value is a JS expression, e.g. "mat.download_url"
    - otherwise        a plain button: pass onclick / x-on:click etc. as attributes
    icon: view | edit | delete | any name in <x-row-icon>
--}}
@props([
    'icon',
    'label',
    'href' => null,
    'bindHref' => null,
    'form' => null,
    'bindForm' => null,
    'method' => 'DELETE',
    'confirm' => null,
    'disabled' => false,
])
@php
    $classes = 'row-action'.($icon === 'delete' ? ' row-action--danger' : '');
@endphp

@if ($disabled)
    <span class="{{ $classes }}" role="button" aria-disabled="true" aria-label="{{ $label }}" data-tooltip="{{ $label }}" tabindex="0">
        <x-row-icon :name="$icon" />
    </span>
@elseif ($href || $bindHref)
    <a @if ($href) href="{{ $href }}" @else x-bind:href="{{ $bindHref }}" @endif {{ $attributes->merge(['class' => $classes]) }} aria-label="{{ $label }}" data-tooltip="{{ $label }}">
        <x-row-icon :name="$icon" />
    </a>
@elseif ($form || $bindForm)
    <form method="POST" @if ($form) action="{{ $form }}" @else x-bind:action="{{ $bindForm }}" @endif class="inline-flex"
          @if ($confirm) data-confirm="{{ $confirm }}" @if ($icon === 'delete') data-confirm-label="Delete" @endif @endif>
        @csrf
        @if (strtoupper($method) !== 'POST') @method($method) @endif
        {{ $slot }}
        <button type="submit" {{ $attributes->merge(['class' => $classes]) }} aria-label="{{ $label }}" data-tooltip="{{ $label }}">
            <x-row-icon :name="$icon" />
        </button>
    </form>
@else
    <button type="button" {{ $attributes->merge(['class' => $classes]) }} aria-label="{{ $label }}" data-tooltip="{{ $label }}">
        <x-row-icon :name="$icon" />
    </button>
@endif
