{{--
    Table row actions, one look across every table:

    <x-row-actions>
        <x-row-action icon="view" label="View details" onclick="…" />
        <x-row-action icon="delete" label="Delete" :form="route('…destroy', $id)" confirm="Delete …?" />
        <x-row-action icon="edit" label="Edit" :href="route('…edit', $id)" />
        <x-row-menu>
            <x-row-menu-item icon="download" :href="…">Download</x-row-menu-item>
        </x-row-menu>
    </x-row-actions>

    Order is always view · delete · edit · ⋯ (leave out a button the row
    can't use, or pass :disabled="true" with a label saying why).
--}}
<div {{ $attributes->merge(['class' => 'flex items-center justify-end gap-0.5']) }}>
    {{ $slot }}
</div>
