<?php

namespace App\Jobs;

use App\Models\LiveClass;
use App\Services\Google\GoogleCalendarPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/** Push one class session to Google Calendar (see GoogleCalendarPush). */
class PushLiveClassToGoogle implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public int $liveClassId, public bool $applyMeetSettings = false)
    {
        $this->onQueue('default');
    }

    public function handle(GoogleCalendarPush $push): void
    {
        $liveClass = LiveClass::find($this->liveClassId);
        if (! $liveClass) {
            return;
        }

        $result = $push->push($liveClass, $this->applyMeetSettings);

        Log::info('[GoogleCalendarPush] class '.$liveClass->id.': '.$result['action'], ['meet' => $result['meet']]);
    }
}
