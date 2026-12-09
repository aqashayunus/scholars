<?php

namespace App\Observers;

use App\Jobs\PushLiveClassToGoogle;
use App\Jobs\RemoveGoogleCalendarEvent;
use App\Models\LiveClass;
use App\Services\Google\GoogleCalendarPush;

/**
 * Sends class changes to Google Calendar, whichever screen made them (Master
 * Timetable, Course Catalog, class requests, a teacher's quick create). Only
 * when GOOGLE_CALENDAR_PUSH is on, and never for changes the Google →
 * Scholars sync itself makes (it runs muted).
 */
class LiveClassGoogleObserver
{
    /** Fields that change what the Google event shows. */
    private const SYNCED_FIELDS = ['scheduled_at', 'duration_minutes', 'title', 'teacher_id', 'course_id'];

    public function created(LiveClass $liveClass): void
    {
        if (GoogleCalendarPush::enabled() && ! $liveClass->google_event_id) {
            PushLiveClassToGoogle::dispatch($liveClass->id, true)->afterCommit();
        }
    }

    public function updated(LiveClass $liveClass): void
    {
        if (! GoogleCalendarPush::enabled()) {
            return;
        }

        // getRawOriginal() still holds the old value inside "updated".
        $cancelled = $liveClass->wasChanged('status') && ($liveClass->getAttributes()['status'] ?? null) === 'cancelled';
        if ($cancelled || $liveClass->wasChanged(self::SYNCED_FIELDS)) {
            PushLiveClassToGoogle::dispatch($liveClass->id, $liveClass->wasChanged('teacher_id'))->afterCommit();
        }
    }

    public function deleted(LiveClass $liveClass): void
    {
        if (GoogleCalendarPush::enabled() && $liveClass->google_event_id) {
            RemoveGoogleCalendarEvent::dispatch($liveClass->google_event_id)->afterCommit();
        }
    }
}
