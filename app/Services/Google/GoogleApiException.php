<?php

namespace App\Services\Google;

use RuntimeException;

/** A Google Calendar or Meet API call failed; status() is the HTTP status. */
class GoogleApiException extends RuntimeException
{
    public function __construct(public readonly string $api, public readonly int $httpStatus, string $message)
    {
        parent::__construct("{$api} returned HTTP {$httpStatus}: {$message}");
    }

    public function isGone(): bool
    {
        return in_array($this->httpStatus, [404, 410], true);
    }
}
