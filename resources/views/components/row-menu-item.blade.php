{{--
    One item in <x-row-menu>. Same modes as <x-row-action>: :href (link,
    target="_blank" etc. as attributes), :form (POST form, method + confirm;
    extra fields via the "fields" slot), or a plain button with onclick.
    danger: red text, for destructive actions.
--}}
@props([
    'icon' => null,
    'href' => null,
    'form' => null,
    'method' => 'POST',
    'confirm' => null,
    'danger' => false,
])
@php
    $classes = 'row-menu-item'.($danger ? ' row-menu-item--danger' : '');
@endphp

@if ($href)
    <a href="{{ $href }}" role="menuitem" {{ $attributes->merge(['class' => $classes]) }} @click="close()">
        @if ($icon)<x-row-icon :name="$icon" />@endif
        <span>{{ $slot }}</span>
    </a>
@elseif ($form)
    <form method="POST" action="{{ $form }}"
          @if ($confirm) onsubmit="return confirm(@js($confirm))" @endif>
        @csrf
        @if (strtoupper($method) !== 'POST') @method($method) @endif
        {{ $fields ?? '' }}
        <button type="submit" role="menuitem" {{ $attributes->merge(['class' => $classes]) }}>
            @if ($icon)<x-row-icon :name="$icon" />@endif
            <span>{{ $slot }}</span>
        </button>
    </form>
@else
    <button type="button" role="menuitem" {{ $attributes->merge(['class' => $classes]) }} @click="close()">
        @if ($icon)<x-row-icon :name="$icon" />@endif
        <span>{{ $slot }}</span>
    </button>
@endif
