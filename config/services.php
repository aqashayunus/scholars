<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'billplz' => [
        'api_key' => env('BILLPLZ_API_KEY'),
        'x_signature_key' => env('BILLPLZ_X_SIGNATURE_KEY'),
        'collection_id' => env('BILLPLZ_COLLECTION_ID'),
        'sandbox' => env('BILLPLZ_SANDBOX', true),
    ],

    // Google Workspace (one user: admin@). The service account acts as that
    // user through domain-wide delegation. Keep the key outside public_html.
    'google_workspace' => [
        'credentials' => env('GOOGLE_SA_KEY_PATH'),
        'impersonate' => env('GOOGLE_IMPERSONATE', 'admin@olympianscholars.com'),
        'calendar_id' => env('GOOGLE_CALENDAR_ID', 'primary'),
        // Off by default: when true, google:sync-calendar runs every 5 minutes.
        'calendar_sync' => (bool) env('GOOGLE_CALENDAR_SYNC', false),
        // Off by default: when true, every class made, moved, edited or
        // cancelled in Scholars is pushed to the calendar (with a Meet link).
        'calendar_push' => (bool) env('GOOGLE_CALENDAR_PUSH', false),
        // With calendar_push: also set the Meet room to Trusted access with
        // auto-record and make the teacher co-host (Meet REST API; needs the
        // meetings.space.settings and meetings.space.created scopes in
        // domain-wide delegation; co-host needs .created).
        'meet_settings' => (bool) env('GOOGLE_MEET_SETTINGS', false),
        // Comma-separated emails. When set, only these are invited as guests
        // (use it on the test site so real teachers get no test invites).
        'guest_allowlist' => array_values(array_filter(array_map(
            fn ($e) => strtolower(trim($e)),
            explode(',', (string) env('GOOGLE_PUSH_GUEST_ALLOWLIST', ''))
        ))),
        // Google's emails to guests: all (invite, update, cancel) or none.
        'send_updates' => env('GOOGLE_CALENDAR_SEND_UPDATES', 'all') === 'none' ? 'none' : 'all',
    ],

];
