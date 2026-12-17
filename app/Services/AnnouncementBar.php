<?php

namespace App\Services;

use App\Models\Setting;

/**
 * The promotion bar above the homepage menu: one to five messages that take
 * turns, with one button. Edited in Admin > Content & Media and kept in the
 * settings table; off until an admin switches it on. The homepage poster pop-up
 * has its own switch and shares the dates.
 */
class AnnouncementBar
{
    public const MAX_MESSAGES = 5;

    public const ICONS = ['📢', '🏷️', '🎁', '⏰', '⭐', '🎓'];

    /** Starting values per field, used until an admin saves their own. */
    private const DEFAULTS = [
        'enabled' => '0',
        'poster_enabled' => '0',
        'button_label' => 'Register Now',
        'button_link' => '/register',
        'starts_on' => '',
        'ends_on' => '',
    ];

    private const DEFAULT_MESSAGES = [
        ['icon' => '📢', 'headline' => 'JANUARY 2027 INTAKE NOW OPEN!', 'text' => 'Live Online Tuition (Year 4 – Form 5)'],
        ['icon' => '🏷️', 'headline' => 'EARLY BIRD OFFER', 'text' => 'RM20 off your first month'],
    ];

    /** @return array<string, string> */
    public static function settings(): array
    {
        $settings = [];
        foreach (self::DEFAULTS as $field => $default) {
            $settings[$field] = (string) Setting::get('announcement_bar_'.$field, $default);
        }

        return $settings;
    }

    /** @return list<array{icon: string, headline: string, text: string}> */
    public static function messages(): array
    {
        $saved = json_decode((string) Setting::get('announcement_bar_messages', ''), true);

        return is_array($saved) && $saved !== [] ? self::clean($saved) : self::DEFAULT_MESSAGES;
    }

    /**
     * @param  array<string, string|null>  $values
     * @param  array<mixed>  $messages
     */
    public static function save(array $values, array $messages): void
    {
        foreach (array_keys(self::DEFAULTS) as $field) {
            Setting::set('announcement_bar_'.$field, (string) ($values[$field] ?? ''), 'content', 'Announcement Bar '.str_replace('_', ' ', $field));
        }
        Setting::set('announcement_bar_messages', json_encode(self::clean($messages), JSON_UNESCAPED_UNICODE), 'content', 'Announcement Bar messages');
    }

    public static function isVisible(): bool
    {
        return self::isOnToday('enabled');
    }

    public static function isPosterVisible(): bool
    {
        return self::isOnToday('poster_enabled');
    }

    /** Switched on, and today is inside the dates (both days included; empty = no limit). */
    private static function isOnToday(string $switch): bool
    {
        $bar = self::settings();
        $today = now()->toDateString();

        return $bar[$switch] === '1'
            && ($bar['starts_on'] === '' || $today >= $bar['starts_on'])
            && ($bar['ends_on'] === '' || $today <= $bar['ends_on']);
    }

    /**
     * @param  array<mixed>  $messages
     * @return list<array{icon: string, headline: string, text: string}>
     */
    public static function clean(array $messages): array
    {
        return array_values(array_map(fn ($m) => [
            'icon' => (string) ($m['icon'] ?? ''),
            'headline' => (string) ($m['headline'] ?? ''),
            'text' => (string) ($m['text'] ?? ''),
        ], array_filter($messages, 'is_array')));
    }
}
