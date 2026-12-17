<?php

namespace App\Services;

use App\Models\Setting;

/**
 * The promotion bar above the homepage menu. Edited in Admin > Content & Media
 * and kept in the settings table; off until an admin switches it on.
 */
class AnnouncementBar
{
    /** Starting text per field, used until an admin saves their own. */
    private const DEFAULTS = [
        'enabled' => '0',
        'headline' => 'JANUARY 2027 INTAKE NOW OPEN!',
        'message' => 'Live Online Tuition (Form 1 – Form 5) • Early Bird from RM199 for your first month',
        'button_label' => 'Register Now',
        'button_link' => '/register',
        'starts_on' => '',
        'ends_on' => '',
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

    /** @param array<string, string|null> $values */
    public static function save(array $values): void
    {
        foreach (array_keys(self::DEFAULTS) as $field) {
            Setting::set('announcement_bar_'.$field, (string) ($values[$field] ?? ''), 'content', 'Announcement Bar '.str_replace('_', ' ', $field));
        }
    }

    /** On, and today is inside the dates (both days included; empty = no limit). */
    public static function isVisible(): bool
    {
        $bar = self::settings();
        $today = now()->toDateString();

        return $bar['enabled'] === '1'
            && ($bar['starts_on'] === '' || $today >= $bar['starts_on'])
            && ($bar['ends_on'] === '' || $today <= $bar['ends_on']);
    }
}
