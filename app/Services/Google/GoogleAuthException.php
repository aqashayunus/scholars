<?php

namespace App\Services\Google;

use RuntimeException;

/** Google refused the service account sign-in; hint() says what to fix. */
class GoogleAuthException extends RuntimeException
{
    public function __construct(public readonly string $error, public readonly string $description)
    {
        parent::__construct("{$error}: {$description}");
    }

    public function hint(): string
    {
        $text = strtolower($this->error.' '.$this->description);

        return match (true) {
            str_contains($text, 'unauthorized_client') => 'Domain-wide delegation is not set up for this key. In admin.google.com > Security > API controls > Domain-wide delegation, check that the Client ID matches the key\'s client_id and that the calendar.events scope is listed exactly.',
            str_contains($text, 'invalid email') || str_contains($text, 'user id') => 'The account to act as (GOOGLE_IMPERSONATE) is not a user in the Workspace. It should be admin@olympianscholars.com.',
            str_contains($text, 'signature') || str_contains($text, 'invalid_client') => 'Google does not accept this key. It may have been deleted or replaced in Google Cloud. Create a new key for the service account and point GOOGLE_SA_KEY_PATH at it.',
            str_contains($text, 'invalid_grant') => 'Google rejected the sign-in. Check that this computer\'s clock is correct, then check the impersonated user and the key.',
            default => 'Check the key file, the delegation in admin.google.com and the impersonated user.',
        };
    }
}
