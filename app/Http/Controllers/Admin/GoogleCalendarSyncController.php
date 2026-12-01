<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Google\GoogleAuthException;
use App\Services\Google\GoogleCalendarSync;
use App\Services\Google\GoogleWorkspaceClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Sync now" on the Master Timetable: runs the same Google Calendar → Scholars
 * sync as `php artisan google:sync-calendar`, without waiting for the 5-minute
 * schedule (or when the schedule is off).
 */
class GoogleCalendarSyncController extends Controller
{
    public function __invoke(GoogleCalendarSync $sync, GoogleWorkspaceClient $google): RedirectResponse
    {
        if (! $google->keyPath()) {
            return $this->back('error', 'Google Calendar is not connected on this site yet (GOOGLE_SA_KEY_PATH is not set).');
        }

        // One sync at a time, shared with nobody else pressing the button.
        $lock = Cache::lock('google-calendar-sync:manual', 120);
        if (! $lock->get()) {
            return $this->back('error', 'A sync is already running. Try again in a minute.');
        }

        try {
            $result = $sync->run();
        } catch (GoogleAuthException $e) {
            Log::warning('Google Calendar sync (manual) failed to sign in', ['error' => $e->getMessage()]);

            return $this->back('error', 'Google sign-in failed. '.$e->hint());
        } catch (Throwable $e) {
            Log::error('Google Calendar sync (manual) failed', ['error' => $e->getMessage()]);

            return $this->back('error', 'Sync failed: '.$e->getMessage());
        } finally {
            $lock->release();
        }

        return $this->back('success', $this->summary($result));
    }

    /** @param  array<string, list<string>>  $result */
    private function summary(array $result): string
    {
        $parts = array_filter([
            'new' => count($result['created']),
            'moved' => count($result['rescheduled']),
            'updated' => count($result['updated']),
            'cancelled' => count($result['cancelled']),
        ]);

        $message = $parts === []
            ? 'Google Calendar synced. Everything is already up to date.'
            : 'Google Calendar synced: '.implode(', ', array_map(fn ($n, $label) => "{$n} {$label}", $parts, array_keys($parts))).'.';

        $unlinked = count($result['unlinked']);
        if ($unlinked > 0) {
            $message .= " {$unlinked} event(s) skipped: no [OS-…] course code in the title.";
        }

        return $message;
    }

    private function back(string $type, string $message): RedirectResponse
    {
        return redirect(route('admin.dashboard').'#timetable')->with($type, $message);
    }
}
