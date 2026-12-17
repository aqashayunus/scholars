{{-- Admin > Content & Media > Announcement Bar: the promotion bar on the homepage. --}}
@php
    $bar = \App\Services\AnnouncementBar::settings();
    foreach ($bar as $field => $value) {
        $bar[$field] = (string) old('bar_'.$field, $value);
    }
    $barInput = 'w-full bg-gray-50 border border-gray-200 rounded-xl px-3.5 py-2.5 text-xs text-gray-900 outline-none focus:ring-2 focus:ring-blue-500 font-normal';
@endphp
<div x-show="contentSubTab === 'announcement'" x-cloak
     x-data="{ bar: @js($bar), on: @js($bar['enabled'] === '1') }"
     class="bg-white p-6 rounded-2xl border border-gray-200/80 shadow-xs space-y-5">
    <div class="border-b border-gray-100 pb-3">
        <h3 class="font-semibold text-base text-gray-900">Announcement Bar</h3>
        <p class="text-xs text-gray-500 font-normal">The gold bar at the very top of the homepage. Keep it to one short message.</p>
    </div>

    <div>
        <p class="text-xs font-bold text-gray-700 mb-1.5">Preview</p>
        <div class="bg-accent text-gray-900 rounded-xl px-4 py-2 flex flex-col sm:flex-row items-center justify-center gap-x-4 gap-y-2 text-center text-sm leading-snug" :class="on ? '' : 'opacity-50'">
            <p>📢 <strong class="font-bold" x-text="bar.headline"></strong> <span x-text="bar.message"></span></p>
            <span x-show="bar.button_label && bar.button_link" class="shrink-0 whitespace-nowrap rounded-full border border-gray-900 px-3 py-1 text-xs font-semibold"><span x-text="bar.button_label"></span> →</span>
        </div>
    </div>

    <form action="{{ route('admin.content.announcement.update') }}" method="POST" class="space-y-5">
        @csrf
        <label class="flex items-center justify-between gap-4 p-4 bg-gray-50 rounded-xl border border-gray-200 cursor-pointer">
            <span>
                <span class="text-xs font-bold text-gray-800 block">Show on the homepage</span>
                <span class="text-[11px] text-gray-500 font-normal">Everyone who visits the homepage sees the bar while this is on.</span>
            </span>
            <span class="relative inline-flex items-center shrink-0">
                <input type="checkbox" name="bar_enabled" value="1" class="sr-only peer" x-model="on">
                <span class="w-11 h-6 bg-gray-200 rounded-full peer peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></span>
            </span>
        </label>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="space-y-1.5">
                <label for="bar_headline" class="text-xs font-bold text-gray-700 block">Bold text <span class="text-red-500">*</span></label>
                <input id="bar_headline" name="bar_headline" type="text" required maxlength="60" x-model="bar.headline" class="{{ $barInput }}">
            </div>
            <div class="space-y-1.5">
                <label for="bar_message" class="text-xs font-bold text-gray-700 block">Message</label>
                <input id="bar_message" name="bar_message" type="text" maxlength="140" x-model="bar.message" class="{{ $barInput }}">
            </div>
            <div class="space-y-1.5">
                <label for="bar_button_label" class="text-xs font-bold text-gray-700 block">Button text</label>
                <input id="bar_button_label" name="bar_button_label" type="text" maxlength="30" x-model="bar.button_label" class="{{ $barInput }}">
                <p class="text-[11px] text-gray-400">Leave empty for no button.</p>
            </div>
            <div class="space-y-1.5">
                <label for="bar_button_link" class="text-xs font-bold text-gray-700 block">Button link</label>
                <input id="bar_button_link" name="bar_button_link" type="text" maxlength="255" x-model="bar.button_link" class="{{ $barInput }}">
                <p class="text-[11px] text-gray-400">A page on this site, like /register or /pricing, or a full https:// link.</p>
            </div>
            <div class="space-y-1.5">
                <label for="bar_starts_on" class="text-xs font-bold text-gray-700 block">First day</label>
                <input id="bar_starts_on" name="bar_starts_on" type="date" x-model="bar.starts_on" class="{{ $barInput }}">
                <p class="text-[11px] text-gray-400">Leave empty to show it straight away.</p>
            </div>
            <div class="space-y-1.5">
                <label for="bar_ends_on" class="text-xs font-bold text-gray-700 block">Last day</label>
                <input id="bar_ends_on" name="bar_ends_on" type="date" :min="bar.starts_on" x-model="bar.ends_on" class="{{ $barInput }}">
                <p class="text-[11px] text-gray-400">The bar disappears by itself after this day.</p>
            </div>
        </div>

        <div class="pt-3 border-t border-gray-100 flex justify-end">
            <button type="submit" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-95 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">Save Announcement Bar</button>
        </div>
    </form>
</div>
