<?php

namespace App\Jobs;

use App\Services\Google\GoogleCalendarPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Delete the Google event of a class that was deleted from Scholars. */
class RemoveGoogleCalendarEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $eventId)
    {
        $this->onQueue('default');
    }

    public function handle(GoogleCalendarPush $push): void
    {
        $push->remove($this->eventId);
    }
}
