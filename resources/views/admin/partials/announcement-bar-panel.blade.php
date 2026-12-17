{{-- Admin > Content & Media > Announcement Bar: the promotion bar on the homepage. --}}
@php
    $bar = \App\Services\AnnouncementBar::settings();
    foreach ($bar as $field => $value) {
        $bar[$field] = (string) old('bar_'.$field, $value);
    }
    $oldMessages = old('bar_messages');
    $barMessages = is_array($oldMessages) && $oldMessages !== [] ? \App\Services\AnnouncementBar::clean($oldMessages) : \App\Services\AnnouncementBar::messages();
    $barInput = 'w-full bg-gray-50 border border-gray-200 rounded-xl px-3.5 py-2.5 text-xs text-gray-900 outline-none focus:ring-2 focus:ring-blue-500 font-normal';
@endphp
<div x-show="contentSubTab === 'announcement'" x-cloak
     x-data="{ bar: @js($bar), messages: @js($barMessages), shown: 0, on: @js($bar['enabled'] === '1'), posterOn: @js($bar['poster_enabled'] === '1') }"
     class="bg-white p-6 rounded-2xl border border-gray-200/80 shadow-xs space-y-5">
    <div class="border-b border-gray-100 pb-3">
        <h3 class="font-semibold text-base text-gray-900">Announcement Bar &amp; Poster</h3>
        <p class="text-xs text-gray-500 font-normal">The gold bar at the very top of the homepage. Messages take turns every 5 seconds; a single message stays still.</p>
    </div>

    <div>
        <p class="text-xs font-bold text-gray-700 mb-1.5">Preview <span class="font-normal text-gray-500" x-text="'(message ' + (shown + 1) + ' of ' + messages.length + ')'"></span></p>
        <div class="bg-accent text-gray-900 rounded-xl px-4 py-2 flex flex-col sm:flex-row items-center justify-center gap-x-4 gap-y-2 text-center text-sm leading-snug" :class="on ? '' : 'opacity-50'">
            <p><span x-text="messages[shown]?.icon"></span> <strong class="font-bold" x-text="messages[shown]?.headline"></strong> <span x-text="messages[shown]?.text"></span></p>
            <span x-show="bar.button_label && bar.button_link" class="shrink-0 whitespace-nowrap rounded-full border border-gray-900 px-3 py-1 text-xs font-semibold"><span x-text="bar.button_label"></span> →</span>
        </div>
    </div>

    <form action="{{ route('admin.content.announcement.update') }}" method="POST" class="space-y-5">
        @csrf
        <label class="flex items-center justify-between gap-4 p-4 bg-gray-50 rounded-xl border border-gray-200 cursor-pointer">
            <span>
                <span class="text-xs font-bold text-gray-800 block">Show the bar on the homepage</span>
                <span class="text-[11px] text-gray-500 font-normal">Everyone who visits the homepage sees the bar while this is on.</span>
            </span>
            <span class="relative inline-flex items-center shrink-0">
                <input type="checkbox" name="bar_enabled" value="1" class="sr-only peer" x-model="on">
                <span class="w-11 h-6 bg-gray-200 rounded-full peer peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></span>
            </span>
        </label>

        <div class="flex items-center justify-between gap-4 p-4 bg-gray-50 rounded-xl border border-gray-200">
            <div>
                <label for="bar_poster_enabled" class="text-xs font-bold text-gray-800 block cursor-pointer">Show the poster pop-up on the homepage</label>
                <p class="text-[11px] text-gray-500 font-normal">Each visitor sees it once. It uses the same first and last day as the bar. <a href="{{ route('home', ['poster' => 'preview']) }}" target="_blank" class="font-semibold text-blue-700 underline">Preview the poster</a></p>
            </div>
            <label class="relative inline-flex items-center shrink-0 cursor-pointer">
                <input id="bar_poster_enabled" type="checkbox" name="bar_poster_enabled" value="1" class="sr-only peer" x-model="posterOn">
                <span class="w-11 h-6 bg-gray-200 rounded-full peer peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></span>
            </label>
        </div>

        <fieldset class="space-y-3">
            <legend class="text-xs font-bold text-gray-700">Messages</legend>
            <p class="text-[11px] text-gray-400">Click into a message to see it in the preview. Short messages look best on phones.</p>
            <template x-for="(item, i) in messages" :key="i">
                <div class="flex flex-col md:flex-row md:items-center gap-2" @focusin="shown = i">
                    <select :name="'bar_messages[' + i + '][icon]'" x-model="item.icon" :aria-label="'Icon for message ' + (i + 1)" class="bg-gray-50 border border-gray-200 rounded-xl pl-3 pr-8 py-2 text-sm outline-none focus:ring-2 focus:ring-blue-500 md:w-28 shrink-0">
                        <option value="">No icon</option>
                        @foreach (\App\Services\AnnouncementBar::ICONS as $icon)
                            <option value="{{ $icon }}" :selected="item.icon === @js($icon)">{{ $icon }}</option>
                        @endforeach
                    </select>
                    <input type="text" :name="'bar_messages[' + i + '][headline]'" x-model="item.headline" required maxlength="60" placeholder="Bold text" :aria-label="'Bold text for message ' + (i + 1)" class="{{ $barInput }}">
                    <input type="text" :name="'bar_messages[' + i + '][text]'" x-model="item.text" maxlength="100" placeholder="Message" :aria-label="'Message ' + (i + 1)" class="{{ $barInput }}">
                    <button type="button" x-show="messages.length > 1" @click="messages.splice(i, 1); shown = 0" :aria-label="'Remove message ' + (i + 1)" class="shrink-0 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50 rounded-xl cursor-pointer">Remove</button>
                </div>
            </template>
            <button type="button" x-show="messages.length < {{ \App\Services\AnnouncementBar::MAX_MESSAGES }}" @click="messages.push({ icon: '', headline: '', text: '' }); shown = messages.length - 1" class="px-3 py-2 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-xl cursor-pointer">+ Add message</button>
        </fieldset>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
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
                <p class="text-[11px] text-gray-400">The bar and the poster disappear by themselves after this day.</p>
            </div>
        </div>

        <div class="pt-3 border-t border-gray-100 flex justify-end">
            <button type="submit" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-95 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">Save Bar &amp; Poster</button>
        </div>
    </form>
</div>
